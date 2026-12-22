<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

/** Common part of the types that store the ULIDs of something else. */
abstract class ReferenceField extends FieldType
{
    private const int MAX = 200;

    public function rules(FieldDefinition $field, string $path, bool $strict): array
    {
        return [
            $path => [$field->required && $strict ? 'required' : 'nullable', 'array', 'max:'.($field->isMultiple() ? self::MAX : 1)],
            "{$path}.*" => ['ulid', 'distinct'],
        ];
    }

    /** @return list<string> */
    public function normalize(mixed $value, FieldDefinition $field): array
    {
        $ids = self::ids($value);

        // Deleted ones are dropped silently, the order is kept.
        return $ids === [] ? [] : array_values(array_intersect($ids, $this->existing($ids, $field)));
    }

    public function toForm(mixed $value, FieldDefinition $field): mixed
    {
        return self::ids($value);
    }

    public function display(mixed $value, FieldDefinition $field): string
    {
        $titles = $this->titles(self::ids($value));

        return implode(', ', array_map(fn (string $id): string => $titles[$id] ?? __('content.deleted'), self::ids($value)));
    }

    public function publicDisplay(mixed $value, FieldDefinition $field): string
    {
        $titles = $this->publicTitles(self::ids($value));

        return implode(', ', array_values(array_filter(array_map(fn (string $id): ?string => $titles[$id] ?? null, self::ids($value)))));
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    protected function publicTitles(array $ids): array
    {
        return $this->titles($ids);
    }

    /** @return list<string> */
    public static function ids(mixed $value): array
    {
        return array_values(array_map(
            strtolower(...),
            array_filter(is_array($value) ? $value : [$value], is_string(...)),
        ));
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    abstract protected function existing(array $ids, FieldDefinition $field): array;

    /**
     * @param  list<string>  $ids
     * @return array<string, string> title by id
     */
    abstract protected function titles(array $ids): array;
}
