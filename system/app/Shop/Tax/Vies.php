<?php

declare(strict_types=1);

namespace App\Shop\Tax;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The EU's register of VAT numbers. The registers of the countries behind it
 * are often down: that is not the same as a number that is not valid.
 */
final class Vies
{
    public const string VALID = 'valid';

    public const string INVALID = 'invalid';

    public const string UNAVAILABLE = 'unavailable';

    private const string URL = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

    /**
     * @param  string  $number  with the country's letters: "DE123456789"
     * @return array{status: string, name: string}
     */
    public function check(string $number): array
    {
        if (preg_match('/^([A-Z]{2})([0-9A-Z+*]{2,12})$/', $number, $match) !== 1) {
            return ['status' => self::INVALID, 'name' => ''];
        }

        try {
            $answer = Http::acceptJson()->connectTimeout(3)->timeout(6)->post(self::URL, ['countryCode' => $match[1], 'vatNumber' => $match[2]]);
            $valid = $answer->successful() ? $answer->json('valid') : null;
            $name = $answer->json('name');
        } catch (Throwable) {
            return ['status' => self::UNAVAILABLE, 'name' => ''];
        }

        return [
            'status' => match ($valid) {
                true => self::VALID,
                false => self::INVALID,
                default => self::UNAVAILABLE,
            },
            // "---" when the country does not tell it.
            'name' => is_string($name) && trim($name, '- ') !== '' ? mb_substr($name, 0, 200) : '',
        ];
    }
}
