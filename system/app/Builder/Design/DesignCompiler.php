<?php

declare(strict_types=1);

namespace App\Builder\Design;

use App\Builder\Styles\StyleCatalog;
use App\Builder\Styles\StyleCompiler;
use App\Builder\Styles\StyleValue;

/**
 * The CSS every page shares: fonts, variables, base styles and global
 * classes. Byte for byte like resources/js/builder/design.ts:
 *
 *   1. one @font-face per font file,
 *   2. :root with the colors, the variables and the font stacks,
 *   3. the base styles (body, h1 …), the styles of the elements (.b-button,
 *      by name) and the global classes, as targets of
 *      StyleCompiler: plain, then the breakpoints, then their custom CSS.
 *
 * Invalid entries are left out here too, so a stored mistake never breaks it.
 */
final readonly class DesignCompiler
{
    public const string KEY = '/^[a-z][a-z0-9-]{0,39}$/';

    public const string CLASS_NAME = '/^[a-z][a-z0-9-]{0,59}$/';

    public const string FAMILY = '/^[A-Za-z0-9 -]{1,60}$/';

    public const array WIDTHS = ['boxed', 'narrow', 'wide', 'edge'];

    private const string WIDTH = '/^(?:(?:\d+|\d*\.\d+)(?:px|rem|em|%|vw|ch)|0|var\(--[a-z0-9-]+\)|(?:calc|clamp|min|max)\(.+\))$/iD';

    public function __construct(private StyleCompiler $styles, private StyleCatalog $catalog) {}

    /**
     * @param  array<string, mixed>  $design
     * @param  list<array{id: string, name: string, style: mixed, css?: mixed}>  $classes  in their order
     * @param  array<string, array{url: string}>  $media  font files by id
     */
    public function compile(array $design, array $classes, array $media = []): string
    {
        $parts = [...$this->fontFaces($design, $media)];
        $root = $this->rootVariables($design);

        if ($root !== '') {
            $parts[] = ":root{{$root}}";
        }

        // How the pages follow each other, and what is laid over their edges.
        $motion = self::motion($design['motion'] ?? null, $this->catalog);
        array_push($parts, ...array_values(array_intersect_key($motion, ['transition' => true, 'fog' => true])));

        $base = is_array($design['base'] ?? null) ? $design['base'] : [];
        $targets = [];

        foreach ($this->catalog->baseSelectors() as $selector) {
            if (isset($base[$selector])) {
                $targets[] = ['selector' => $selector, 'style' => $base[$selector]];
            }
        }

        // Of every element of a kind: above its built-in style, below a class and the element's own.
        $elements = is_array($design['elements'] ?? null) ? $design['elements'] : [];
        ksort($elements, SORT_STRING);

        foreach ($elements as $name => $style) {
            if (is_string($name) && preg_match(self::KEY, $name) === 1 && is_array($style)) {
                $targets[] = ['selector' => ".b-{$name}", 'style' => $style];
                array_push($targets, ...$this->styles->partTargets(".b-{$name}", $name, $style));
            }
        }

        foreach ($classes as $class) {
            if (preg_match(self::CLASS_NAME, $class['name']) === 1) {
                $targets[] = ['selector' => '.c-'.$class['name'], 'style' => $class['style'], 'css' => $class['css'] ?? null];
            }
        }

        array_push($parts, ...$this->styles->compileTargets($targets, $media));

        return implode("\n", $parts);
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, array{url: string}>  $media
     * @return list<string>
     */
    private function fontFaces(array $design, array $media): array
    {
        $faces = [];

        foreach (self::list($design['fonts'] ?? null) as $font) {
            $family = $font['family'] ?? null;

            if (! is_string($family) || preg_match(self::FAMILY, $family) !== 1) {
                continue;
            }

            // One of the system's own: its parts by script, a page loads what its text needs.
            $builtin = is_string($font['builtin'] ?? null) ? ($this->catalog->fonts()[$font['builtin']] ?? null) : null;

            if ($builtin !== null) {
                foreach ($builtin['faces'] as $face) {
                    $faces[] = "@font-face{font-family:\"{$family}\";src:url(\"/assets/fonts/{$face['file']}\") format(\"woff2\");font-weight:{$builtin['weight']};font-style:{$face['style']};font-display:swap;unicode-range:{$face['range']}}";
                }

                continue;
            }

            foreach (self::list($font['files'] ?? null) as $file) {
                $url = $media[(string) ($file['media'] ?? '')]['url'] ?? null;
                $weight = $file['weight'] ?? '400';
                $style = $file['style'] ?? 'normal';

                if ($url === null || ! is_string($weight) || preg_match('/^[1-9]00$/', $weight) !== 1 || ! in_array($style, ['normal', 'italic'], true)) {
                    continue;
                }

                $url = str_replace(['"', '\\', "\n"], '', $url);
                $faces[] = "@font-face{font-family:\"{$family}\";src:url(\"{$url}\") format(\"woff2\");font-weight:{$weight};font-style:{$style};font-display:swap}";
            }
        }

        return $faces;
    }

    /** @param array<string, mixed> $design */
    private function rootVariables(array $design): string
    {
        $declarations = [];
        $kinds = ['color' => ['name' => 'color', 'group' => '', 'kind' => 'color']];

        foreach (self::list($design['colors'] ?? null) as $color) {
            $key = $color['key'] ?? null;
            $value = is_string($color['value'] ?? null) ? trim($color['value']) : '';

            if (is_string($key) && preg_match(self::KEY, $key) === 1 && StyleValue::isValid($kinds['color'], $value)) {
                $declarations[] = "--color-{$key}:{$value}";
            }
        }

        foreach (self::list($design['variables'] ?? null) as $variable) {
            $key = $variable['key'] ?? null;
            $value = is_string($variable['value'] ?? null) ? trim($variable['value']) : '';

            if (is_string($key) && preg_match(self::KEY, $key) === 1 && self::isVariableValue($value)) {
                $declarations[] = "--{$key}:{$value}";
            }
        }

        foreach (self::list($design['fonts'] ?? null) as $font) {
            $key = $font['key'] ?? null;
            $family = $font['family'] ?? null;
            $fallback = is_string($font['fallback'] ?? null) ? trim($font['fallback']) : '';
            $textKind = ['name' => 'font-family', 'group' => '', 'kind' => 'text'];

            if (is_string($key) && preg_match(self::KEY, $key) === 1 && is_string($family) && preg_match(self::FAMILY, $family) === 1
                && ($fallback === '' || StyleValue::isValid($textKind, $fallback))) {
                $declarations[] = "--font-{$key}:\"{$family}\"".($fallback === '' ? '' : ", {$fallback}");
            }
        }

        foreach (array_intersect_key(self::motion($design['motion'] ?? null, $this->catalog), ['ease' => true, 'speed' => true, 'distance' => true]) as $name => $value) {
            $declarations[] = "--cms-{$name}:{$value}";
        }

        foreach (self::widths($design['widths'] ?? null) as $name => $value) {
            $declarations[] = "--cms-{$name}:{$value}";
        }

        return implode(';', $declarations);
    }

    /**
     * The chosen movements of the site as CSS, by their name.
     *
     * @return array<string, string>
     */
    public static function motion(mixed $chosen, StyleCatalog $catalog): array
    {
        $css = [];

        foreach (['ease' => 'eases', 'speed' => 'speeds', 'distance' => 'distances', 'transition' => 'transitions', 'fog' => 'fogs'] as $name => $list) {
            $choice = is_array($chosen) ? ($chosen[$name] ?? null) : null;

            if (is_string($choice) && isset($catalog->motion()[$list][$choice])) {
                $css[$name] = $catalog->motion()[$list][$choice];
            }
        }

        return $css;
    }

    /**
     * How wide the content of a page is (D-197), where it is not the built-in
     * width of base.css: boxed, narrow and wide boxes, and the space a section
     * keeps at its two sides.
     *
     * @return array<string, string>
     */
    public static function widths(mixed $chosen): array
    {
        $widths = [];

        foreach (self::WIDTHS as $name) {
            $value = is_array($chosen) && is_string($chosen[$name] ?? null) ? trim($chosen[$name]) : '';

            if (self::isWidth($name, $value)) {
                $widths[$name] = $value;
            }
        }

        return $widths;
    }

    /** One length; only a wide box may have no limit. */
    public static function isWidth(string $name, string $value): bool
    {
        return ($name === 'wide' && $value === 'none')
            || (preg_match(self::WIDTH, $value) === 1 && StyleValue::isValid(['name' => $name, 'group' => '', 'kind' => 'length'], $value));
    }

    /** A variable may hold a length, a color, a number or a short text (font stack, shadow). */
    public static function isVariableValue(string $value): bool
    {
        foreach (['length', 'color', 'number', 'text'] as $kind) {
            if (StyleValue::isValid(['name' => 'variable', 'group' => '', 'kind' => $kind], $value)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array<string, mixed>> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }
}
