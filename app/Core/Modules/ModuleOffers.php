<?php

declare(strict_types=1);

namespace App\Core\Modules;

use App\Core\Settings\Settings;
use Closure;

/**
 * What the dashboard offers (D-128): the modules that are off, so a feature is
 * found without looking for it. Apart from Modules, which is needed before the
 * settings can be read.
 */
final class ModuleOffers
{
    /** Setting: the modules nobody wants to be offered. */
    public const string HIDDEN = 'modules.hidden_offers';

    /** What most sites ask for first; a module not listed yet is new, so it goes to the front. */
    private const array ORDER = ['shop', 'languages', 'comments', 'projects', 'services', 'popups', 'forms', 'blog', 'builder', 'api'];

    /** @var list<Closure(string): bool> */
    private array $taken = [];

    public function __construct(private readonly Modules $modules, private readonly Settings $settings) {}

    /** @param Closure(string): bool $taken whether the site has something of its own at the module's address */
    public function skipWhen(Closure $taken): void
    {
        $this->taken[] = $taken;
    }

    /** @return list<array{key: string, name: string, description: string, icon: string, enabled: bool, requires: list<string>}> what is off, and what keeps its box while it is on */
    public function all(): array
    {
        $offers = [];

        foreach ($this->modules->all() as $key => $module) {
            $enabled = $this->modules->isEnabled($key);

            if (($enabled && ! ($module['stays_on_dashboard'] ?? false)) || in_array($key, $this->hidden(), true) || $this->isTaken($module['address'] ?? null)) {
                continue;
            }

            // Only what comes on with it.
            $requires = array_filter($module['requires'], fn (string $other): bool => ! $this->modules->isEnabled($other));
            $offers[] = [
                'key' => $key,
                'name' => (string) __("modules.{$key}.name"),
                'description' => (string) __("modules.{$key}.description"),
                'icon' => $module['icon'] ?? 'blocks',
                'enabled' => $enabled,
                'requires' => array_values(array_map(fn (string $other): string => (string) __("modules.{$other}.name"), $requires)),
            ];
        }

        usort($offers, fn (array $a, array $b): int => (int) array_search($a['key'], self::ORDER, true) <=> (int) array_search($b['key'], self::ORDER, true));

        return $offers;
    }

    /** Not offered any more; it stays on the Modules page. */
    public function hide(string $key): void
    {
        $this->settings->set([self::HIDDEN => array_values(array_unique([...$this->hidden(), $key]))]);
    }

    private function isTaken(?string $address): bool
    {
        return $address !== null && array_any($this->taken, fn (Closure $taken): bool => $taken($address));
    }

    /** @return list<string> */
    private function hidden(): array
    {
        $hidden = $this->settings->get(self::HIDDEN);

        return is_array($hidden) ? array_values(array_filter($hidden, is_string(...))) : [];
    }
}
