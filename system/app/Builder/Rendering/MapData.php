<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * What a map and its places point to: an address or a point, already as an
 * address of the web takes it. The same steps are in
 * resources/js/builder/mapData.ts.
 */
final class MapData
{
    /** "47.4979, 19.0402" as "47.4979,19.0402"; '' for anything else. */
    public static function point(mixed $text): string
    {
        if (! is_string($text) || preg_match('/^[ \t]*(-?[0-9]{1,2}(?:\.[0-9]{1,12})?)[ \t]*[,; ][ \t]*(-?[0-9]{1,3}(?:\.[0-9]{1,12})?)[ \t]*$/', $text, $match) !== 1) {
            return '';
        }

        return abs((float) $match[1]) <= 90 && abs((float) $match[2]) <= 180 ? "{$match[1]},{$match[2]}" : '';
    }

    /** The id of a map made in Google My Maps, from its link. */
    public static function mine(mixed $link): string
    {
        return is_string($link) && preg_match('/google\.[a-z.]{2,6}\/maps\/d\/[^#]*[?&]mid=([A-Za-z0-9_-]{10,80})/', $link, $match) === 1 ? $match[1] : '';
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{query: string, shown: string, map_href: string, route_href: string}
     */
    public static function map(string $source, array $settings): array
    {
        $address = trim(is_string($settings['address'] ?? null) ? $settings['address'] : '');
        $query = match ($source) {
            'osm' => self::point($settings['point'] ?? null),
            'mymaps' => self::mine($settings['mymaps'] ?? null),
            default => rawurlencode($address),
        };

        return [
            'query' => $query,
            'shown' => $source === 'google' ? Html::escape($address) : '',
            'map_href' => match ($source) {
                'osm' => $query === '' ? '' : 'https://www.openstreetmap.org/?mlat='.str_replace(',', '&amp;mlon=', $query).'#map=16/'.str_replace(',', '/', $query),
                'mymaps' => "https://www.google.com/maps/d/viewer?mid={$query}",
                default => "https://www.google.com/maps/search/?api=1&amp;query={$query}",
            },
            'route_href' => self::route($query),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{query: string, tel: string, mail: string, route_href: string}
     */
    public static function place(array $settings): array
    {
        $text = fn (string $key): string => is_string($settings[$key] ?? null) ? trim($settings[$key]) : '';
        $point = self::point($text('point'));
        $query = $point !== '' ? $point : rawurlencode($text('address'));

        return [
            'query' => $query,
            'tel' => (string) preg_replace('/(?!^\+)[^0-9]/', '', $text('phone')),
            'mail' => preg_match('/^[^\s@<>"\'&?]+@[^\s@<>"\'&?]+$/', $text('email')) === 1 ? $text('email') : '',
            'route_href' => self::route($query),
        ];
    }

    private static function route(string $query): string
    {
        return "https://www.google.com/maps/dir/?api=1&amp;destination={$query}";
    }
}
