<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * The scroll animation of an element (M12.4, M17.2): how it comes in when
 * it scrolls into view, its children one after the other, its text line by
 * line, or a movement tied to the scrolling itself. Drawn as data
 * attributes; base.css and a small script do the rest, and "reduce motion"
 * always wins. The same as builder/animation.ts.
 */
final class Animation
{
    /** Tied to the scrolling: CSS alone, nothing is hidden and no script runs. */
    public const array SCROLL_TYPES = ['scroll-parallax', 'scroll-fade', 'scroll-zoom'];

    public const array TYPES = ['fade', 'slide-up', 'slide-down', 'slide-left', 'slide-right', 'zoom', 'lines', ...self::SCROLL_TYPES];

    public const array DURATIONS = ['300', '600', '1000'];

    public const array DELAYS = ['0', '150', '300', '600'];

    /** The children one after the other, this many milliseconds apart. */
    public const array STAGGERS = ['0', '100', '200'];

    public const array STRENGTHS = ['1', '2', '3'];

    /** @return array{type: string, duration: string, delay: string, repeat: bool, stagger: string, strength: string}|null */
    public static function clean(mixed $animation): ?array
    {
        if (! is_array($animation) || ! in_array($animation['type'] ?? null, self::TYPES, true)) {
            return null;
        }

        return [
            'type' => (string) $animation['type'],
            'duration' => in_array($animation['duration'] ?? null, self::DURATIONS, true) ? (string) $animation['duration'] : '600',
            'delay' => in_array($animation['delay'] ?? null, self::DELAYS, true) ? (string) $animation['delay'] : '0',
            'repeat' => ($animation['repeat'] ?? false) === true,
            'stagger' => in_array($animation['stagger'] ?? null, self::STAGGERS, true) ? (string) $animation['stagger'] : '0',
            'strength' => in_array($animation['strength'] ?? null, self::STRENGTHS, true) ? (string) $animation['strength'] : '2',
        ];
    }

    /** The attributes it adds to the element's tag. */
    public static function attributes(mixed $animation): string
    {
        $clean = self::clean($animation);

        if ($clean === null) {
            return '';
        }

        if (in_array($clean['type'], self::SCROLL_TYPES, true)) {
            return ' data-cms-scroll="'.substr($clean['type'], 7)."\" data-cms-strength=\"{$clean['strength']}\"";
        }

        return " data-cms-animate=\"{$clean['type']}\" data-cms-duration=\"{$clean['duration']}\" data-cms-delay=\"{$clean['delay']}\""
            .($clean['stagger'] !== '0' && $clean['type'] !== 'lines' ? " data-cms-stagger=\"{$clean['stagger']}\"" : '')
            .($clean['repeat'] ? ' data-cms-repeat' : '');
    }
}
