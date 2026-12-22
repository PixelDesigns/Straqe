<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * The scroll animation of an element (M12.4): how it comes in when it
 * scrolls into view. Drawn as data attributes; base.css and a small script
 * do the rest, and "reduce motion" always wins. The same as builder/animation.ts.
 */
final class Animation
{
    public const array TYPES = ['fade', 'slide-up', 'slide-down', 'slide-left', 'slide-right', 'zoom'];

    public const array DURATIONS = ['300', '600', '1000'];

    public const array DELAYS = ['0', '150', '300', '600'];

    /** @return array{type: string, duration: string, delay: string, repeat: bool}|null */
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
        ];
    }

    /** The attributes it adds to the element's tag. */
    public static function attributes(mixed $animation): string
    {
        $clean = self::clean($animation);

        return $clean === null ? '' : " data-cms-animate=\"{$clean['type']}\" data-cms-duration=\"{$clean['duration']}\" data-cms-delay=\"{$clean['delay']}\"".($clean['repeat'] ? ' data-cms-repeat' : '');
    }
}
