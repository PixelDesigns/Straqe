<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

/** FieldSet goes into the sub-fields, this only describes the container. */
class GroupField extends FieldType
{
    public function name(): string
    {
        return 'group';
    }

    public function hasSubFields(): bool
    {
        return true;
    }

    public function rules(FieldDefinition $field, string $path, bool $strict): array
    {
        return [$path => ['nullable', 'array']];
    }

    public function normalize(mixed $value, FieldDefinition $field): mixed
    {
        return $value;
    }
}
