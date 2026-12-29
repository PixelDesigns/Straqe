<?php

declare(strict_types=1);

namespace App\Core\Users;

use App\Core\Access\CapabilityRegistry;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Models\UserStatus;
use App\Core\Notifications\AccessEnding;
use App\Core\Security\AccountAlerts;
use App\Core\Settings\Settings;
use Illuminate\Support\Facades\Notification;

/**
 * What is different for one person (D-181): the day their access ends, rights
 * besides or without those of the role, and the only contents they may change.
 * A developer reaches everything, always: none of these is for them.
 */
final readonly class AccessRules
{
    /** The letter goes this many days before the end. */
    public const int WARNING_DAYS = 3;

    public function __construct(private CapabilityRegistry $capabilities, private Settings $settings, private ActivityLogger $log, private AccountAlerts $alerts) {}

    /**
     * @param  list<string>  $rights  every single right the person shall have
     * @param  array{entries: list<string>, terms: list<string>}|null  $scope
     */
    public function save(User $user, array $rights, ?array $scope): void
    {
        $known = $this->capabilities->singleKeys();
        $role = $user->role;
        $before = $user->granted();
        // Rights of a switched-off module are not on the page: what was set about them stays.
        $unseen = fn (array $keys): array => array_values(array_diff($keys, $known));
        $exceptions = [
            'granted' => [...$unseen($before), ...array_values(array_filter($known, fn (string $key): bool => in_array($key, $rights, true) && ! $role->allows($key)))],
            'denied' => [...$unseen($user->denied()), ...array_values(array_filter($known, fn (string $key): bool => ! in_array($key, $rights, true) && $role->allows($key)))],
        ];
        $user->exceptions = $exceptions === ['granted' => [], 'denied' => []] ? null : $exceptions;
        $user->content_scope = $scope;

        if (! $user->isDirty()) {
            return;
        }

        $user->save();
        $this->log->log('user.access_changed', $user, [
            'name' => $user->name,
            'granted' => $exceptions['granted'],
            'denied' => $exceptions['denied'],
            'limited' => $scope !== null,
        ]);

        $powerful = array_values(array_intersect(CapabilityRegistry::POWERFUL, array_diff($exceptions['granted'], $before)));
        $powerful === [] ?: $this->alerts->granted($user);
    }

    /** With another role: what was an exception may be none any more, and a developer has none. */
    public static function fitTo(User $user, Role $role): void
    {
        if ($role->isDeveloper()) {
            $user->access_until = null;
            $user->exceptions = null;
            $user->content_scope = null;

            return;
        }

        $exceptions = [
            'granted' => array_values(array_filter($user->granted(), fn (string $key): bool => ! $role->allows($key))),
            'denied' => array_values(array_filter($user->denied(), $role->allows(...))),
        ];
        $user->exceptions = $exceptions === ['granted' => [], 'denied' => []] ? null : $exceptions;
    }

    /** Every night: a letter to those whose access ends soon, and to the administrators. */
    public function warn(): void
    {
        $today = now($this->settings->string('site.timezone'));
        $ending = User::query()->with('role')
            ->whereBetween('access_until', [$today->toDateString(), $today->addDays(self::WARNING_DAYS)->toDateString()])
            ->whereNot('status', UserStatus::Disabled)
            ->where(fn ($query) => $query->whereNull('access_warned_for')->orWhereColumn('access_warned_for', '!=', 'access_until'))
            ->get();

        foreach ($ending as $user) {
            $day = (string) $user->access_until;
            $user->access_warned_for = $day;
            $user->save();
            $user->notify(new AccessEnding($day));
            $admins = User::query()->whereHas('role', fn ($roles) => $roles->whereIn('key', AccountAlerts::FULL_RIGHTS))->whereKeyNot($user->id)->get()
                ->filter(fn (User $admin): bool => $admin->isActive());
            Notification::send($admins, new AccessEnding($day, "{$user->name} <{$user->email}>", route('users.index')));
        }
    }
}
