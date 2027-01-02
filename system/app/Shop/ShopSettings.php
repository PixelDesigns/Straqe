<?php

declare(strict_types=1);

namespace App\Shop;

use App\Core\Money\Price;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Shop\Checkout\Methods;
use App\Shop\Reviews\ReviewSettings;
use App\Shop\Tax\Countries;

/** The currency and the VAT rates of the shop (D-109). */
final readonly class ShopSettings
{
    /** The Hungarian rates; the key stays when the name or the rate changes. */
    public const array DEFAULT_RATES = [
        ['key' => 'normal', 'name' => '27%', 'rate' => 2700],
        ['key' => 'reduced', 'name' => '18%', 'rate' => 1800],
        ['key' => 'low', 'name' => '5%', 'rate' => 500],
        ['key' => 'zero', 'name' => '0%', 'rate' => 0],
    ];

    public function __construct(private Settings $settings) {}

    public static function define(Settings $settings): void
    {
        $settings->define('shop.currency', 'HUF');
        $settings->define('shop.vat_exempt', false);
        $settings->define('shop.vat_rates', self::DEFAULT_RATES);
        $settings->define('shop.low_stock', 3);
        $settings->define('shop.show_net', false);
        $settings->define('shop.shipping', []);
        $settings->define('shop.payments', []);
        // Where the new orders are told; the terms the customer accepts; the privacy notice.
        $settings->define('shop.notify', '');
        $settings->define('shop.terms_page', '');
        $settings->define('shop.privacy_page', '');
        // Where the seller is, and where the goods may go (M15.4, D-112).
        $settings->define('shop.country', 'HU');
        $settings->define('shop.countries', []);
        $settings->define('shop.vat_destination', false);
        $settings->define('shop.vat_companies', false);
        $settings->define('shop.vat_abroad', []);
        // How long and how many times a bought file can be downloaded (M15.9).
        $settings->define('shop.downloads', ['days' => 30, 'count' => 5]);
        // A letter about a cart left at the checkout, to who asked for it (M15.10).
        $settings->define('shop.reminders', false);
        ReviewSettings::define($settings);
    }

    public function currency(): string
    {
        $currency = $this->settings->string('shop.currency');

        return isset(Price::CURRENCIES[$currency]) ? $currency : 'HUF';
    }

    /** The seller is exempt ("alanyi adómentes"): no VAT on anything. */
    public function isExempt(): bool
    {
        return $this->settings->get('shop.vat_exempt') === true;
    }

    /** The net price beside the gross one, for customers who are companies. */
    public function showsNet(): bool
    {
        return $this->settings->get('shop.show_net') === true && ! $this->isExempt();
    }

    public function lowStock(): int
    {
        return $this->settings->integer('shop.low_stock');
    }

    /** @return non-empty-list<array{key: string, name: string, rate: int}> the first one is for new products */
    public function rates(): array
    {
        $rates = [];

        foreach ((array) $this->settings->get('shop.vat_rates') as $rate) {
            if (is_array($rate) && is_string($rate['key'] ?? null) && is_string($rate['name'] ?? null) && is_int($rate['rate'] ?? null)) {
                $rates[] = ['key' => $rate['key'], 'name' => $rate['name'], 'rate' => $rate['rate']];
            }
        }

        return $rates === [] ? self::DEFAULT_RATES : $rates;
    }

    /** Of the seller; its VAT rates are rates(). */
    public function country(): string
    {
        return $this->settings->string('shop.country') ?: 'HU';
    }

    /** @return non-empty-list<string> the seller's own first */
    public function countries(): array
    {
        $saved = array_filter((array) $this->settings->get('shop.countries'), is_string(...));

        return array_values(array_unique([$this->country(), ...$saved]));
    }

    /** A private person in another EU country pays the VAT of that country (over the limit of 10 000 euros a year). */
    public function chargesDestinationVat(): bool
    {
        return $this->settings->get('shop.vat_destination') === true;
    }

    /** A company of another EU country with a valid VAT number pays none. */
    public function sellsWithoutVat(): bool
    {
        return $this->settings->get('shop.vat_companies') === true;
    }

    /** What stands for one of the shop's own rates in another EU country; the standard one until it is set: never too little. */
    public function rateIn(string $country, ?string $key): int
    {
        $rates = (array) ($this->vatAbroad()[$country] ?? []);
        $known = array_column($this->rates(), 'key');

        return $rates[in_array($key, $known, true) ? $key : $known[0]] ?? Countries::EU[$country] ?? 0;
    }

    /** @return array<string, array<string, int>> by country, then by the key of the shop's own rate */
    public function vatAbroad(): array
    {
        /** @var array<string, array<string, int>> written by ShopSettingsController only */
        return (array) $this->settings->get('shop.vat_abroad');
    }

    /** @return array{days: int, count: int} */
    public function downloads(): array
    {
        $saved = (array) $this->settings->get('shop.downloads');

        return ['days' => max(1, Value::int($saved['days'] ?? 30)), 'count' => max(1, Value::int($saved['count'] ?? 5))];
    }

    public function notify(): string
    {
        return $this->settings->string('shop.notify');
    }

    /** @return list<array{key: string, enabled: bool, kind: string, names: array<string, string>, notes: array<string, string>, price: int, vat: string|null, free_from: int|null, countries?: list<string>, min_weight?: int|null, max_weight?: int|null, carrier?: string, tracking_url?: string}> prices are net; without countries it goes to all, "free_from" is what the items cost gross, the weights are in grams, "carrier" is for the tracking link */
    public function shipping(): array
    {
        /** @var list<array{key: string, enabled: bool, kind: string, names: array<string, string>, notes: array<string, string>, price: int, vat: string|null, free_from: int|null, countries?: list<string>, min_weight?: int|null, max_weight?: int|null, carrier?: string, tracking_url?: string}> written by CheckoutSettingsController only */
        return (array) $this->settings->get('shop.shipping');
    }

    /** @return array<string, array{enabled: bool, notes: array<string, string>, fee: int, vat: string|null}> */
    public function payments(): array
    {
        $saved = (array) $this->settings->get('shop.payments');
        $payments = [];

        foreach (Methods::PAYMENTS as $key) {
            /** @var array{enabled: bool, notes: array<string, string>, fee: int, vat: string|null} $payment written by CheckoutSettingsController only */
            $payment = $saved[$key] ?? ['enabled' => false, 'notes' => [], 'fee' => 0, 'vat' => null];
            $payments[$key] = $payment;
        }

        return $payments;
    }

    /** For the order: "27%", or that the seller is exempt. */
    public function rateName(?string $key): string
    {
        if ($this->isExempt()) {
            return 'AAM';
        }

        return array_column($this->rates(), 'name', 'key')[$key ?? ''] ?? $this->rates()[0]['name'];
    }

    /** In hundredths of a percent. An unknown key counts as the first rate: never too little. */
    public function rate(?string $key): int
    {
        if ($this->isExempt()) {
            return 0;
        }

        $rates = array_column($this->rates(), 'rate', 'key');

        return $rates[$key ?? ''] ?? $this->rates()[0]['rate'];
    }

    /** The checkout offers a reminder of a cart left there. */
    public function reminds(): bool
    {
        return (bool) $this->settings->get('shop.reminders');
    }
}
