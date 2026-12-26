<?php

declare(strict_types=1);

namespace App\Core\Money;

/**
 * Money in whole ten-thousandths (7866.1417 is 78661417), rates in hundredths
 * of a percent (27% is 2700): no float, so no lost fillér. The editor counts
 * the same way (resources/js/lib/price.ts); tests/fixtures/shop/prices.json
 * runs on both.
 */
final class Price
{
    public const int UNIT = 10_000;

    /** Nine digits before the point. */
    public const int MAX = 999_999_999 * self::UNIT;

    /** Digits after the point that can be paid in. The EU's currencies (Bulgaria has the euro since 2026), the dollar, the yuan and the rouble. */
    public const array CURRENCIES = ['HUF' => 0, 'EUR' => 2, 'CZK' => 2, 'DKK' => 2, 'PLN' => 2, 'RON' => 2, 'SEK' => 2, 'USD' => 2, 'CNY' => 2, 'RUB' => 2];

    private const array SIGNS = ['HUF' => 'Ft', 'EUR' => '€', 'CZK' => 'Kč', 'DKK' => 'kr.', 'PLN' => 'zł', 'RON' => 'lei', 'SEK' => 'kr', 'USD' => '$', 'CNY' => '¥', 'RUB' => '₽'];

    /** Between thousands and before the decimals, where it is not a space and a comma. */
    private const array SEPARATORS = ['en' => [',', '.'], 'de' => ['.', ','], 'it' => ['.', ','], 'es' => ['.', ','], 'ro' => ['.', ','], 'hr' => ['.', ','], 'sr' => ['.', ','], 'sl' => ['.', ',']];

    /**
     * What stands between the thousands and before the decimals in a language.
     *
     * @return array{0: string, 1: string}
     */
    public static function separators(string $locale): array
    {
        return self::SEPARATORS[$locale] ?? ["\u{a0}", ','];
    }

    /** "7866.1417", with a point; null when it is not a price. */
    public static function parse(string $decimal): ?int
    {
        if (preg_match('/^(\d{1,9})(?:\.(\d{1,4}))?$/', $decimal, $match) !== 1) {
            return null;
        }

        return (int) $match[1] * self::UNIT + (int) str_pad($match[2] ?? '', 4, '0');
    }

    /** "7866.1417", without zeros at the end. */
    public static function decimal(int $amount): string
    {
        // A discount on an invoice.
        if ($amount < 0) {
            return '-'.self::decimal(-$amount);
        }

        $fraction = rtrim(sprintf('%04d', $amount % self::UNIT), '0');

        return intdiv($amount, self::UNIT).($fraction === '' ? '' : ".{$fraction}");
    }

    /** What the customer pays, rounded to what the currency has. */
    public static function gross(int $net, int $rate, string $currency): int
    {
        $step = 10 ** (4 - self::CURRENCIES[$currency]);

        return self::divide($net * (self::UNIT + $rate), self::UNIT * $step) * $step;
    }

    /** The net price behind a typed gross one. */
    public static function net(int $gross, int $rate): int
    {
        return self::divide($gross * self::UNIT, self::UNIT + $rate);
    }

    /** "9 990 Ft", "12,50 €"; on an English page "9,990 Ft", "€12.50". Without a language that of the reader. */
    public static function format(int $amount, string $currency, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $digits = self::CURRENCIES[$currency];
        $rounded = self::divide($amount, 10 ** (4 - $digits));
        [$thousands, $point] = self::separators($locale);
        $text = number_format(intdiv($rounded, 10 ** $digits), 0, '', $thousands);

        if ($digits > 0) {
            $text .= $point.sprintf("%0{$digits}d", $rounded % 10 ** $digits);
        }

        $sign = self::SIGNS[$currency];

        // "€12.50", but "12.50 zł": only the signs, not the letters.
        return $locale === 'en' && preg_match('/^\p{Sc}$/u', $sign) === 1 ? $sign.$text : "{$text}\u{a0}{$sign}";
    }

    /** Half goes up. */
    private static function divide(int $amount, int $by): int
    {
        return intdiv(2 * $amount + $by, 2 * $by);
    }
}
