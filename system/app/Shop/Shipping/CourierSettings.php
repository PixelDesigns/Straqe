<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use App\Core\Settings\Settings;

/** Webshop → Futárszolgálatok (D-155): the contracts of the shop with its carriers, and who sends the parcels. */
final readonly class CourierSettings
{
    /** What a carrier gives with the contract, besides the secrets. */
    public const array FIELDS = [
        'foxpost' => ['username'],
        'gls' => ['username', 'client'],
        'packeta' => [],
        'mpl' => ['key', 'account', 'agreement'],
        'dpd' => ['customer', 'address_id', 'unit', 'service_home', 'service_point'],
        'dhl' => ['username', 'account'],
        'ups' => ['client', 'account'],
        'expressone' => ['company', 'username'],
    ];

    /** Kept encrypted; they never go back to the browser. */
    public const array SECRETS = [
        'foxpost' => ['foxpost_password', 'foxpost_key'],
        'gls' => ['gls_password'],
        'packeta' => ['packeta_password'],
        'mpl' => ['mpl_secret'],
        'dpd' => ['dpd_token'],
        // The first is for the pickup points, the second for the parcels.
        'dhl' => ['dhl_key', 'dhl_password'],
        'ups' => ['ups_secret'],
        'expressone' => ['expressone_password'],
    ];

    /** Those with a test system of their own. */
    public const array TESTABLE = ['gls', 'mpl', 'dpd', 'dhl', 'ups'];

    public const array SENDER = ['name', 'contact', 'phone', 'email', 'zip', 'city', 'address'];

    /** In centimetres and grams: of a parcel nobody measured. */
    public const array BOX = ['length' => 30, 'width' => 20, 'height' => 10, 'weight' => 1000];

    public function __construct(private Settings $settings) {}

    public static function define(Settings $settings): void
    {
        $settings->define('shop.couriers', []);
        $settings->define('shop.sender', []);

        foreach (array_merge(...array_values(self::SECRETS)) as $key) {
            $settings->define("shop.{$key}", '', encrypted: true, autoload: false);
        }
    }

    public function text(string $carrier, string $field): string
    {
        $value = ((array) $this->settings->get('shop.couriers'))[$carrier][$field] ?? null;

        return is_scalar($value) ? trim((string) $value) : '';
    }

    public function isTest(string $carrier): bool
    {
        return in_array($carrier, self::TESTABLE, true) && $this->text($carrier, 'test') === '1';
    }

    public function secret(string $key): string
    {
        return trim($this->settings->string("shop.{$key}"));
    }

    /** @return array{name: string, contact: string, phone: string, email: string, zip: string, city: string, address: string} */
    public function sender(): array
    {
        $saved = (array) $this->settings->get('shop.sender');
        $text = fn (string $key): string => is_string($saved[$key] ?? null) ? trim($saved[$key]) : '';

        return ['name' => $text('name'), 'contact' => $text('contact'), 'phone' => $text('phone'), 'email' => $text('email'), 'zip' => $text('zip'), 'city' => $text('city'), 'address' => $text('address')];
    }

    /** @return array{length: int, width: int, height: int, weight: int} */
    public function box(): array
    {
        $saved = (array) $this->settings->get('shop.sender');
        $size = fn (string $key): int => is_int($saved[$key] ?? null) && $saved[$key] > 0 ? $saved[$key] : self::BOX[$key];

        return ['length' => $size('length'), 'width' => $size('width'), 'height' => $size('height'), 'weight' => $size('weight')];
    }
}
