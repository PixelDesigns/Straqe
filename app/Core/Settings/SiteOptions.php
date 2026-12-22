<?php

declare(strict_types=1);

namespace App\Core\Settings;

use DateTimeZone;

final class SiteOptions
{
    /** Keys of the date formats, see resources/js/lib/dates.ts. */
    public const array DATE_FORMATS = ['numeric', 'long', 'iso'];

    private const array LOCALES = ['hu', 'en', 'de', 'sk', 'ro', 'hr', 'sr', 'sl', 'uk', 'cs', 'pl', 'it', 'fr', 'es'];

    /** @return array<string, string> content languages by code */
    public static function locales(): array
    {
        return array_combine(self::LOCALES, array_map(fn (string $code): string => __("locales.{$code}"), self::LOCALES));
    }

    /** @return list<string> */
    public static function timezones(): array
    {
        return DateTimeZone::listIdentifiers();
    }
}
