<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

/**
 * Server side of a field type. The other half is a Vue component in
 * resources/js/components/fields. To add a type, write these two and
 * list them in FieldTypes and in FieldInput.vue.
 */
abstract class FieldType
{
    abstract public function name(): string;

    /** @return list<string> settings besides the common ones */
    public function options(): array
    {
        return [];
    }

    public function isIndexable(): bool
    {
        return false;
    }

    public function hasSubFields(): bool
    {
        return false;
    }

    /**
     * Checks the settings of the type in a definition file.
     *
     * @param  array<mixed>  $definition
     * @return list<array{string, string, array<string, string>}> message, setting, replacements
     */
    public function definitionProblems(array $definition): array
    {
        return [];
    }

    /**
     * Validation rules by path. Required fields only count when $strict, so a
     * draft can be saved unfinished.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(FieldDefinition $field, string $path, bool $strict): array
    {
        return [$path => [$field->required && $strict ? 'required' : 'nullable', ...$this->valueRules($field)]];
    }

    /** Turns a valid input into the stored form. */
    abstract public function normalize(mixed $value, FieldDefinition $field): mixed;

    /** Turns the stored form into what the input component works with. */
    public function toForm(mixed $value, FieldDefinition $field): mixed
    {
        return $value;
    }

    /** Text for the full-text search. */
    public function searchText(mixed $value, FieldDefinition $field): string
    {
        return '';
    }

    /**
     * Rows of entry_field_index.
     *
     * @return list<array{value_string?: string, value_number?: int|float, value_date?: string}>
     */
    public function indexValues(mixed $value, FieldDefinition $field): array
    {
        return [];
    }

    /**
     * Settings the editor needs beside those of the definition file, worked
     * out when the page is drawn (e.g. the content types to choose from).
     *
     * @return array<string, mixed>
     */
    public function clientOptions(FieldDefinition $field): array
    {
        return [];
    }

    /** Readable form for comparing revisions and for lists. */
    public function display(mixed $value, FieldDefinition $field): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** The same on the public site: nothing of what is not published. */
    public function publicDisplay(mixed $value, FieldDefinition $field): string
    {
        return $this->display($value, $field);
    }

    /** @return list<mixed> */
    protected function valueRules(FieldDefinition $field): array
    {
        return [];
    }

    protected static function text(mixed $value): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        return $text === '' ? null : $text;
    }

    /** @return list<array{string, string, array<string, string>}> */
    protected static function numberProblems(mixed ...$options): array
    {
        $problems = [];

        foreach ($options as $name => $value) {
            if ($value !== null && ! is_int($value) && ! is_float($value)) {
                $problems[] = ['not_a_number', (string) $name, []];
            }
        }

        return $problems;
    }

    /** @return list<array{string, string, array<string, string>}> */
    protected static function flagProblems(mixed $value, string $name): array
    {
        return $value === null || is_bool($value) ? [] : [['not_a_boolean', $name, []]];
    }
}
