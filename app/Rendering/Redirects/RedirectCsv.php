<?php

declare(strict_types=1);

namespace App\Rendering\Redirects;

use App\Core\System\CentralEuropeanText;

/**
 * The rows of a redirects CSV file (M13.1): "old address, new address[,
 * 301|302]", separated by comma, semicolon (Hungarian Excel) or tab. A first
 * row that is not an address is taken as the header.
 */
final class RedirectCsv
{
    public const MAX_ROWS = 5000;

    /**
     * @return list<array{line: int, source: string, target: string, status: string}>|null null when it is not text
     */
    public static function rows(string $text): ?array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;

        // Text only, no binary file.
        if (preg_match('/[\x00-\x08\x0E-\x1F]/', $text) === 1) {
            return null;
        }

        $text = CentralEuropeanText::toUtf8($text);
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $first = (string) ($lines[0] ?? '');
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $mark): int => substr_count($first, $mark))->first() ?? ',';
        $rows = [];

        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }

            $cells = array_map(fn (?string $cell): string => trim((string) $cell), str_getcsv($line, $delimiter, '"', ''));

            if ($index === 0 && ! self::isAddress($cells[0])) {
                continue;
            }

            $rows[] = ['line' => $index + 1, 'source' => $cells[0], 'target' => $cells[1] ?? '', 'status' => ($cells[2] ?? '') === '' ? '301' : $cells[2]];

            if (count($rows) > self::MAX_ROWS) {
                break;
            }
        }

        return $rows;
    }

    private static function isAddress(string $cell): bool
    {
        return str_starts_with($cell, '/') || preg_match('#^https?://#i', $cell) === 1;
    }
}
