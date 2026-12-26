<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

class ToggleField extends FieldType
{
    public function name(): string
    {
        return 'toggle';
    }

    public function isIndexable(): bool
    {
        return true;
    }

    public function rules(FieldDefinition $field, string $path, bool $strict): array
    {
        // "Required" has no meaning here: off is an answer as well.
        return [$path => ['nullable', 'boolean']];
    }

    public function normalize(mixed $value, FieldDefinition $field): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public function toForm(mixed $value, FieldDefinition $field): bool
    {
        return $value === true;
    }

    public function indexValues(mixed $value, FieldDefinition $field): array
    {
        return [['value_number' => $value === true ? 1 : 0]];
    }

    public function display(mixed $value, FieldDefinition $field): string
    {
        return __($value === true ? 'content.yes' : 'content.no');
    }
}
