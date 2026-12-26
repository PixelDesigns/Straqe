<?php

declare(strict_types=1);

namespace App\Shop\Tax;

/** "12345676-1-42": eight digits of which the last is a check digit, the kind of VAT payer, the county. */
final class HungarianTaxNumber
{
    private const array WEIGHTS = [9, 7, 3, 1, 9, 7, 3];

    public static function isValid(string $number): bool
    {
        if (preg_match('/^(\d{8})-?([1-5])-?(\d{2})$/', trim($number), $match) !== 1) {
            return false;
        }

        $sum = array_sum(array_map(fn (int $weight, string $digit): int => $weight * (int) $digit, self::WEIGHTS, str_split(substr($match[1], 0, 7))));

        return (10 - $sum % 10) % 10 === (int) $match[1][7];
    }
}
