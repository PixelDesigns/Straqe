<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * The edge of a section (a wave, a slant) as an inline drawing in the colour
 * of what is beside it. The drawings, on a 1200 × 120 canvas for the bottom
 * edge, are in resources/builder/shapes.json; the same steps are in
 * resources/js/builder/shapes.ts.
 */
final class ShapeDivider
{
    /** @var array<string, list<array{d: string, o: int|float}>>|null */
    private static ?array $shapes = null;

    /** @param array<string, mixed> $prepared the settings, already checked and escaped */
    public static function draw(array $prepared, string $edge): string
    {
        $shape = $prepared["shape_{$edge}"] ?? '';
        $drawing = self::shapes()[is_string($shape) ? $shape : ''] ?? null;

        if ($drawing === null) {
            return '';
        }

        $color = $prepared["shape_{$edge}_color"] ?? '';
        $color = is_string($color) && $color !== '' ? $color : '#ffffff';
        $height = $prepared["shape_{$edge}_height"] ?? 0;
        $height = is_int($height) ? $height : 0;
        $flip = ($prepared["shape_{$edge}_flip"] ?? false) === true ? ' is-flipped' : '';

        return "<div class=\"b-shape is-{$edge}{$flip}\" aria-hidden=\"true\" style=\"--b-shape:{$height}px;color:{$color}\">"
            .'<svg viewBox="0 0 1200 120" preserveAspectRatio="none" focusable="false">'
            .implode('', array_map(fn (array $path): string => '<path fill="currentColor"'.($path['o'] < 1 ? " fill-opacity=\"{$path['o']}\"" : '')." d=\"{$path['d']}\"/>", $drawing))
            .'</svg></div>';
    }

    /** @return array<string, list<array{d: string, o: int|float}>> */
    private static function shapes(): array
    {
        if (self::$shapes === null) {
            /** @var array<string, list<array{d: string, o: int|float}>> $read */
            $read = json_decode((string) file_get_contents(resource_path('builder/shapes.json')), true, flags: JSON_THROW_ON_ERROR);
            self::$shapes = $read;
        }

        return self::$shapes;
    }
}
