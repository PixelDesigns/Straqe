<?php

declare(strict_types=1);

namespace App\Builder\Dark;

/**
 * What a color becomes in dark mode, by what it is used for (D-174). Light
 * surfaces turn dark and dark texts light; what is dark or strong already
 * stays, so a white title on a dark picture or a brand button is left alone.
 * The same as resources/js/builder/darkColor.ts.
 */
final class DarkColor
{
    private const array NAMES = ['white' => '#ffffff', 'black' => '#000000'];

    /** A color without a use: a variable, a border. Null: not a color this knows. */
    public static function general(string $color): ?string
    {
        return self::map($color, function (float $l, float $c, float $a): array {
            if (self::isNeutral($c)) {
                return match (true) {
                    $l < .5 => [self::ink($l), $c],
                    $a < .6 => [$l, $c],
                    default => [self::curve($l), $c],
                };
            }

            return match (true) {
                self::isTint($l, $c) => [self::curve($l), min($c * .8, .05)],
                $l < .6 => [.72, min($c, .16)],
                default => [$l, $c],
            };
        });
    }

    /** Of a letter or a line drawing: only a dark one changes. */
    public static function text(string $color): ?string
    {
        return self::map($color, fn (float $l, float $c, float $a): array => match (true) {
            $l >= .62 => [$l, $c],
            self::isNeutral($c) => [self::ink($l), $c],
            default => [.74, min($c, .16)],
        });
    }

    /** Of a surface: only a light one turns dark; a black one rises a little from the page. */
    public static function surface(string $color): ?string
    {
        return self::map($color, function (float $l, float $c, float $a): array {
            if (self::isNeutral($c) && $l < .6) {
                return match (true) {
                    // A faint shade over the page (under the mouse) has to be light there.
                    $a < .2 => [self::ink($l), $c],
                    $a < .6 => [$l, $c],
                    default => [.24 + .3 * $l, $c],
                };
            }

            if ($a < .6) {
                return [$l, $c];
            }

            return match (true) {
                self::isNeutral($c) => [self::curve($l), $c],
                self::isTint($l, $c) => [self::curve($l), min($c * .8, .05)],
                default => [$l, $c],
            };
        });
    }

    /** A surface that is dark or strong in the light mode too: what is written on it was chosen for it. */
    public static function isOwnSurface(string $color): bool
    {
        $parts = self::parse($color);

        if ($parts === null || $parts[3] < .6) {
            return false;
        }

        [$l, $c] = self::toLch($parts);

        return $l < .6 || (! self::isNeutral($c) && ! self::isTint($l, $c));
    }

    /** Written the way the mapped ones are, to compare them. */
    public static function plain(string $color): ?string
    {
        $parts = self::parse($color);

        return $parts === null ? null : self::hex($parts);
    }

    private static function isNeutral(float $c): bool
    {
        return $c < .035;
    }

    /** A pale color: a surface, not an accent. */
    private static function isTint(float $l, float $c): bool
    {
        return $l > .85 && $c < .09;
    }

    /** Black to nearly white, a grey text to a softer one that can still be read. */
    private static function ink(float $l): float
    {
        return .2 + .74 * max(0.0, 1 - $l) ** .45;
    }

    /** White to the color of the dark page; the greys of borders and cards stay apart. */
    private static function curve(float $l): float
    {
        return .2 + .74 * max(0.0, 1 - $l) ** .7;
    }

    /** @param  callable(float, float, float): array{0: float, 1: float}  $change  lightness and chroma from lightness, chroma and alpha */
    private static function map(string $color, callable $change): ?string
    {
        $parts = self::parse($color);

        if ($parts === null) {
            return null;
        }

        [$l, $c, $x, $y] = self::toLch($parts);
        [$toL, $toC] = $change($l, $c, $parts[3]);

        if ($toL === $l && $toC === $c) {
            return self::hex($parts);
        }

        $scale = $c < .0001 ? 0.0 : $toC / $c;

        return self::hex(self::fromLab($toL, $x * $scale, $y * $scale, $parts[3]));
    }

