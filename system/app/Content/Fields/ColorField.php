<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

class ColorField extends FieldType
{
    public function name(): string
    {
        return 'color';
    }

    public function normalize(mixed $value, FieldDefinition $field): ?string
    {
        $text = self::text($value);

        return $text === null ? null : strtolower($text);
    }

    protected function valueRules(FieldDefinition $field): array
    {
        return ['string', 'regex:/^#([0-9a-f]{6}|[0-9a-f]{8})$/i'];
    }
}
