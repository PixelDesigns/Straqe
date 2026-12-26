<?php

declare(strict_types=1);

namespace App\Builder\Styles;

/**
 * Whether a value may go into the CSS. The same rules are in
 * resources/js/builder/styles.ts, and the parity tests keep them equal.
 */
final class StyleValue
{
    private const string FORBIDDEN = '/[;{}<>\\\\]|\/\*|\*\/|@|url\(|expression|javascript:|!important/i';

    private const string LENGTH_TOKEN = '(?:-?(?:\d+|\d*\.\d+)(?:px|rem|em|%|vw|vh|svh|dvh|ch|fr|deg|s|ms)?|auto|none|normal|fit-content|min-content|max-content|inherit|var\(--[a-z0-9-]+\))';

    private const array PATTERNS = [
        'number' => '/^(?:-?(?:\d+|\d*\.\d+)|var\(--[a-z0-9-]+\))$/i',
        'color' => '/^(?:#[0-9a-f]{3,8}|(?:rgb|rgba|hsl|hsla|oklch|oklab)\([0-9a-z\s.,%\/+-]*\)|var\(--[a-z0-9-]+\)|[a-z]{3,20})$/i',
        'text' => '/^[a-z0-9\s.,%#()\-+*\/\'"_]+$/i',
        'gradient' => '/^(?:linear|radial|conic)-gradient\([a-z0-9\s.,%#()\-+*\/]+\)$/i',
        'image' => '/^(?:none|media:[0-9a-hjkmnp-tv-z]{26}|(?:linear|radial|conic)-gradient\([a-z0-9\s.,%#()\-+*\/]+\))$/i',
    ];

    private const int MAX_LENGTH = 300;

    /** @param array{name: string, group: string, kind: string, values?: list<string>} $property */
    public static function isValid(array $property, string $value): bool
    {
        // Plain ASCII only: the two languages agree on every character of it.
        if ($value === '' || strlen($value) > self::MAX_LENGTH || preg_match('/[^\x20-\x7e]/', $value) === 1 || preg_match(self::FORBIDDEN, $value) === 1) {
            return false;
        }

        return match ($property['kind']) {
            'keyword' => in_array($value, $property['values'] ?? [], true),
            'length' => preg_match('/^'.self::LENGTH_TOKEN.'(?:\s+'.self::LENGTH_TOKEN.'){0,3}$/i', $value) === 1
                || preg_match('/^(?:calc|clamp|min|max)\([a-z0-9\s.,%+\-*\/()]+\)$/i', $value) === 1,
            default => preg_match(self::PATTERNS[$property['kind']] ?? '/^$/', $value) === 1,
        };
    }

    /** Custom CSS of the developer: anything but loading, scripts and leaving the style element. */
    public static function isSafeCss(string $css): bool
    {
        if (strlen($css) > 20000 || preg_match('/<\/|@import|expression[ \t\n\r\f\v]*\(|javascript:|behavior[ \t\n\r\f\v]*:|-moz-binding/i', $css) === 1) {
            return false;
        }

        preg_match_all('/url\([ \t\n\r\f]*[\'"]?([^\'")]*)/i', $css, $matches);

        foreach ($matches[1] as $target) {
            if (! str_starts_with($target, '/media/')) {
                return false;
            }
        }

        return true;
    }
}
