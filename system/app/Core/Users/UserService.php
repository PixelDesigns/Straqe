<?php

declare(strict_types=1);

namespace App\Core\Users;

use App\Core\Activity\ActivityLogger;
use App\Core\Language\AdminLanguage;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Models\UserStatus;
use App\Core\Notifications\UserInvitation;
use App\Core\Settings\RuntimeConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final readonly class UserService
{
    public const int INVITATION_DAYS = 7;

    public function __construct(
        private ActivityLogger $log,
        private RuntimeConfiguration $configuration,
        private Avatars $avatars,
    ) {}

    public function create(string $name, string $email, string $password, Role $role, UserStatus $status, ?string $language = null): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->role()->associate($role);
        $user->status = $status;
        // That of whoever makes the account, unless they chose another.
        $language ??= app()->getLocale();
        $user->locale = AdminLanguage::has($language) ? $language : 'en';
        $user->save();

        return $user;
    }

    public function invite(string $name, string $email, Role $role, ?string $language = null, ?string $until = null): User
    {
        // The random password is never shown: the invitee sets their own.
        $user = $this->create($name, $email, Str::random(64), $role, UserStatus::Invited, $language);

        if ($until !== null) {
            $user->access_until = $until;
            $user->save();
        }
        $this->log->log('user.invited', $user, ['name' => $user->name, 'role' => $role->name]);

        return $user;
    }

    /** Sent right away, not through the queue, so the inviter sees any problem. */
    public function sendInvitation(User $user): bool
    {
        if (! $this->configuration->mailIsConfigured() && app()->isProduction()) {
            return false;
        }

        try {
            $user->notifyNow(new UserInvitation($this->invitationUrl($user)));
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        return true;
    }

    public function invitationUrl(User $user): string
    {
        return URL::temporarySignedRoute('invitation.show', now()->addDays(self::INVITATION_DAYS), ['user' => $user, 'for' => self::addressMark($user)]);
    }

    /** In the signed link: after a corrected address the old letter is worth nothing. */
    public static function addressMark(User $user): string
    {
        return substr(hash('sha256', Str::lower($user->email)), 0, 16);
    }

    public function acceptInvitation(User $user, string $name, string $password): void
    {
        $user->name = $name;
        $user->password = $password;
        $user->status = UserStatus::Active;
        $user->save();

        $this->log->log('user.invitation_accepted', $user, ['name' => $user->name], $user);
    }

    public function update(User $user, string $name, string $email, Role $role, ?string $language = null, ?string $until = null): void
    {
        DB::transaction(function () use ($user, $name, $email, $role, $language, $until): void {
            if (! $role->isDeveloper()) {
                $this->keepOneDeveloper($user);
            }

            $user->fill(['name' => $name, 'email' => $email]);
            $user->role()->associate($role);
            $user->locale = AdminLanguage::has($language) ? $language : $user->locale;
            $user->access_until = $until;
            AccessRules::fitTo($user, $role);
            $changed = array_keys($user->getDirty());
            $user->save();

            if ($changed !== []) {
                $this->log->log('user.updated', $user, [
                    'name' => $user->name,
                    'changed' => $changed,
                    'role' => $role->name,
                ]);
            }
        });
    }

    public function disable(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->keepOneDeveloper($user);
            $user->status = UserStatus::Disabled;
            $user->setRememberToken(Str::random(60));
            $user->save();
            $this->endSessions($user);
            $this->log->log('user.disabled', $user, ['name' => $user->name]);
        });
    }

    public function enable(User $user): void
    {
        $user->status = UserStatus::Active;
        $user->save();
        $this->log->log('user.enabled', $user, ['name' => $user->name]);
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->keepOneDeveloper($user);
            $this->log->log('user.deleted', $user, ['name' => $user->name]);
            $this->endSessions($user);
            $user->delete();
            $this->avatars->forget($user->avatar);
        });
    }

    /** For a lost phone: the user sets it up again at the next login. */
    public function resetTwoFactor(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
        $this->endSessions($user);
        $this->log->log('user.two_factor_reset', $user, ['name' => $user->name]);
    }

    private function endSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    private function keepOneDeveloper(User $user): void
    {
        if ($user->getOriginal('role_id') === null || ! Role::query()->whereKey($user->getOriginal('role_id'))->firstOrFail()->isDeveloper()) {
            return;
        }

        // Locked, so two parallel requests cannot remove the last two.
        $others = User::query()
            ->where('role_id', $user->getOriginal('role_id'))
            ->where('status', UserStatus::Active)
            ->whereKeyNot($user->id)
            ->lockForUpdate()
            ->count();

        if ($others === 0) {
            throw ValidationException::withMessages(['role_id' => __('core.last_developer')]);
        }
    }
}
