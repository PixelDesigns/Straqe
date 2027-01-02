<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Notifications\AccountAlert;
use App\Core\System\Value;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

/**
 * Account alerts (M11.3, from Admin Booster): every administrator and
 * developer gets an e-mail when an account with full rights is made, when
 * someone gets full rights, or when such an account's e-mail address or
 * password changes. A changed address is told at the old one too.
 */
final class AccountAlerts
{
    public const array FULL_RIGHTS = [Role::ADMIN, Role::DEVELOPER];

    public function created(User $user): void
    {
        if ($this->privileged($user->role_id)) {
            $this->tell('created', $user);
        }
    }

    public function updated(User $user): void
    {
        if ($user->wasChanged('role_id') && $this->privileged($user->role_id) && ! $this->privileged(Value::int($user->getOriginal('role_id')))) {
            $this->tell('promoted', $user);
        }

        if (! $this->privileged($user->role_id)) {
            return;
        }

        if ($user->wasChanged('email')) {
            $this->tell('email', $user, Value::string($user->getOriginal('email')));
        }

        if ($user->wasChanged('password')) {
            $this->tell('password', $user);
        }
    }

    /** Somebody got a right by themselves that reaches other accounts, the database or personal data (D-181). */
    public function granted(User $user): void
    {
        $this->tell('granted', $user);
    }

    /** @param  'created'|'granted'|'promoted'|'email'|'password'  $what */
    private function tell(string $what, User $user, ?string $alsoTo = null): void
    {
        $by = Auth::user();
        $alert = new AccountAlert($what, "{$user->name} <{$user->email}>", $by instanceof User ? $by->name : null, route('users.index'));
        $admins = User::query()->whereHas('role', fn ($roles) => $roles->whereIn('key', self::FULL_RIGHTS))->get();

        Notification::send($admins, $alert);

        if ($alsoTo !== null && $alsoTo !== '' && ! $admins->contains('email', $alsoTo)) {
            Notification::route('mail', $alsoTo)->notify($alert->locale($user->preferredLocale()));
        }
    }

    private function privileged(?int $roleId): bool
    {
        return $roleId !== null && in_array(Role::query()->whereKey($roleId)->value('key'), self::FULL_RIGHTS, true);
    }
}
