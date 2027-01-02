<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

use App\Builder\Styles\StyleValue;

/**
 * The scroll animation of an element (M12.4, M17.2): how it comes in when
 * it scrolls into view, its children one after the other, its text line by
 * line, or a movement tied to the scrolling itself or to the mouse (D-145).
 * Drawn as data attributes; base.css and small scripts do the rest, and
 * "reduce motion" always wins. The same as builder/animation.ts.
 */
final class Animation
{
    /** Tied to the scrolling: CSS alone, nothing is hidden and no script runs. */
    public const array SCROLL_TYPES = ['scroll-parallax', 'scroll-fade', 'scroll-zoom'];

    /** Moved by resources/builder/scripts/motion.js. */
    public const array MOTION_TYPES = ['frame', 'expand', 'lit', 'window', 'frost', 'color', 'pointer', 'tilt', 'light', 'rim', 'scene', 'sideways'];

    /** Its text piece by piece; the children cannot follow each other there. */
    public const array TEXT_TYPES = ['lines', 'words', 'letters'];

    public const array TYPES = ['fade', 'slide-up', 'slide-down', 'slide-left', 'slide-right', 'zoom', 'blur', 'clip', ...self::TEXT_TYPES, ...self::SCROLL_TYPES, ...self::MOTION_TYPES];

    /** What more a type can be told; the first is what it does unasked, and is not kept. */
    public const array OPTIONS = [
        'clip' => ['shape' => ['up', 'down', 'left', 'right', 'circle', 'diamond', 'diagonal']],
        'expand' => ['mode' => ['grow', 'shrink'], 'hold' => ['none', 'short', 'long']],
        'lit' => ['by' => ['words', 'letters', 'lines'], 'hold' => ['none', 'short', 'long']],
        'window' => ['hold' => ['none', 'short', 'long']],
        'frost' => ['tone' => ['dark', 'light'], 'hold' => ['none', 'short', 'long']],
        'light' => ['tone' => ['light', 'dark']],
        'rim' => ['who' => ['self', 'items']],
        'scene' => ['play' => ['enter', 'load', 'scroll'], 'hold' => ['short', 'long', 'none']],
        'sideways' => ['wide' => ['three', 'two', 'one', 'own']],
    ];

    /** Only on wide screens, unless asked for on phones too. */
    public const array WIDE_TYPES = ['frame', 'expand', 'window'];

    /** How it speeds up and slows down; unset, as the design says. */
    public const array EASES = ['soft', 'smooth', 'standard', 'bounce'];

    public const array DURATIONS = ['300', '600', '1000', '1500'];

    public const array DELAYS = ['0', '150', '300', '600', '900', '1200'];

    /** The children one after the other, this many milliseconds apart. */
    public const array STAGGERS = ['0', '100', '200'];

    public const array STRENGTHS = ['1', '2', '3'];

    /** When a step of a scene begins: over the one before it (unasked), once everything before it is done, or together with it. */
    public const array WHENS = ['after', 'with'];

    /** @return array{type: string, duration: string, delay: string, repeat: bool, stagger: string, strength: string, ease?: string, shape?: string, mode?: string, hold?: string, by?: string, tone?: string, play?: string, wide?: string, who?: string, color?: string, small?: true, start?: string, when?: string, order?: int}|null */
    public static function clean(mixed $animation): ?array
    {
        if (! is_array($animation) || ! in_array($animation['type'] ?? null, self::TYPES, true)) {
            return null;
        }

        $clean = [
            'type' => (string) $animation['type'],
            'duration' => in_array($animation['duration'] ?? null, self::DURATIONS, true) ? (string) $animation['duration'] : '600',
            'delay' => in_array($animation['delay'] ?? null, self::DELAYS, true) ? (string) $animation['delay'] : '0',
            'repeat' => ($animation['repeat'] ?? false) === true,
            'stagger' => in_array($animation['stagger'] ?? null, self::STAGGERS, true) ? (string) $animation['stagger'] : '0',
            'strength' => in_array($animation['strength'] ?? null, self::STRENGTHS, true) ? (string) $animation['strength'] : '2',
        ];

        if (! in_array($clean['type'], [...self::SCROLL_TYPES, ...self::MOTION_TYPES], true)) {
            if (in_array($animation['ease'] ?? null, self::EASES, true)) {
                $clean['ease'] = (string) $animation['ease'];
            }

            if (($animation['start'] ?? null) === 'load') {
                $clean['start'] = 'load';
            }

            if (in_array($animation['when'] ?? null, self::WHENS, true)) {
                $clean['when'] = (string) $animation['when'];
            }

            if (is_int($animation['order'] ?? null) && $animation['order'] > 0 && $animation['order'] < 1000) {
                $clean['order'] = $animation['order'];
            }
        }

        foreach (self::OPTIONS[$clean['type']] ?? [] as $key => $choices) {
            if (in_array($animation[$key] ?? null, array_slice($choices, 1), true)) {
                $clean[$key] = (string) $animation[$key];
            }
        }

        $color = $clean['type'] === 'rim' && is_string($animation['color'] ?? null) ? trim($animation['color']) : '';

        if ($color !== '' && StyleValue::isValid(['name' => 'color', 'group' => '', 'kind' => 'color'], $color)) {
            $clean['color'] = $color;
        }

        if (in_array($clean['type'], self::WIDE_TYPES, true) && ($animation['small'] ?? false) === true) {
            $clean['small'] = true;
        }

        return $clean;
    }

    /** The attributes it adds to the element's tag. */
    public static function attributes(mixed $animation): string
    {
        $clean = self::clean($animation);

        if ($clean === null) {
            return '';
        }

        $options = '';

        foreach (array_keys(self::OPTIONS[$clean['type']] ?? []) as $key) {
            $options .= isset($clean[$key]) ? " data-cms-{$key}=\"{$clean[$key]}\"" : '';
        }

        // The steps inside a scene say themselves how and when they move; only a scene tied to the scrolling needs motion.js.
        if ($clean['type'] === 'scene') {
            $play = $clean['play'] ?? 'enter';

            return " data-cms-scene=\"{$play}\"".($play === 'scroll' ? ' data-cms-motion="scene"'.(isset($clean['hold']) ? " data-cms-hold=\"{$clean['hold']}\"" : '') : '');
        }

        if (in_array($clean['type'], self::MOTION_TYPES, true)) {
            return " data-cms-motion=\"{$clean['type']}\" data-cms-strength=\"{$clean['strength']}\"{$options}".(isset($clean['color']) ? " data-cms-color=\"{$clean['color']}\"" : '').(isset($clean['small']) ? ' data-cms-small' : '');
        }

        if (in_array($clean['type'], self::SCROLL_TYPES, true)) {
            return ' data-cms-scroll="'.substr($clean['type'], 7)."\" data-cms-strength=\"{$clean['strength']}\"";
        }

        return " data-cms-animate=\"{$clean['type']}\" data-cms-duration=\"{$clean['duration']}\" data-cms-delay=\"{$clean['delay']}\""
            .($clean['stagger'] !== '0' && ! in_array($clean['type'], self::TEXT_TYPES, true) ? " data-cms-stagger=\"{$clean['stagger']}\"" : '')
            .(isset($clean['ease']) ? " data-cms-ease=\"{$clean['ease']}\"" : '').$options
            .(isset($clean['start']) ? ' data-cms-start="load"' : '')
            .(isset($clean['when']) ? " data-cms-when=\"{$clean['when']}\"" : '')
            .(isset($clean['order']) ? " data-cms-order=\"{$clean['order']}\"" : '')
            .($clean['repeat'] ? ' data-cms-repeat' : '');
    }
}
