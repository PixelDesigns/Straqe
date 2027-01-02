<?php

declare(strict_types=1);

namespace App\Core\Install;

use App\Core\Modules\Modules;

/**
 * What the new site will be (D-157): the installer asks it, and offers the
 * modules such a site needs. Only a start: every module can be ticked there one
 * by one, and switched later on the Modules page.
 */
final readonly class SiteKinds
{
    /** Pages are made with it on every site. */
    public const array ALWAYS = ['builder'];

    /** @var array<string, array{icon: string, modules: list<string>}> */
    private const array ALL = [
        'blog' => ['icon' => 'newspaper', 'modules' => ['blog', 'comments', 'forms', 'statistics']],
        'landing' => ['icon' => 'app-window', 'modules' => ['forms', 'popups', 'statistics']],
        'business' => ['icon' => 'briefcase', 'modules' => ['services', 'projects', 'blog', 'forms', 'statistics']],
        'portfolio' => ['icon' => 'image', 'modules' => ['projects', 'forms', 'statistics']],
        'shop' => ['icon' => 'shopping-bag', 'modules' => ['shop', 'blog', 'forms', 'popups', 'statistics']],
    ];

    public function __construct(private Modules $modules) {}

    /** @return list<array{key: string, name: string, description: string, icon: string, modules: list<string>}> */
    public function all(): array
    {
        return array_map(fn (string $key): array => [
            'key' => $key,
            'name' => (string) __("install.kinds.{$key}.name"),
            'description' => (string) __("install.kinds.{$key}.description"),
            'icon' => self::ALL[$key]['icon'],
            'modules' => [...self::ALWAYS, ...self::ALL[$key]['modules']],
        ], array_keys(self::ALL));
    }

    /** @return list<array{key: string, name: string, description: string, icon: string, requires: list<string>, always: bool}> what can be ticked, the ones of every site first */
    public function modules(): array
    {
        $modules = $this->modules->all();
        $keys = array_values(array_unique([...self::ALWAYS, ...array_keys($modules)]));

        return array_map(fn (string $key): array => [
            'key' => $key,
            'name' => (string) __("modules.{$key}.name"),
            'description' => (string) __("modules.{$key}.description"),
            'icon' => $modules[$key]['icon'] ?? 'blocks',
            'requires' => $modules[$key]['requires'],
            'always' => in_array($key, self::ALWAYS, true),
        ], $keys);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }
}
