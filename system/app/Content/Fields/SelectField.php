<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;
use App\Core\Language\LocalizedText;
use Illuminate\Validation\Rule;

class SelectField extends FieldType
{
    public function name(): string
    {
        return 'select';
    }

    public function options(): array
    {
        return ['options', 'multiple'];
    }

    public function isIndexable(): bool
    {
        return true;
    }

    public function definitionProblems(array $definition): array
    {
        $options = $definition['options'] ?? null;
        $problems = self::flagProblems($definition['multiple'] ?? null, 'multiple');

        if (! is_array($options) || $options === [] || array_is_list($options) || ! array_all($options, fn (mixed $label): bool => is_string($label) || LocalizedText::isValid($label))) {
            $problems[] = ['bad_options', 'options', []];
        }

        return $problems;
    }

    public function rules(FieldDefinition $field, string $path, bool $strict): array
    {
        $presence = $field->required && $strict ? 'required' : 'nullable';
        $known = Rule::in(array_keys($this->choices($field)));

        return $field->isMultiple()
            ? [$path => [$presence, 'array'], "{$path}.*" => ['distinct', $known]]
            : [$path => [$presence, $known]];
    }

    /** @return string|list<string>|null */
    public function normalize(mixed $value, FieldDefinition $field): string|array|null
    {
        return $field->isMultiple() ? $this->values($value) : self::text($value);
    }

    public function toForm(mixed $value, FieldDefinition $field): mixed
    {
        // It may have been a list before its definition changed.
        return $field->isMultiple() ? $this->values($value) : (is_array($value) ? $this->values($value)[0] ?? null : $value);
    }

    public function searchText(mixed $value, FieldDefinition $field): string
    {
        return $this->display($value, $field);
    }

    public function indexValues(mixed $value, FieldDefinition $field): array
    {
        return array_map(fn (string $item): array => ['value_string' => mb_substr($item, 0, 191)], $this->values($value));
    }

    public function display(mixed $value, FieldDefinition $field): string
    {
        $choices = $this->choices($field);

        return implode(', ', array_map(fn (string $item): string => $choices[$item] ?? $item, $this->values($value)));
    }

    /** @return list<string> */
    private function values(mixed $value): array
    {
        return array_values(array_map(strval(...), array_filter(is_array($value) ? $value : [$value], fn (mixed $item): bool => is_scalar($item) && $item !== '')));
    }

    /** @return array<string|int, string> */
    protected function choices(FieldDefinition $field): array
    {
        /** @var array<string|int, string> $options */
        $options = $field->options['options'] ?? [];

        return $options;
    }
}
