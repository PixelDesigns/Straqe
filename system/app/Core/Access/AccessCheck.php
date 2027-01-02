<?php

declare(strict_types=1);

namespace App\Core\Access;

use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Models\UserStatus;
use App\Core\Modules\Modules;
use App\Core\Navigation\Navigation;

/**
 * "Why can't they see it?" (D-124): what a user reaches of the admin and
 * what decides it, in plain words. Asks the same code that guards the pages.
 */
final readonly class AccessCheck
{
    public function __construct(private CapabilityRegistry $capabilities, private Navigation $navigation, private Modules $modules) {}

    /** @return list<array{id: string, label: string, group: string}> every page of the menu, right and switched-off module */
    public function subjects(): array
    {
        $subjects = [];

        foreach ($this->navigation->all() as $route => $item) {
            $subjects[] = ['id' => 'page:'.$route, 'label' => $item['title'], 'group' => 'page'];
        }

        foreach ($this->capabilities->all() as $group => $items) {
            foreach ($items as $item) {
                $subjects[] = ['id' => 'right:'.$item['key'], 'label' => $this->capabilities->groupLabel($group).' › '.$item['label'], 'group' => 'right'];
            }
        }

        foreach (array_keys($this->modules->all()) as $module) {
            if (! $this->modules->isEnabled($module)) {
                $subjects[] = ['id' => 'module:'.$module, 'label' => (string) __("modules.{$module}.name"), 'group' => 'module'];
            }
        }

        return $subjects;
    }

    /** @return array{allowed: bool, steps: list<array{ok: bool, text: string}>, advice: string|null}|null null for an unknown subject */
    public function explain(User $user, string $subject): ?array
    {
        [$kind, $id] = [...explode(':', $subject, 2), ''];

        if ($kind === 'module') {
            return ! isset($this->modules->all()[$id]) || $this->modules->isEnabled($id) ? null : [
                'allowed' => false,
                'steps' => [self::step(false, 'module_off', ['name' => (string) __("modules.{$id}.name")])],
                'advice' => (string) __('access.advice.module'),
            ];
        }

        $capability = match ($kind) {
            'page' => ($item = $this->navigation->all()[$id] ?? null) === null ? false : $item['capability'],
            'right' => $this->capabilities->has($id) ? $id : false,
            default => false,
        };

        if ($capability === false) {
            return null;
        }

        $steps = [];
        // One for each thing in the way: with the first alone the page would still be closed.
        $advice = [];
        $isActive = $user->isActive();
        $closed = match (true) {
            $user->status === UserStatus::Invited => 'invited',
            $user->status === UserStatus::Disabled => 'disabled',
            default => 'ended',
        };
        $steps[] = $isActive ? self::step(true, 'active') : self::step(false, $closed, ['day' => (string) $user->access_until]);

        if (! $isActive) {
            $advice[] = $closed;
        }

        if ($isActive && $user->mustSetUpTwoFactor()) {
            $steps[] = self::step(false, 'two_factor');
            $advice[] = 'two_factor';
        }

        $right = $this->right($user, $capability);
        $steps[] = $right;

        if (! $right['ok']) {
            $advice[] = match (true) {
                $capability !== null && $this->capabilities->isDeveloperOnly($capability) => 'developer_only',
                $capability !== null && $user->role->allows($capability) => 'person',
                default => 'role',
            };
        }

        return [
            'allowed' => array_all($steps, fn (array $step): bool => $step['ok']),
            'steps' => $steps,
            'advice' => $advice === [] ? null : implode(' ', array_map(
                fn (string $key): string => (string) __("access.advice.{$key}", ['role' => $user->role->name, 'right' => $capability === null ? '' : $this->capabilities->label($capability)]),
                $advice,
            )),
        ];
    }

    /** @return array{ok: bool, text: string} */
    private function right(User $user, ?string $capability): array
    {
        if ($capability === null) {
            return self::step(true, 'everyone');
        }

        $words = ['role' => $user->role->name, 'right' => $this->capabilities->label($capability)];

        return match (true) {
            $user->role->isDeveloper() => self::step(true, 'developer', $words),
            Role::has($user->denied(), $capability) => self::step(false, 'taken', $words),
            Role::has($user->granted(), $capability) && $user->hasCapability($capability) => self::step(true, 'given', $words),
            $user->content_scope !== null && $this->capabilities->isSiteWide($capability) => self::step(false, 'limited', $words),
            in_array($capability, $user->role->capabilities, true) => self::step(true, 'has_right', $words),
            $user->hasCapability($capability) => self::step(true, 'has_group', $words),
            $this->capabilities->isDeveloperOnly($capability) => self::step(false, 'developer_only', $words),
            default => self::step(false, 'no_right', $words),
        };
    }

    /**
     * @param  array<string, string>  $words
     * @return array{ok: bool, text: string}
     */
    private static function step(bool $ok, string $key, array $words = []): array
    {
        return ['ok' => $ok, 'text' => (string) __("access.steps.{$key}", $words)];
    }
}
