<?php

declare(strict_types=1);

namespace App\Core\Payments;

/** What somebody pays online, as the provider has to know it. */
final readonly class Bill
{
    /**
     * @param  string  $number  the shop's or the site's own number of it, in the reference too
     * @param  string  $title  what the customer reads at the provider
     * @param  array{name: string, company?: string, country?: string, city: string, zip: string, address: string}|null  $address  for the bank's checks, when it is known
     * @param  list<array{name: string, description: string, quantity: int, unit: int, total: int}>  $items  empty: one line with the title
     */
    public function __construct(
        public string $number,
        public string $gateway,
        public int $amount,
        public string $currency,
        public string $title,
        public string $email,
        public string $name,
        public string $locale,
        public ?array $address = null,
        public array $items = [],
    ) {}
}
