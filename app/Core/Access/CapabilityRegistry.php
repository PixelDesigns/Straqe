<?php

declare(strict_types=1);

namespace App\Core\Access;

/**
 * Every capability known to the system. Each domain registers its own ones
 * from its service provider. Labels live in lang/hu/capabilities.php, unless
 * they come along, as those of the content types do.
 */
final class CapabilityRegistry
{
    /** Rights that reach other people's accounts, the whole database or personal data. */
    public const array POWERFUL = ['users.invite', 'users.edit', 'users.delete', 'settings.system', 'settings.mail', 'backups.manage', 'privacy.manage'];

    /** @var array<string, array{group: string, developerOnly: bool, label: string|null}> */
    private array $capabilities = [];

    /** @var array<string, string> */
    private array $groupLabels = [];

    /**
     * @param  list<string>  $keys
     * @param  array<string, string>  $labels  by key
     */
    public function register(string $group, array $keys, bool $developerOnly = false, array $labels = [], ?string $groupLabel = null): void
    {
        foreach ($keys as $key) {
            $this->capabilities[$key] = ['group' => $group, 'developerOnly' => $developerOnly, 'label' => $labels[$key] ?? null];
        }

        if ($groupLabel !== null) {
            $this->groupLabels[$group] = $groupLabel;
        }
    }

    public function label(string $key): string
    {
        return $this->capabilities[$key]['label'] ?? __("capabilities.{$key}");
    }

    public function groupLabel(string $group): string
    {
        return $this->groupLabels[$group] ?? __("capabilities.groups.{$group}");
    }

    public function has(string $key): bool
    {
        return isset($this->capabilities[$key]);
    }

    public function isDeveloperOnly(string $key): bool
    {
        return $this->capabilities[$key]['developerOnly'] ?? false;
    }

    /** @return array<string, list<array{key: string, label: string, developer_only: bool}>> every one, by group */
    public function all(): array
    {
        $groups = [];

        foreach ($this->capabilities as $key => $capability) {
            $groups[$capability['group']][] = ['key' => $key, 'label' => $this->label($key), 'developer_only' => $capability['developerOnly']];
        }

        return $groups;
    }

    /**
     * Capabilities that can be given to a role. Developer-only ones cannot.
     *
     * @return array<string, list<string>> keys by group
     */
    public function grantable(): array
    {
        $groups = [];

        foreach ($this->capabilities as $key => $capability) {
            if (! $capability['developerOnly']) {
                $groups[$capability['group']][] = $key;
            }
        }

        return $groups;
    }

    /** @return list<string> */
    public function grantableKeys(): array
    {
        return array_merge(...array_values($this->grantable()) ?: [[]]);
    }
}
