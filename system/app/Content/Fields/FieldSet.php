<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;
use Closure;

/**
 * Works on all fields of an entry or a term at once, and goes into groups and
 * repeaters. A user who is not a developer neither sees nor changes the fields
 * of the developer: whatever is sent for them is replaced by the stored value.
 */
final readonly class FieldSet
{
    public function __construct(private FieldTypes $types) {}

    /**
     * @param  list<FieldDefinition>  $fields
     * @return array{rules: array<string, list<mixed>>, labels: array<string, string>}
     */
    public function rules(array $fields, bool $asDeveloper, bool $strict, string $prefix = 'fields'): array
    {
        $rules = [];
        $labels = [];

        foreach ($fields as $field) {
            if (! $asDeveloper && ! $field->clientEditable) {
                continue;
            }

            $path = "{$prefix}.{$field->key}";
            $type = $this->types->of($field);

            foreach ($type->rules($field, $path, $strict) as $key => $list) {
                $rules[$key] = $list;
                $labels[$key] = $field->label;
            }

            if ($type->hasSubFields()) {
                $nested = $this->rules($field->fields, $asDeveloper, $strict, $field->type === 'repeater' ? "{$path}.*" : $path);
                $rules = [...$rules, ...$nested['rules']];
                $labels = [...$labels, ...$nested['labels']];
            }
        }

        return compact('rules', 'labels');
    }

    /**
     * @param  list<FieldDefinition>  $fields
     * @param  array<mixed>  $input
     * @param  array<mixed>  $stored
     * @return array<string, mixed>
     */
    public function normalize(array $fields, array $input, array $stored, bool $asDeveloper): array
    {
        $values = [];

        foreach ($fields as $field) {
            $old = $stored[$field->key] ?? null;

            if (! $asDeveloper && ! $field->clientEditable) {
                $values[$field->key] = $old;

                continue;
            }

            $value = $input[$field->key] ?? null;

            $values[$field->key] = match ($field->type) {
                'group' => $this->normalize($field->fields, self::map($value), self::map($old), $asDeveloper),
                // The editability of a row is that of the whole repeater.
                'repeater' => array_map(
                    fn (mixed $row): array => $this->normalize($field->fields, self::map($row), [], true),
                    array_values(self::map($value)),
                ),
                default => $this->types->of($field)->normalize($value, $field),
            };
        }

        return $values;
    }

    /**
     * Values for the editor: complete, so every input has something to bind to.
     *
     * @param  list<FieldDefinition>  $fields
     * @param  array<mixed>  $stored
     * @return array<string, mixed>
     */
    public function toForm(array $fields, array $stored, bool $asDeveloper): array
    {
        $values = [];

        foreach ($fields as $field) {
            if (! $asDeveloper && ! $field->clientEditable) {
                continue;
            }

            $value = $stored[$field->key] ?? null;

            $values[$field->key] = match ($field->type) {
                'group' => (object) $this->toForm($field->fields, self::map($value), $asDeveloper),
                'repeater' => array_map(
                    fn (mixed $row): object => (object) $this->toForm($field->fields, self::map($row), true),
                    array_values(self::map($value)),
                ),
                default => $this->types->of($field)->toForm($value, $field),
            };
        }

        return $values;
    }

    /**
     * Stored form of a new entry.
     *
     * @param  list<FieldDefinition>  $fields
     * @return array<string, mixed>
     */
    public function defaults(array $fields): array
    {
        $values = [];

        foreach ($fields as $field) {
            $values[$field->key] = $field->type === 'group'
                ? $this->defaults($field->fields)
                : $this->normalize([$field], [$field->key => $field->default], [], true)[$field->key];
        }

        return $values;
    }

    /**
     * @param  list<FieldDefinition>  $fields
     * @param  array<mixed>  $stored
     */
    public function searchText(array $fields, array $stored): string
    {
        $parts = [];

        foreach ($this->walk($fields, $stored) as [, $field, $value]) {
            $parts[] = $this->types->of($field)->searchText($value, $field);
        }

        return implode(' ', array_filter($parts, fn (string $part): bool => $part !== ''));
    }

    /**
     * @param  array<string, FieldDefinition>  $fields  by dotted key
     * @param  array<mixed>  $stored
     * @return list<array{field_key: string, value_string: string|null, value_number: int|float|null, value_date: string|null}>
     */
    public function indexRows(array $fields, array $stored): array
    {
        $rows = [];

        foreach ($fields as $key => $field) {
            foreach ($this->types->of($field)->indexValues(data_get($stored, $key), $field) as $values) {
                $rows[] = ['field_key' => $key, 'value_string' => null, 'value_number' => null, 'value_date' => null, ...$values];
            }
        }

        return $rows;
    }

    /**
     * Everything the fields of one type point to, by dotted field key.
     *
     * @param  list<FieldDefinition>  $fields
     * @param  array<mixed>  $stored
     * @return array<string, list<string>>
     */
    public function references(array $fields, array $stored, string $type): array
    {
        $found = [];

        foreach ($this->walk($fields, $stored) as [$key, $field, $value]) {
            if ($field->type === $type) {
                $found[$key] = array_values(array_unique([...($found[$key] ?? []), ...ReferenceField::ids($value)]));
            }
        }

        return $found;
    }

    /**
     * Files that media fields and images in rich text point to, by field key.
     *
     * @param  list<FieldDefinition>  $fields
     * @param  array<mixed>  $stored
     * @return array<string, list<string>>
     */
    public function mediaReferences(array $fields, array $stored): array
    {
        $found = [];

        foreach ($this->walk($fields, $stored) as [$key, $field, $value]) {
            $ids = match ($field->type) {
                'media' => ReferenceField::ids($value),
                'richtext' => is_string($value) ? RichtextField::mediaIds($value) : [],
                default => [],
            };

            if ($ids !== []) {
                $found[$key] = array_values(array_unique([...($found[$key] ?? []), ...$ids]));
            }
        }

        return $found;
    }

    /**
     * Readable values by label, for comparing revisions.
     *
     * @param  list<FieldDefinition>  $fields
     * @param  array<mixed>  $stored
     * @return list<array{key: string, label: string, text: string}>
     */
    public function describe(array $fields, array $stored, bool $asDeveloper, string $labelPrefix = '', string $keyPrefix = ''): array
    {
        $rows = [];

        foreach ($fields as $field) {
            if (! $asDeveloper && ! $field->clientEditable) {
                continue;
            }

            $value = $stored[$field->key] ?? null;
            $label = $labelPrefix.$field->label;

            if ($field->type === 'group') {
                $rows = [...$rows, ...$this->describe($field->fields, self::map($value), $asDeveloper, "{$label} / ", "{$keyPrefix}{$field->key}.")];
            } else {
                $text = $field->type === 'repeater'
                    ? implode("\n", array_map(
                        fn (mixed $row): string => '• '.implode(' | ', array_filter(array_column($this->describe($field->fields, self::map($row), true), 'text'))),
                        array_values(self::map($value)),
                    ))
                    : $this->types->of($field)->display($value, $field);
                $rows[] = ['key' => $keyPrefix.$field->key, 'label' => $label, 'text' => $text];
            }
        }

        return $rows;
    }

    /**
     * Every plain field with its value; a field in a repeater comes once a row.
     *
     * @param  list<FieldDefinition>  $fields
     * @param  array<mixed>  $stored
     * @return iterable<array{string, FieldDefinition, mixed}>
     */
    private function walk(array $fields, array $stored, string $prefix = ''): iterable
    {
        foreach ($fields as $field) {
            $value = $stored[$field->key] ?? null;
            $key = $prefix.$field->key;

            if ($field->type === 'group') {
                yield from $this->walk($field->fields, self::map($value), "{$key}.");
            } elseif ($field->type === 'repeater') {
                foreach (self::map($value) as $row) {
                    yield from $this->walk($field->fields, self::map($row), "{$key}.");
                }
            } else {
                yield [$key, $field, $value];
            }
        }
    }

    /**
     * The words of the fields, each one given to the visitor and replaced by
     * what it gives back (M13.2): text, long text, rich text (as HTML), web
     * address, e-mail and the address and text of a link, in groups and
     * repeated rows too.
     *
     * @param  list<FieldDefinition>  $fields
     * @param  array<mixed>  $stored
     * @param  Closure(array{part: string, label: string}, string, bool): string  $visit
     * @return array<mixed>
     */
    public function replaceText(array $fields, array $stored, Closure $visit, string $labelPrefix = ''): array
    {
        foreach ($fields as $field) {
            $value = $stored[$field->key] ?? null;
            $label = $labelPrefix.$field->label;

            if ($field->type === 'group' && is_array($value)) {
                $stored[$field->key] = $this->replaceText($field->fields, $value, $visit, "{$label} / ");
            } elseif ($field->type === 'repeater' && is_array($value)) {
                foreach ($value as $index => $row) {
                    if (is_array($row)) {
                        $value[$index] = $this->replaceText($field->fields, $row, $visit, $label.' / '.((int) $index + 1).'. / ');
                    }
                }

                $stored[$field->key] = $value;
            } elseif ($field->type === 'richtext' && is_string($value)) {
                // The elements in it apart: their settings are not HTML.
                $stored[$field->key] = app(TextElements::class)->replace($value, fn (string $text, bool $isHtml): string => $visit(['part' => 'fields', 'label' => $label], $text, $isHtml));
            } elseif (in_array($field->type, ['text', 'textarea', 'url', 'email'], true) && is_string($value)) {
                $stored[$field->key] = $visit(['part' => 'fields', 'label' => $label], $value, false);
            } elseif ($field->type === 'link' && is_array($value)) {
                foreach (['url', 'label'] as $part) {
                    if (is_string($value[$part] ?? null)) {
                        $value[$part] = $visit(['part' => 'fields', 'label' => $label], $value[$part], false);
                    }
                }

                $stored[$field->key] = $value;
            }
        }

        return $stored;
    }

    /** @return array<mixed> */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
