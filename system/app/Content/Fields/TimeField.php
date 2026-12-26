<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

/** A time of the day without a date ("09:30"), in the time zone of the site. */
class TimeField extends FieldType
{
    public function name(): string
    {
        return 'time';
    }

    public function normalize(mixed $value, FieldDefinition $field): ?string
    {
        return self::text($value);
    }

    protected function valueRules(FieldDefinition $field): array
    {
        return ['date_format:H:i'];
    }
}
