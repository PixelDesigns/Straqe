<?php

declare(strict_types=1);

namespace App\Core\Access;

use Closure;

/**
 * Every capability known to the system. Each domain registers its own ones
 * from its service provider. Labels live in capabilities.php, unless
 * they come along, as those of the content types do: worked out when they are
 * read, since the reader's language is not known at registration.
 */
final class CapabilityRegistry
{
    /** Rights that reach other people's accounts, the whole database or personal data. */
    public const array POWERFUL = ['users.invite', 'users.edit', 'users.delete', 'settings.system', 'settings.mail', 'backups.manage', 'privacy.manage'];

    /**
     * Rights that reach every content or every account at once: of no use to
     * somebody who may only change certain contents (D-181).
     *
     * @var list<string>
     */
    private array $siteWide = ['users.invite', 'users.edit', 'users.delete'];

    /** @var array<string, array{group: string, developerOnly: bool, label: (Closure(): string)|null}> */
    private array $capabilities = [];

    /** @var array<string, Closure(): string> */
    private array $groupLabels = [];

    /**
     * @param  list<string>  $keys
     * @param  array<string, Closure(): string>  $labels  by key
     * @param  (Closure(): string)|null  $groupLabel
     */
    public function register(string $group, array $keys, bool $developerOnly = false, array $labels = [], ?Closure $groupLabel = null): void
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
        $label = $this->capabilities[$key]['label'] ?? null;

        return $label === null ? __("capabilities.{$key}") : $label();
    }

    public function groupLabel(string $group): string
    {
        $label = $this->groupLabels[$group] ?? null;

        return $label === null ? __("capabilities.groups.{$group}") : $label();
    }

    /** @param  list<string>  $keys */
    public function markSiteWide(array $keys): void
    {
        $this->siteWide = [...$this->siteWide, ...$keys];
    }

    public function isSiteWide(string $key): bool
    {
        return in_array($key, $this->siteWide, true);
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

    /** @return list<string> those that can be given to or taken from one person: single rights, no groups */
    public function singleKeys(): array
    {
        return array_values(array_filter($this->grantableKeys(), fn (string $key): bool => ! str_ends_with($key, '.*')));
    }
}
