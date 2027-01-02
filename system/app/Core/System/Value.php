<?php

declare(strict_types=1);

namespace App\Core\System;

/**
 * A value of unknown kind (a request, a setting, a JSON answer, a row of the
 * database) as what the code needs. A plain cast stops the request with an
 * error when a list arrives in the place of a text; here it is simply not one.
 */
final class Value
{
    public static function string(mixed $value, string $default = ''): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : $default;
    }

    /** Null for what is not a text or a number: for columns that can be empty. */
    public static function text(mixed $value): ?string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : null;
    }

    public static function int(mixed $value, int $default = 0): int
    {
        return is_scalar($value) ? (int) $value : $default;
    }

    public static function float(mixed $value, float $default = 0.0): float
    {
        return is_scalar($value) ? (float) $value : $default;
    }

    /** @return array<array-key, mixed> */
    public static function array(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @return array<string, mixed> by name; what has only a number is left out */
    public static function map(mixed $value): array
    {
        return array_filter(self::array($value), is_string(...), ARRAY_FILTER_USE_KEY);
    }

    /** @return list<mixed> */
    public static function list(mixed $value): array
    {
        return array_values(self::array($value));
    }

    /** @return list<string> the texts and numbers of a list */
    public static function strings(mixed $value): array
    {
        return array_values(array_map(self::string(...), array_filter(self::array($value), is_scalar(...))));
    }

    /** @return array<string, string> texts and numbers by their name or id */
    public static function texts(mixed $value): array
    {
        $texts = [];

        foreach (self::array($value) as $key => $one) {
            is_scalar($one) && $texts[(string) $key] = (string) $one;
        }

        return $texts;
    }

    /** @return list<array<string, mixed>> the rows of a list */
    public static function rows(mixed $value): array
    {
        return array_values(array_map(self::map(...), array_filter(self::array($value), is_array(...))));
    }
}
