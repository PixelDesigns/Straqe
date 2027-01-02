<?php

declare(strict_types=1);

namespace App\Core\Modules;

use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use InvalidArgumentException;

/** The modules of config/modules.php and whether they are on. */
final readonly class Modules
{
    /** The headings of the Modules page, in their order. */
    public const array GROUPS = ['content', 'sales', 'look', 'tools'];

    public function __construct(private ModuleState $state, private ActivityLogger $log) {}

    /** @return array<string, array{provider: string, group: string, requires: list<string>, icon?: string, optional?: bool, stays_on_dashboard?: bool, address?: string}> */
    public function all(): array
    {
        /** @var array<string, array{provider: string, group: string, requires: list<string>, icon?: string, optional?: bool, stays_on_dashboard?: bool, address?: string}> */
        return config('modules', []);
    }

    public function isEnabled(string $key): bool
    {
        return isset($this->all()[$key]) && $this->state->isModuleEnabled($key) && $this->requirementsMet($key);
    }

    /** @return list<string> providers of the modules that are on */
    public function providers(): array
    {
        return array_values(array_map(
            fn (array $module): string => $module['provider'],
            array_filter($this->all(), fn (string $key): bool => $this->isEnabled($key), ARRAY_FILTER_USE_KEY),
        ));
    }

    /** @return list<string> the modules that need this one */
    public function dependents(string $key): array
    {
        return array_keys(array_filter($this->all(), fn (array $module): bool => in_array($key, $module['requires'], true)));
    }

    /** Switching off also switches off what depends on it; switching on brings what it needs. */
    public function set(string $key, bool $enabled, User $user): void
    {
        if (! isset($this->all()[$key])) {
            throw new InvalidArgumentException("Unknown module [{$key}].");
        }

        foreach ($enabled ? $this->all()[$key]['requires'] : $this->dependents($key) as $other) {
            $this->state->setModule($other, $enabled);
        }

        $this->state->setModule($key, $enabled);
        $this->log->log($enabled ? 'module.enabled' : 'module.disabled', meta: ['name' => __("modules.{$key}.name")], user: $user);
        event(new ModulesChanged);
    }

    public function setType(string $key, bool $enabled, User $user): void
    {
        $this->state->setType($key, $enabled);
        $this->log->log($enabled ? 'module.type_enabled' : 'module.type_disabled', meta: ['name' => $key], user: $user);
        event(new ModulesChanged);
    }

    /**
     * A new site begins with what was chosen in the installer (D-157), the rest is off.
     *
     * @param  list<string>  $chosen  brings along what it needs
     */
    public function startNewSite(array $chosen): void
    {
        $modules = $this->all();
        $on = array_merge($chosen, ...array_map(fn (string $key): array => $modules[$key]['requires'] ?? [], $chosen));

        foreach (array_keys($modules) as $key) {
            $this->state->setModule($key, in_array($key, $on, true));
        }

        event(new ModulesChanged);
    }

    private function requirementsMet(string $key): bool
    {
        foreach ($this->all()[$key]['requires'] as $required) {
            if (! $this->state->isModuleEnabled($required)) {
                return false;
            }
        }

        return true;
    }
}
