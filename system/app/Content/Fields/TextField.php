<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

class TextField extends FieldType
{
    protected const int MAX = 255;

    public function name(): string
    {
        return 'text';
    }

    public function options(): array
    {
        return ['max'];
    }

    public function isIndexable(): bool
    {
        return true;
    }

    public function definitionProblems(array $definition): array
    {
        return self::numberProblems(max: $definition['max'] ?? null);
    }

    public function normalize(mixed $value, FieldDefinition $field): ?string
    {
        return self::text($value);
    }

    public function searchText(mixed $value, FieldDefinition $field): string
    {
        return is_string($value) ? $value : '';
    }

    public function indexValues(mixed $value, FieldDefinition $field): array
    {
        return is_string($value) ? [['value_string' => mb_substr($value, 0, 191)]] : [];
    }

    protected function valueRules(FieldDefinition $field): array
    {
        return ['string', 'max:'.($field->number('max') ?? static::MAX)];
    }
}
