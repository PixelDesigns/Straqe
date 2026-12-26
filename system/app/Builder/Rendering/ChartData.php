<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

use App\Builder\Styles\StyleValue;

/**
 * The points of a chart (D-151): typed by hand, or read from the entries of
 * a query or the rows of a repeater field. Every kind of chart reads the same
 * points; the second value is the end of a range, the other series, a goal
 * or a target. The same steps are in resources/js/builder/chartData.ts.
 */
final class ChartData
{
    public const int MAX_POINTS = 100;

    /** What fills in the parts of a point made of data, like SlideData::SLOTS. */
    public const array SLOTS = ['label', 'value', 'to', 'image'];

    /** Only these can be a value by themselves: a date of the entry is no number. */
    private const string OWN = '/^(?:fields|row|shop|event)\./';

    /**
     * Keeps only well-formed points; one without a name and a value is none.
     *
     * @return list<array{label: string, value: string, to: string, text: string, color: string, color2: string, ink: string, image: string}>
     */
    public static function clean(mixed $points): array
    {
        $clean = [];

        foreach (is_array($points) ? array_values($points) : [] as $point) {
            if (! is_array($point) || count($clean) >= self::MAX_POINTS) {
                continue;
            }

            $one = [
                'label' => self::text($point['label'] ?? null, 200),
                'value' => self::decimal($point['value'] ?? null),
                'to' => self::decimal($point['to'] ?? null),
                'text' => self::text($point['text'] ?? null, 80),
                'color' => self::color($point['color'] ?? null),
                'color2' => self::color($point['color2'] ?? null),
                'ink' => self::color($point['ink'] ?? null),
                'image' => is_string($point['image'] ?? null) && preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $point['image']) === 1 ? $point['image'] : '',
            ];

            if ($one['label'] !== '' || $one['value'] !== '') {
                $clean[] = $one;
            }
        }

        return $clean;
    }

    /**
     * Cleaned for storing: without the parts that are empty.
     *
     * @return list<array<string, string>>|null
     */
    public static function store(mixed $points): ?array
    {
        $stored = array_map(fn (array $point): array => array_filter($point, fn (string $part): bool => $part !== ''), self::clean($points));

        return $stored === [] ? null : $stored;
    }

    /** @return list<string> the pictures before the rows, for the media the page loads */
    public static function mediaIds(mixed $points): array
    {
        return array_values(array_filter(array_column(self::clean($points), 'image')));
    }

    /**
     * The points to draw, from wherever the element takes them.
     *
     * @param  array<string, mixed>  $settings
     * @return list<array{label: string, value: string, to: string, text: string, color: string, color2: string, ink: string, image: string}>
     */
    public static function points(string $id, array $settings, RenderContext $context): array
    {
        $rows = in_array($settings['source'] ?? null, ['query', 'rows'], true) ? SlideData::rows($id, $settings, $context) : null;

        if ($rows === null) {
            return self::clean($settings['points'] ?? null);
        }

        $points = [];

        foreach ($rows as $row) {
            $points[] = self::point($settings, $row, $context->locale);
        }

        return self::clean($points);
    }

    /**
     * One point from the data of an entry or a row.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, array{kind: string, value: string}>  $row
     * @return array<string, string>
     */
    private static function point(array $settings, array $row, string $locale): array
    {
        $chosen = function (string $slot) use ($settings, $row): ?string {
            $key = $settings["{$slot}_from"] ?? null;

            return is_string($key) && $key !== '' ? ($row[$key]['value'] ?? '') : null;
        };
        $name = null;

        foreach ($row as $key => $data) {
            if ($name === null && $data['kind'] === 'text' && ($key === 'title' || ! isset($row['title']))) {
                $name = $key;
            }
        }

        // The value is another field than the name.
        $named = $chosen('label') === null ? $name : $settings['label_from'];
        $value = $chosen('value');

        if ($value === null) {
            foreach ($row as $key => $data) {
                if ($key !== $named && $data['kind'] === 'text' && preg_match(self::OWN, $key) === 1 && self::read($data['value'], $locale) !== '') {
                    $value = $data['value'];

                    break;
                }
            }
        }

        return [
            'label' => $chosen('label') ?? ($name === null ? '' : $row[$name]['value']),
            'value' => self::read($value ?? '', $locale),
            'to' => self::read($chosen('to') ?? '', $locale),
            'image' => explode(',', $chosen('image') ?? '')[0],
        ];
    }

    /** A number as it is stored: "12.5", at most three decimals; "" for anything else. */
    public static function decimal(mixed $value): string
    {
        return is_string($value) && preg_match('/^-?[0-9]{1,12}(?:\.[0-9]{1,3})?$/', $value) === 1 ? $value : '';
    }

    /**
     * A number as people write it ("1 250 Ft", "12,5%", "1.250,50"), in the
     * stored form; "" when it is not one number (a date, "10–15").
     */
    public static function read(string $text, string $locale): string
    {
        $text = str_replace("\u{2212}", '-', (string) preg_replace('/[ \t\r\n\x{a0}\x{202f}\x{2009}]+/u', '', $text));

        if (preg_match('/^[^0-9]*?(-?)([0-9][0-9.,]*)[^0-9]*$/u', $text, $match) !== 1) {
            return '';
        }

        $number = rtrim($match[2], '.,');
        $dots = substr_count($number, '.');
        $commas = substr_count($number, ',');

        // The mark of the decimals: the later of the two, or the only one that stands alone.
        if ($dots > 0 && $commas > 0) {
            $point = strrpos($number, '.') > strrpos($number, ',') ? '.' : ',';
        } else {
            $mark = $commas > 0 ? ',' : '.';
            $parts = explode($mark, $number);
            // "1.250" is a thousand, but in English "1,250" is.
            $thousand = count($parts) === 2 && strlen($parts[1]) === 3 && $parts[0] !== '0' && strlen($parts[0]) <= 3 && $mark === ($locale === 'en' ? ',' : '.');
            $point = count($parts) === 2 && ! $thousand ? $mark : '';
        }

        $halves = $point === '' ? [$number, ''] : explode($point, $number, 2);

        // What is left of the marks has to stand before groups of three.
        if (preg_match('/^[0-9]+$|^[0-9]{1,3}(?:([.,])[0-9]{3})(?:\1[0-9]{3})*$/', $halves[0]) !== 1 || preg_match('/^[0-9]*$/', $halves[1]) !== 1) {
            return '';
        }

        $whole = ltrim((string) preg_replace('/[.,]/', '', $halves[0]), '0');
        $rest = rtrim(substr($halves[1], 0, 3), '0');
        $found = ($whole === '' ? '0' : $whole).($rest === '' ? '' : ".{$rest}");

        return strlen($whole) > 12 ? '' : ($found === '0' ? '' : $match[1]).$found;
    }

    private static function text(mixed $value, int $limit): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $limit) : '';
    }

    private static function color(mixed $value): string
    {
        return is_string($value) && StyleValue::isValid(['name' => 'color', 'group' => '', 'kind' => 'color'], trim($value)) ? trim($value) : '';
    }
}
