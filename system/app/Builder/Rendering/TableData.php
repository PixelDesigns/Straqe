<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * The columns and cells of a table (D-183): typed into its editor, or the
 * chosen fields of the entries of a query or of the rows of a repeater. A
 * cell is plain text with the signs of InlineMarks; "+" and "-" alone are
 * the icons for yes and no. The same steps are in
 * resources/js/builder/tableData.ts.
 */
final class TableData
{
    public const int MAX_COLUMNS = 20;

    public const int MAX_ROWS = 500;

    public const int MAX_CELL = 1000;

    /** The signs a cell can hold; a name of a column takes no link, it may be a button (sorting). */
    public const array MARKS = ['bold', 'italic', 'mark', 'link'];

    private const array ALIGN = ['center', 'right'];

    private const array WIDTH = ['narrow', 'wide'];

    /**
     * Only well-formed columns and cells, every row as long as the head.
     *
     * @return array{columns: list<array{label: string, align: string, width: string, from: string}>, rows: list<list<string>>}
     */
    public static function clean(mixed $table): array
    {
        $table = is_array($table) ? $table : [];
        $columns = self::columns($table['columns'] ?? null);
        $rows = [];

        foreach ($columns !== [] && is_array($table['rows'] ?? null) && array_is_list($table['rows']) ? array_slice($table['rows'], 0, self::MAX_ROWS) : [] as $row) {
            $row = is_array($row) && array_is_list($row) ? $row : [];
            $rows[] = array_map(fn (int $at): string => self::text($row[$at] ?? null, self::MAX_CELL), array_keys($columns));
        }

        return ['columns' => $columns, 'rows' => $rows];
    }

    /** @return list<array{label: string, align: string, width: string, from: string}> */
    public static function columns(mixed $columns): array
    {
        return array_map(function (mixed $column): array {
            $column = is_array($column) ? $column : [];
            $from = $column['from'] ?? null;

            return [
                'label' => self::text($column['label'] ?? null, 200),
                'align' => in_array($column['align'] ?? null, self::ALIGN, true) ? $column['align'] : '',
                'width' => in_array($column['width'] ?? null, self::WIDTH, true) ? $column['width'] : '',
                'from' => is_string($from) && preg_match('/^[a-z][a-z0-9_.]{0,80}$/D', $from) === 1 ? $from : '',
            ];
        }, is_array($columns) && array_is_list($columns) ? array_slice($columns, 0, self::MAX_COLUMNS) : []);
    }

    /**
     * Cleaned for storing; null for a table without columns.
     *
     * @return array{columns: list<array<string, string>>, rows: list<list<string>>}|null
     */
    public static function store(mixed $table): ?array
    {
        $clean = self::clean($table);

        return $clean['columns'] === [] ? null : ['columns' => array_map(self::kept(...), $clean['columns']), 'rows' => $clean['rows']];
    }

    /** @return list<array<string, string>>|null the columns made of data; one without a field is none */
    public static function storeFields(mixed $columns): ?array
    {
        $stored = array_values(array_map(self::kept(...), array_filter(self::columns($columns), fn (array $column): bool => $column['from'] !== '')));

        return $stored === [] ? null : $stored;
    }

    /**
     * The values of the chosen fields, or null when the table is typed by hand.
     *
     * @param  array<string, mixed>  $settings
     * @return array{columns: list<array{label: string, align: string, width: string, from: string}>, rows: list<list<array{kind: string, value: string}>>, links: list<string>}|null
     */
    public static function fromData(string $id, array $settings, RenderContext $context): ?array
    {
        if (! in_array($settings['source'] ?? null, ['query', 'rows'], true)) {
            return null;
        }

        $columns = array_values(array_filter(self::columns($settings['fields'] ?? null), fn (array $column): bool => $column['from'] !== ''));
        $rows = [];
        $links = [];

        foreach ($columns === [] ? [] : array_slice(SlideData::rows($id, $settings, $context) ?? [], 0, self::MAX_ROWS) as $data) {
            $rows[] = array_map(fn (array $column): array => $data[$column['from']] ?? ['kind' => 'text', 'value' => ''], $columns);
            $links[] = $data['url']['value'] ?? '';
        }

        return ['columns' => $columns, 'rows' => $rows, 'links' => $links];
    }

    /**
     * @param  array{label: string, align: string, width: string, from: string}  $column
     * @return array<string, string>
     */
    private static function kept(array $column): array
    {
        return array_filter($column, fn (string $part, string $key): bool => $part !== '' || $key === 'label', ARRAY_FILTER_USE_BOTH);
    }

    private static function text(mixed $value, int $limit): string
    {
        return is_string($value) ? mb_substr(trim(str_replace("\r\n", "\n", $value)), 0, $limit) : '';
    }
}
