<?php

declare(strict_types=1);

namespace App\Shop\Import;

use App\Core\System\CentralEuropeanText;
use App\Core\System\Csv;

/**
 * The rows of a products CSV file in the format of WooCommerce's export,
 * with its English or Hungarian column names; ours is the same (M15.10).
 */
final class ProductCsv
{
    public const int MAX_ROWS = 5000;

    public const array COLUMNS = [
        'id' => ['id', 'azonosító'],
        'type' => ['type', 'típus'],
        'sku' => ['sku', 'cikkszám'],
        'name' => ['name', 'név'],
        'published' => ['published', 'közzétéve'],
        'short_description' => ['short description', 'rövid leírás'],
        'description' => ['description', 'leírás'],
        'sale_from' => ['date sale price starts', 'akciós ár első napja'],
        'sale_until' => ['date sale price ends', 'akciós ár utolsó napja'],
        'tax_class' => ['tax class', 'adózási osztály'],
        'in_stock' => ['in stock?', 'raktáron?'],
        'stock' => ['stock', 'készlet'],
        'weight' => ['weight (kg)', 'tömeg (kg)'],
        'weight_g' => ['weight (g)', 'tömeg (g)'],
        'sale_price' => ['sale price', 'akciós ár'],
        'regular_price' => ['regular price', 'normál ár'],
        'categories' => ['categories', 'kategória', 'kategóriák'],
        'images' => ['images', 'képek'],
        'parent' => ['parent', 'fő'],
    ];

    /**
     * @return array{rows: list<array<string, string>>, lines: list<int>}|null null when it is not a products CSV
     */
    public static function read(string $text): ?array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;

        if (str_contains($text, "\0")) {
            return null;
        }

        // Saved again by a Hungarian Excel.
        $text = CentralEuropeanText::toUtf8($text);
        $first = strtok($text, "\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $mark): int => substr_count($first, $mark))->first() ?? ',';
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return null;
        }

        fwrite($stream, $text);
        rewind($stream);
        $header = fgetcsv($stream, null, $delimiter, '"', '');
        $keys = array_map(fn (?string $name): ?string => self::key((string) $name), is_array($header) ? $header : []);

        if (! in_array('name', $keys, true) || (! in_array('regular_price', $keys, true) && ! in_array('type', $keys, true))) {
            fclose($stream);

            return null;
        }

        $rows = [];
        $lines = [];
        $line = 1;

        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false && count($rows) < self::MAX_ROWS) {
            $line++;

            if ($cells === [null]) {
                continue;
            }

            $row = [];

            foreach ($keys as $index => $key) {
                if ($key !== null) {
                    $row[$key] = Csv::plain(trim((string) ($cells[$index] ?? '')));
                }
            }

            $rows[] = $row;
            $lines[] = $line;
        }

        fclose($stream);

        return ['rows' => $rows, 'lines' => $lines];
    }

    /** "Attribute 2 value(s)" → "attr2_values"; unknown → null. */
    private static function key(string $name): ?string
    {
        $name = mb_strtolower(trim($name));

        foreach (self::COLUMNS as $key => $names) {
            if (in_array($name, $names, true)) {
                return $key;
            }
        }

        $patterns = [
            '/^attribute (\d+) name$/u' => '_name', '/^tulajdonság neve (\d+)$/u' => '_name',
            '/^attribute (\d+) value\(s\)$/u' => '_values', '/^tulajdonság \((\d+)\) értéke\(i\)$/u' => '_values',
        ];

        foreach ($patterns as $pattern => $suffix) {
            if (preg_match($pattern, $name, $match) === 1) {
                return 'attr'.$match[1].$suffix;
            }
        }

        return null;
    }

    /**
     * "S, M, L" with "\," for a comma inside a value.
     *
     * @return list<string>
     */
    public static function split(string $list): array
    {
        $parts = preg_split('/(?<!\\\\),/', $list) ?: [];

        return array_values(array_filter(array_map(fn (string $part): string => trim(str_replace('\\,', ',', $part)), $parts), fn (string $part): bool => $part !== ''));
    }

    /** "1 234,5" or "1234.50"; null when it is no number. */
    public static function decimal(string $value): ?string
    {
        $value = str_replace([' ', "\u{a0}"], '', $value);

        if (str_contains($value, ',') && ! str_contains($value, '.')) {
            $value = str_replace(',', '.', $value);
        }

        if (preg_match('/^\d{1,9}(\.\d+)?$/', $value) !== 1) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $value), 2, '');

        return $whole.($fraction === '' ? '' : '.'.substr($fraction, 0, 4));
    }
}