    /** @return array{0: float, 1: float, 2: float, 3: float}|null red, green, blue (0–255) and alpha (0–1) */
    private static function parse(string $color): ?array
    {
        $color = strtolower(trim($color));
        $color = self::NAMES[$color] ?? $color;

        if (preg_match('/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $color, $match) === 1) {
            $hex = strlen($match[1]) < 6 ? implode('', array_map(fn (string $digit): string => $digit.$digit, str_split($match[1]))) : $match[1];

            return [(float) hexdec(substr($hex, 0, 2)), (float) hexdec(substr($hex, 2, 2)), (float) hexdec(substr($hex, 4, 2)), strlen($hex) === 8 ? hexdec(substr($hex, 6, 2)) / 255 : 1.0];
        }

        if (preg_match('/^rgba?\(\s*(\d+(?:\.\d+)?)[\s,]+(\d+(?:\.\d+)?)[\s,]+(\d+(?:\.\d+)?)(?:\s*[,\/]\s*(\d*\.?\d+)(%?))?\s*\)$/', $color, $match) === 1) {
            $alpha = isset($match[4]) ? (float) $match[4] / (($match[5] ?? '') === '%' ? 100 : 1) : 1.0;

            return [min((float) $match[1], 255.0), min((float) $match[2], 255.0), min((float) $match[3], 255.0), min($alpha, 1.0)];
        }

        return null;
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $parts
     * @return array{0: float, 1: float, 2: float, 3: float} OKLab lightness, chroma, a, b
     */
    private static function toLch(array $parts): array
    {
        [$r, $g, $b] = array_map(function (float $value): float {
            $value /= 255;

            return $value <= .04045 ? $value / 12.92 : (($value + .055) / 1.055) ** 2.4;
        }, [$parts[0], $parts[1], $parts[2]]);
        $l = (.4122214708 * $r + .5363325363 * $g + .0514459929 * $b) ** (1 / 3);
        $m = (.2119034982 * $r + .6806995451 * $g + .1073969566 * $b) ** (1 / 3);
        $s = (.0883024619 * $r + .2817188376 * $g + .6299787005 * $b) ** (1 / 3);
        $x = 1.9779984951 * $l - 2.4285922050 * $m + .4505937099 * $s;
        $y = .0259040371 * $l + .7827717662 * $m - .8086757660 * $s;

        return [.2104542553 * $l + .7936177850 * $m - .0040720468 * $s, sqrt($x * $x + $y * $y), $x, $y];
    }

    /** @return array{0: float, 1: float, 2: float, 3: float} */
    private static function fromLab(float $lightness, float $x, float $y, float $alpha): array
    {
        $l = ($lightness + .3963377774 * $x + .2158037573 * $y) ** 3;
        $m = ($lightness - .1055613458 * $x - .0638541728 * $y) ** 3;
        $s = ($lightness - .0894841775 * $x - 1.2914855480 * $y) ** 3;

        [$r, $g, $b] = array_map(function (float $value): float {
            $value = $value <= .0031308 ? 12.92 * $value : 1.055 * $value ** (1 / 2.4) - .055;

            return min(max($value, 0.0), 1.0) * 255;
        }, [
            4.0767416621 * $l - 3.3077115913 * $m + .2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - .3413193965 * $s,
            -.0041960863 * $l - .7034186147 * $m + 1.7076147010 * $s,
        ]);

        return [$r, $g, $b, $alpha];
    }

    /** @param  array{0: float, 1: float, 2: float, 3: float}  $parts */
    private static function hex(array $parts): string
    {
        $two = fn (float $value): string => str_pad(dechex((int) floor($value + .5)), 2, '0', STR_PAD_LEFT);

        return '#'.$two($parts[0]).$two($parts[1]).$two($parts[2]).($parts[3] >= 1 ? '' : $two($parts[3] * 255));
    }
}
