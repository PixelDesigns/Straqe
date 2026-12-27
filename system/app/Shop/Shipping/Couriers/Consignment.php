<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Core\Money\Price;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderLine;
use App\Shop\Shipping\PickupPoint;

/** One parcel of an order, as every carrier needs it. */
final readonly class Consignment
{
    /**
     * @param  int  $cod  what the courier collects, as Price has it; 0 is nothing
     * @param  array{name: string, contact: string, phone: string, email: string, zip: string, city: string, address: string, country: string}  $sender
     * @param  array{length: int, width: int, height: int}  $box  in centimetres
     */
    public function __construct(
        public string $number,
        public string $name,
        public string $company,
        public string $phone,
        public string $email,
        public string $country,
        public string $zip,
        public string $city,
        public string $address,
        public ?PickupPoint $point,
        public int $cod,
        public int $value,
        public string $currency,
        public int $grams,
        public array $sender,
        public array $box,
    ) {}

    /** "+36301234567": without spaces, as the carriers check it. */
    public static function phone(Order $order): string
    {
        $phone = (string) preg_replace('/[^\d+]/', '', (string) $order->phone);

        return str_starts_with($phone, '06') ? '+36'.substr($phone, 2) : $phone;
    }

    /** What is to be paid when it arrives; nothing when it is paid already. */
    public static function due(Order $order): int
    {
        return $order->payment_key === 'cod' && $order->payment_status === 'pending' ? $order->total_gross : 0;
    }

    /** To so many whole units of the currency, as some carriers ask. */
    public static function rounded(int $amount, int $step): int
    {
        $unit = $step * Price::UNIT;

        return $step < 1 ? $amount : intdiv($amount + intdiv($unit, 2), $unit) * $unit;
    }

    /** What its items weigh; 0 when nobody gave it. */
    public static function weight(Order $order): int
    {
        return (int) $order->lines->sum(fn (OrderLine $line): int => ($line->variantModel->weight ?? 0) * $line->quantity);
    }

    /** @return array{string, string} first name, family name: "Kiss Anna" is Anna Kiss in Hungary */
    public static function names(string $name, string $country): array
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        if (count($parts) < 2) {
            return [$name, $name];
        }

        $family = $country === 'HU' ? array_shift($parts) : array_pop($parts);

        return [mb_substr(implode(' ', $parts), 0, 32), mb_substr((string) $family, 0, 32)];
    }

    /**
     * "Október 23. utca 5/b 2. em": the number of the house is not the one in the street's name.
     *
     * @return array{string, string, string} street, number (digits only), the rest
     */
    public static function split(string $address): array
    {
        return preg_match('/^(.+?)[\s,]+(\d++)(?!\.?\s*(?:utca|u\.|út|útja|tér|tere|téri|köz|körút|krt|sétány|sor|park|rakpart|lakótelep|ltp)(?!\p{L}))(.*)$/iu', trim($address), $match) === 1
            ? [trim($match[1], ' ,'), $match[2], trim($match[3], ' .,')]
            : [trim($address), '', ''];
    }

    /** For the carriers' JSON: 12700, 49.9 */
    public static function number(int $amount): int|float
    {
        return $amount % Price::UNIT === 0 ? intdiv($amount, Price::UNIT) : round($amount / Price::UNIT, 2);
    }

    public function kilograms(): float
    {
        return max(0.01, round($this->grams / 1000, 2));
    }

    /** @return array{country: string, zip: string, city: string, address: string} the point, or the customer's door */
    public function goal(): array
    {
        $to = $this->point ?? $this;

        return ['country' => $to->country, 'zip' => $to->zip, 'city' => $to->city, 'address' => $to->address];
    }
}
