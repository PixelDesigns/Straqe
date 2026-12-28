<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * How an icon moves, for resources/builder/scripts/icon-motion.js: its lines
 * drawn one after the other, or the whole of it. Without the script, and for
 * who asked for less motion, the icon simply stands there. The same is in
 * resources/js/builder/iconMotion.ts.
 */
final class IconMotion
{
    /** @param array<string, mixed> $prepared the settings, checked by the renderer */
    public static function attributes(array $prepared): string
    {
        $text = fn (string $key): string => is_string($prepared[$key] ?? null) ? $prepared[$key] : '';
        $number = fn (string $key): int => is_int($prepared[$key] ?? null) ? $prepared[$key] : 0;
        $motion = $text('motion');

        if ($motion === '' || $motion === 'none') {
            return '';
        }

        return ' data-cms-icon="'.$motion.'" data-start="'.$text('start').'" data-ms="'.$number('duration').'" data-ease="'.$text('ease').'"'
            .($motion === 'draw' ? ' data-order="'.$text('order').'"' : '')
            .($number('wait') > 0 ? ' data-wait="'.$number('wait').'"' : '')
            .($text('start') === 'view' && ($prepared['again'] ?? false) === true ? ' data-again' : '');
    }
}
