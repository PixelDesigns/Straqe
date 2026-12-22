<?php

declare(strict_types=1);

namespace App\Shop\Tax;

/** The countries a shop can sell to, and the standard VAT rates of the EU. */
final class Countries
{
    /**
     * In hundredths of a percent, as of January 2026 (checked on 2026-12-19).
     * Only what a new row starts with: the rates used are in the settings.
     */
    public const array EU = [
        'AT' => 2000, 'BE' => 2100, 'BG' => 2000, 'CY' => 1900, 'CZ' => 2100, 'DE' => 1900, 'DK' => 2500, 'EE' => 2400, 'ES' => 2100,
        'FI' => 2550, 'FR' => 2000, 'GR' => 2400, 'HR' => 2500, 'HU' => 2700, 'IE' => 2300, 'IT' => 2200, 'LT' => 2100, 'LU' => 1700,
        'LV' => 2100, 'MT' => 1800, 'NL' => 2100, 'PL' => 2300, 'PT' => 2300, 'RO' => 2100, 'SE' => 2500, 'SI' => 2200, 'SK' => 2300,
    ];

    /** @var array<string, array<string, string>> */
    private static array $names = [];

    public static function isEu(string $country): bool
    {
        return isset(self::EU[$country]);
    }

    /** Greece has another code in its VAT numbers. */
    public static function vatPrefix(string $country): string
    {
        return $country === 'GR' ? 'EL' : $country;
    }

    /** @return array<string, string> by code, in the order of the names (scripts/build-countries.mjs) */
    public static function names(string $locale): array
    {
        if (! isset(self::$names[$locale])) {
            $file = resource_path('shop/countries/'.(preg_match('/^[a-z]{2}$/', $locale) === 1 ? $locale : 'en').'.json');
            /** @var array<string, string> $names */
            $names = json_decode((string) file_get_contents(is_file($file) ? $file : resource_path('shop/countries/en.json')), true);
            self::$names[$locale] = $names;
        }

        return self::$names[$locale];
    }

    public static function name(string $country, string $locale): string
    {
        return self::names($locale)[$country] ?? $country;
    }
}
