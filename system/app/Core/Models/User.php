<?php

declare(strict_types=1);

namespace App\Core\Models;

use App\Core\Access\CapabilityRegistry;
use App\Core\Language\AdminLanguage;
use App\Core\Policies\UserPolicy;
use App\Core\Settings\Settings;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name the one that is shown, to visitors too
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string $email
 * @property string $password
 * @property int $role_id
 * @property string $locale of the admin and of the letters to them (AdminLanguage)
 * @property string|null $bio a few public words about themself, shown under their entries
 * @property string|null $avatar see Avatars
 * @property bool $avatar_public whether visitors see it in the author box
 * @property UserStatus $status
 * @property string|null $access_until the last day they get in, on the calendar of the site (Y-m-d)
 * @property string|null $access_warned_for the last day a letter was already sent about
 * @property array{granted?: list<string>, denied?: list<string>}|null $exceptions what differs from the role (D-181)
 * @property array{entries: list<string>, terms: list<string>}|null $content_scope the only contents they may change; null: whatever the role allows
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property Carbon|null $last_login_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Role $role
 */
#[UseFactory(UserFactory::class)]
#[UsePolicy(UserPolicy::class)]
#[Fillable(['name', 'first_name', 'last_name', 'email', 'password', 'bio', 'avatar_public'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function preferredLocale(): string
    {
        return app(AdminLanguage::class)->ofUser($this);
    }

    /** After the answer has gone out: how long it takes must not tell that there is such an account. */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        defer(fn () => $this->notify(new ResetPassword($token)));
    }

    public function hasCapability(string $capability): bool
    {
        if ($this->role->isDeveloper()) {
            return true;
        }

        if (Role::has($this->denied(), $capability) || ($this->content_scope !== null && app(CapabilityRegistry::class)->isSiteWide($capability))) {
            return false;
        }

        return Role::has($this->granted(), $capability) || $this->role->allows($capability);
    }

    /** @return list<string> rights given to this person besides the role */
    public function granted(): array
    {
        return $this->exceptions['granted'] ?? [];
    }

    /** @return list<string> rights of the role taken from this person */
    public function denied(): array
    {
        return $this->exceptions['denied'] ?? [];
    }

    /** Whether this person may hand out or manage the role: nobody gives more than they have. */
    public function coversRole(Role $role): bool
    {
        return $this->role->isDeveloper()
            || (! $role->isDeveloper() && array_all($role->capabilities, $this->hasWhole(...)));
    }

    public function covers(self $other): bool
    {
        return $this->coversRole($other->role) && array_all($other->granted(), $this->hasWhole(...));
    }

    /** A group of rights ("entries.*") only counts when none of it was taken away. */
    private function hasWhole(string $capability): bool
    {
        return $this->hasCapability($capability)
            && (! str_ends_with($capability, '.*') || ! array_any($this->denied(), fn (string $denied): bool => str_starts_with($denied, substr($capability, 0, -1))));
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active && ! $this->accessEnded();
    }

    /** Judged at every request, so it does not wait for the cron. */
    public function accessEnded(): bool
    {
        return $this->access_until !== null
            && $this->access_until < now(app(Settings::class)->string('site.timezone'))->toDateString();
    }

    public function mustSetUpTwoFactor(): bool
    {
        return $this->role->requires_two_factor && ! $this->hasEnabledTwoFactorAuthentication();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => UserStatus::class,
            'avatar_public' => 'boolean',
            'exceptions' => 'array',
            'content_scope' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }
}
