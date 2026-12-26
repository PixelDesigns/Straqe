<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

/** FieldSet goes into the rows, this only describes the container. */
class RepeaterField extends FieldType
{
    private const int MAX = 200;

    public function name(): string
    {
        return 'repeater';
    }

    public function options(): array
    {
        return ['min_items', 'max_items'];
    }

    public function hasSubFields(): bool
    {
        return true;
    }

    public function definitionProblems(array $definition): array
    {
        return self::numberProblems(
            min_items: $definition['min_items'] ?? null,
            max_items: $definition['max_items'] ?? null,
        );
    }

    public function rules(FieldDefinition $field, string $path, bool $strict): array
    {
        $rules = [$field->required && $strict ? 'required' : 'nullable', 'array', 'max:'.($field->number('max_items') ?? self::MAX)];

        if ($strict && $field->number('min_items') !== null) {
            $rules[] = 'min:'.$field->number('min_items');
        }

        return [$path => $rules, "{$path}.*" => ['array']];
    }

    public function normalize(mixed $value, FieldDefinition $field): mixed
    {
        return $value;
    }
}
