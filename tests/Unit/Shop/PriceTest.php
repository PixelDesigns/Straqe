<?php

declare(strict_types=1);

use App\Shop\Pricing\Price;

$fixtures = json_decode((string) file_get_contents(__DIR__.'/../../fixtures/shop/prices.json'), true);

test('the gross price is what the customer pays, rounded to the currency', function (string $net, int $rate, string $currency, string $gross): void {
    expect(Price::decimal(Price::gross((int) Price::parse($net), $rate, $currency)))->toBe($gross);
})->with(array_map(array_values(...), $fixtures['gross']));

test('a typed gross price gives the net one behind it', function (string $gross, int $rate, string $net): void {
    expect(Price::decimal(Price::net((int) Price::parse($gross), $rate)))->toBe($net);
})->with(array_map(array_values(...), $fixtures['net']));

test('every whole forint price comes back from its net price', function (): void {
    foreach ([500, 1800, 2700] as $rate) {
        foreach ([...range(1, 3000), 9990, 124_999, 1_999_990, 98_765_431] as $gross) {
            if (Price::gross(Price::net($gross * Price::UNIT, $rate), $rate, 'HUF') !== $gross * Price::UNIT) {
                $this->fail("{$gross} Ft, {$rate}");
            }
        }
    }

    expect(true)->toBeTrue();
});

test('only a plain decimal number is a price', function (string $text, ?int $amount): void {
    expect(Price::parse($text))->toBe($amount);
})->with([['12', 120_000], ['12.5', 125_000], ['0.0001', 1], ['12,5', null], ['-1', null], ['1e5', null], ['', null], ['12.34567', null], ['1234567890', null]]);

test('prices are written the way the language of the page does', function (string $currency, string $locale, string $text): void {
    expect(Price::format(12_345_000, $currency, $locale))->toBe(str_replace(' ', "\u{a0}", $text));
})->with([
    ['USD', 'hu', '1 234,50 $'], ['USD', 'en', '$1,234.50'], ['EUR', 'de', '1.234,50 €'], ['CNY', 'en', '¥1,234.50'], ['RUB', 'hu', '1 234,50 ₽'],
    ['PLN', 'en', '1,234.50 zł'], ['CZK', 'cs', '1 234,50 Kč'], ['HUF', 'en', '1,235 Ft'], ['SEK', 'hu', '1 234,50 kr'], ['DKK', 'hu', '1 234,50 kr.'], ['RON', 'ro', '1.234,50 lei'],
]);

test('prices are written the Hungarian way', function (): void {
    expect(Price::format(Price::UNIT * 1_234_567, 'HUF'))->toBe("1\u{a0}234\u{a0}567\u{a0}Ft")
        ->and(Price::format(125_000, 'EUR'))->toBe("12,50\u{a0}€");
});
