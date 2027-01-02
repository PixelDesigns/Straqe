<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Access\CapabilityRegistry;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Models\UserStatus;
use App\Core\System\Check;
use App\Core\System\CheckStatus;
use Closure;
use Illuminate\Support\Collection;

/** Who holds the keys of the site (D-124): only looks, changes nothing. */
final class SecurityReview
{
    /** Full rights are for a few. */
    private const int MANY_ADMINS = 3;

    private const int IDLE_DAYS = 180;

    private const int INVITED_DAYS = 14;

    /** @var list<Closure(): Check> */
    private array $extensions = [];

    public function __construct(private readonly CapabilityRegistry $capabilities) {}

    /** For the keys a module gives out (the API's). @param Closure(): Check $check */
    public function extend(Closure $check): void
    {
        $this->extensions[] = $check;
    }

    /** @return list<Check> */
    public function checks(): array
    {
        $users = User::query()->with('role')->orderBy('name')->get();
        $active = $users->filter(fn (User $user): bool => $user->isActive());
        $full = $active->filter(fn (User $user): bool => in_array($user->role->key, AccountAlerts::FULL_RIGHTS, true));
        $unprotected = $active->filter(fn (User $user): bool => $user->mustSetUpTwoFactor());
        $idle = $active->filter(fn (User $user): bool => ($user->last_login_at ?? $user->created_at)?->lt(now()->subDays(self::IDLE_DAYS)) === true);
        $invited = $users->filter(fn (User $user): bool => $user->status === UserStatus::Invited && $user->created_at?->lt(now()->subDays(self::INVITED_DAYS)) === true);
        $people = $active->filter(fn (User $user): bool => array_intersect(CapabilityRegistry::POWERFUL, $user->granted()) !== []);
        $roles = Role::query()->where('is_system', false)->orderBy('name')->get()
            ->filter(fn (Role $role): bool => array_any(CapabilityRegistry::POWERFUL, $role->allows(...)));

        return [
            self::check('full_rights', $full->count() > self::MANY_ADMINS, self::names($full)),
            self::check('without_two_factor', $unprotected->isNotEmpty(), self::names($unprotected)),
            self::check('idle_accounts', $idle->isNotEmpty(), self::names($idle), ['days' => self::IDLE_DAYS]),
            self::check('old_invitations', $invited->isNotEmpty(), self::names($invited), ['days' => self::INVITED_DAYS]),
            self::check('powerful_roles', $roles->isNotEmpty(), $roles->map(fn (Role $role): string => $role->name.' ('.implode(', ', array_map($this->capabilities->label(...), array_values(array_filter(CapabilityRegistry::POWERFUL, $role->allows(...))))).')')->implode('; ')),
            self::check('powerful_people', $people->isNotEmpty(), $people->map(fn (User $user): string => $user->name.' ('.implode(', ', array_map($this->capabilities->label(...), array_values(array_intersect(CapabilityRegistry::POWERFUL, $user->granted())))).')')->implode('; ')),
            ...array_map(fn (Closure $check): Check => $check(), $this->extensions),
        ];
    }

    public function problemCount(): int
    {
        return count(array_filter($this->checks(), fn (Check $check): bool => $check->status !== CheckStatus::Ok));
    }

    /** @param array<string, string|int> $words */
    public static function check(string $key, bool $warns, string $value, array $words = []): Check
    {
        return new Check($key, $warns ? CheckStatus::Warning : CheckStatus::Ok, $value === '' ? (string) __('system.values.nobody') : $value, (string) __("system.hints.{$key}", $words));
    }

    /** @param Collection<int, User> $users */
    private static function names(Collection $users): string
    {
        return $users->map(fn (User $user): string => $user->name)->implode(', ');
    }
}
