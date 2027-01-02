<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * Soft spots of light behind the content of a section, container or block
 * (D-201): colours fading out to nothing, no picture. Where they stand, in
 * per cent of the box, is in resources/builder/lights.json; the same steps
 * are in resources/js/builder/lights.ts, the look is in base.css.
 */
final class BoxLights
{
    /** Where a colour was not chosen. */
    private const array COLORS = ['#ff8a5c', '#ffd166', '#5ad1b3'];

    private const array STRENGTHS = ['soft' => '.25', 'medium' => '.45', 'strong' => '.7'];

    /** @var array<string, list<array{int, int}>>|null */
    private static ?array $places = null;

    /** @param array<string, mixed> $prepared the settings, already checked and escaped */
    public static function draw(array $prepared): string
    {
        $text = fn (string $key): string => is_string($prepared[$key] ?? null) ? $prepared[$key] : '';
        $places = self::places()[$text('lights')] ?? null;

        if ($places === null) {
            return '';
        }

        $motion = $text('lights_motion');
        $moving = in_array($motion, ['drift', 'scroll', 'pointer'], true) ? " data-cms-lights=\"{$motion}\"" : '';
        $strength = self::STRENGTHS[$text('lights_strength')] ?? self::STRENGTHS['medium'];
        $size = in_array($text('lights_size'), ['small', 'large'], true) ? ' is-'.$text('lights_size') : '';
        $spots = '';

        foreach ($places as $index => [$x, $y]) {
            $color = $text($index === 0 ? 'lights_color' : 'lights_color_'.($index + 1));
            $color = $color === '' ? self::COLORS[$index] : $color;
            $spots .= "<i style=\"left:{$x}%;top:{$y}%;background-color:{$color}\"></i>";
        }

        return "<div class=\"b-lights{$size}\"{$moving} aria-hidden=\"true\" style=\"--b-lights:{$strength}\">{$spots}</div>";
    }

    /** @return array<string, list<array{int, int}>> */
    private static function places(): array
    {
        if (self::$places === null) {
            /** @var array<string, list<array{int, int}>> $read */
            $read = json_decode((string) file_get_contents(resource_path('builder/lights.json')), true, flags: JSON_THROW_ON_ERROR);
            self::$places = $read;
        }

        return self::$places;
    }
}
