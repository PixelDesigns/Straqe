<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

class NumberField extends FieldType
{
    public function name(): string
    {
        return 'number';
    }

    public function options(): array
    {
        return ['min', 'max', 'step'];
    }

    public function isIndexable(): bool
    {
        return true;
    }

    public function definitionProblems(array $definition): array
    {
        return self::numberProblems(
            min: $definition['min'] ?? null,
            max: $definition['max'] ?? null,
            step: $definition['step'] ?? null,
        );
    }

    public function normalize(mixed $value, FieldDefinition $field): int|float|null
    {
        // Adding zero gives an integer or a float, whichever it is.
        return is_numeric($value) ? $value + 0 : null;
    }

    public function indexValues(mixed $value, FieldDefinition $field): array
    {
        return is_int($value) || is_float($value) ? [['value_number' => $value]] : [];
    }

    protected function valueRules(FieldDefinition $field): array
    {
        $rules = ['numeric', 'between:-99999999999999,99999999999999'];

        foreach (['min' => 'min', 'max' => 'max', 'step' => 'multiple_of'] as $option => $rule) {
            if ($field->number($option) !== null) {
                $rules[] = "{$rule}:{$field->number($option)}";
            }
        }

        return $rules;
    }
}
