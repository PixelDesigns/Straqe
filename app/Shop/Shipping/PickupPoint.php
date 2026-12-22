<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

/** A pickup point or parcel locker, as the order keeps it. */
final readonly class PickupPoint
{
    public function __construct(
        public string $carrier,
        public string $id,
        public string $name,
        public string $zip,
        public string $city,
        public string $address,
        public string $country,
    ) {}

    /** @return array{carrier: string, id: string, name: string, zip: string, city: string, address: string, country: string} */
    public function toArray(): array
    {
        return ['carrier' => $this->carrier, 'id' => $this->id, 'name' => $this->name, 'zip' => $this->zip, 'city' => $this->city, 'address' => $this->address, 'country' => $this->country];
    }

    /** @param array<string, mixed> $point */
    public static function from(array $point): ?self
    {
        $text = fn (string $key): string => is_string($point[$key] ?? null) ? $point[$key] : '';

        return $text('carrier') === '' || $text('id') === '' ? null
            : new self($text('carrier'), $text('id'), $text('name'), $text('zip'), $text('city'), $text('address'), $text('country'));
    }
}
