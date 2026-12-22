<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

class DateField extends FieldType
{
    public function name(): string
    {
        return 'date';
    }

    public function isIndexable(): bool
    {
        return true;
    }

    public function normalize(mixed $value, FieldDefinition $field): ?string
    {
        return self::text($value);
    }

    public function indexValues(mixed $value, FieldDefinition $field): array
    {
        return is_string($value) ? [['value_date' => $value.' 00:00:00']] : [];
    }

    protected function valueRules(FieldDefinition $field): array
    {
        return ['date_format:Y-m-d'];
    }
}
