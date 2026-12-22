<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;
use App\Core\Settings\SiteTime;

/** Stored in UTC (2026-12-16T09:30:00Z), edited in the time zone of the site. */
class DatetimeField extends FieldType
{
    public function __construct(private readonly SiteTime $time) {}

    public function name(): string
    {
        return 'datetime';
    }

    public function isIndexable(): bool
    {
        return true;
    }

    public function normalize(mixed $value, FieldDefinition $field): ?string
    {
        $text = self::text($value);

        return $text === null ? null : $this->time->fromInput($text)->format('Y-m-d\TH:i:s\Z');
    }

    public function toForm(mixed $value, FieldDefinition $field): ?string
    {
        return is_string($value) ? $this->time->toInput($value) : null;
    }

    public function indexValues(mixed $value, FieldDefinition $field): array
    {
        return is_string($value) ? [['value_date' => str_replace(['T', 'Z'], [' ', ''], $value)]] : [];
    }

    public function display(mixed $value, FieldDefinition $field): string
    {
        return is_string($value) ? str_replace('T', ' ', $this->time->toInput($value)) : '';
    }

    protected function valueRules(FieldDefinition $field): array
    {
        return ['date_format:Y-m-d\TH:i'];
    }
}
