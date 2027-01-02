<?php

declare(strict_types=1);

namespace App\Builder\Elements;

use App\Core\System\Value;

/**
 * The icons of the Icon element: resources/builder/icons.json, made from
 * Lucide (ISC) by scripts/build-icons.mjs. The builder's canvas draws from
 * the same file, so both give the same SVG.
 */
final class Icons
{
    /** @var array<string, string>|null name → inner SVG */
    private static ?array $icons = null;

    public static function has(string $name): bool
    {
        return isset(self::all()[$name]);
    }

    public static function svg(string $name): string
    {
        $inner = self::all()[$name] ?? null;

        return $inner === null ? '' : '<svg class="b-icon-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$inner.'</svg>';
    }

    /** @return array<string, string> */
    private static function all(): array
    {
        if (self::$icons === null) {
            $decoded = json_decode((string) file_get_contents(resource_path('builder/icons.json')), true);
            self::$icons = array_filter(Value::map($decoded), is_string(...));
        }

        return self::$icons;
    }
}
