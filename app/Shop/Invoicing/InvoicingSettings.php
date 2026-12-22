<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

use App\Core\Settings\Settings;
use Carbon\CarbonImmutable;

/** Webshop → Számlázás. */
final readonly class InvoicingSettings
{
    public const array SECRETS = ['szamlazz_key', 'billingo_key'];

    public function __construct(private Settings $settings) {}

    public static function define(Settings $settings): void
    {
        // provider, electronic, prefix (Számlázz.hu), block (Billingo)
        $settings->define('shop.invoicing', []);

        foreach (self::SECRETS as $key) {
            $settings->define("shop.{$key}", '', encrypted: true, autoload: false);
        }
    }

    /** "szamlazz", "billingo", or "" for none. */
    public function provider(): string
    {
        $provider = $this->value('provider');

        return is_string($provider) && isset(Invoicers::ALL[$provider]) ? $provider : '';
    }

    /** An e-invoice, signed by the service; a paper one otherwise. */
    public function isElectronic(): bool
    {
        return $this->value('electronic') !== false;
    }

    public function text(string $key): string
    {
        $value = $this->value($key);

        return is_scalar($value) ? (string) $value : '';
    }

    public function secret(string $key): string
    {
        return trim($this->settings->string("shop.{$key}"));
    }

    /** The day on the invoice: where the shop is. */
    public function today(): string
    {
        return CarbonImmutable::now($this->settings->string('site.timezone') ?: 'Europe/Budapest')->toDateString();
    }

    private function value(string $key): mixed
    {
        return ((array) $this->settings->get('shop.invoicing'))[$key] ?? null;
    }
}
