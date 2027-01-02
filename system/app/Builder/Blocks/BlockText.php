<?php

declare(strict_types=1);

namespace App\Builder\Blocks;

use App\Builder\Elements\ElementRegistry;
use App\Content\Models\Entry;
use App\Core\System\Value;
use Closure;

/**
 * The words of the builder content for search and replace (M13.2): the
 * text, long text, rich text, list and link settings of every element, and
 * the names in a chart. A
 * value bound to the entry's data is not a text and stays as it is.
 */
final readonly class BlockText
{
    private const array TYPES = ['text', 'textarea', 'richtext', 'list', 'link', 'points', 'table', 'fields'];

    public function __construct(private ElementRegistry $elements) {}

    /** @param  Closure(array<string, string>, string, bool): string  $visit */
    public function walk(Entry $entry, Closure $visit): void
    {
        if (is_array($entry->blocks) && $entry->blocks !== []) {
            $entry->blocks = $this->nodes($entry->blocks, $visit);
        }
    }

    /**
     * @param  list<array<mixed>>  $tree
     * @param  Closure(array<string, string>, string, bool): string  $visit
     * @return list<array<mixed>>
     */
    public function tree(array $tree, Closure $visit): array
    {
        return array_values(array_filter($this->nodes($tree, $visit), is_array(...)));
    }

    /**
     * @param  array<mixed>  $nodes
     * @param  Closure(array<string, string>, string, bool): string  $visit
     * @return list<mixed>
     */
    private function nodes(array $nodes, Closure $visit): array
    {
        foreach ($nodes as $index => $node) {
            if (! is_array($node)) {
                continue;
            }

            $definition = $this->elements->find(Value::string($node['type'] ?? ''));

            $settings = Value::array($node['settings'] ?? null);

            foreach ($definition === null ? [] : $definition->settings as $setting) {
                $key = $setting['key'];
                $type = $setting['type'];
                // What stands behind a box is not its text.
                $value = isset($setting['panel']) ? null : ($settings[$key] ?? null);

                if (! in_array($type, self::TYPES, true) || $value === null) {
                    continue;
                }

                $where = ['part' => 'blocks', 'element' => Value::string($node['type']), 'setting' => $key];

                if (is_string($value) && ! in_array($type, ['link', 'list', 'points', 'table', 'fields'], true)) {
                    $settings[$key] = $visit($where, $value, $type === 'richtext');
                } elseif ($type === 'list' && is_array($value)) {
                    $settings[$key] = array_map(fn (mixed $item): mixed => is_string($item) ? $visit($where, $item, false) : $item, $value);
                } elseif ($type === 'link' && is_array($value) && is_string($value['url'] ?? null)) {
                    $settings[$key] = [...$value, 'url' => $visit($where, $value['url'], false)];
                } elseif ($type === 'points' && is_array($value)) {
                    $settings[$key] = array_map(fn (mixed $point): mixed => is_array($point) ? $this->point($point, $where, $visit) : $point, $value);
                } elseif ($type === 'fields' && is_array($value)) {
                    $settings[$key] = $this->columns($value, $where, $visit);
                } elseif ($type === 'table' && is_array($value)) {
                    $settings[$key] = [
                        'columns' => $this->columns(is_array($value['columns'] ?? null) ? $value['columns'] : [], $where, $visit),
                        'rows' => array_map(fn (mixed $row): array => array_map(
                            fn (mixed $cell): mixed => is_string($cell) && $cell !== '' ? $visit($where, $cell, false) : $cell,
                            is_array($row) ? $row : [],
                        ), is_array($value['rows'] ?? null) ? $value['rows'] : []),
                    ];
                }
            }

            if ($settings !== []) {
                $node['settings'] = $settings;
            }

            if (is_array($node['children'] ?? null)) {
                $node['children'] = $this->nodes($node['children'], $visit);
            }

            $nodes[$index] = $node;
        }

        return array_values($nodes);
    }

    /**
     * The names of the columns of a table.
     *
     * @param  array<mixed>  $columns
     * @param  array<string, string>  $where
     * @param  Closure(array<string, string>, string, bool): string  $visit
     * @return array<mixed>
     */
    private function columns(array $columns, array $where, Closure $visit): array
    {
        return array_map(fn (mixed $column): mixed => is_array($column) && is_string($column['label'] ?? null) && $column['label'] !== ''
            ? [...$column, 'label' => $visit($where, $column['label'], false)]
            : $column, $columns);
    }

    /**
     * The words of one row of a chart; its numbers are not words.
     *
     * @param  array<mixed>  $point
     * @param  array<string, string>  $where
     * @param  Closure(array<string, string>, string, bool): string  $visit
     * @return array<mixed>
     */
    private function point(array $point, array $where, Closure $visit): array
    {
        foreach (['label', 'text'] as $part) {
            if (is_string($point[$part] ?? null)) {
                $point[$part] = $visit($where, $point[$part], false);
            }
        }

        return $point;
    }
}
