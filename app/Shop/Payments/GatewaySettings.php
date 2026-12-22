<?php

declare(strict_types=1);

namespace App\Shop\Payments;

use App\Core\Settings\Settings;

/** What the shop typed about a provider on Webshop → Szállítás és fizetés. */
final readonly class GatewaySettings
{
    public const array FIELDS = ['barion' => ['payee'], 'simplepay' => ['merchant', 'company', 'seat'], 'stripe' => []];

    public function __construct(private Settings $settings) {}

    public function text(string $gateway, string $field): string
    {
        $value = ((array) $this->settings->get('shop.gateways'))[$gateway][$field] ?? '';

        return is_string($value) ? $value : '';
    }

    /** In doubt it is a test: the customer is told so. */
    public function isTest(string $gateway): bool
    {
        return (((array) $this->settings->get('shop.gateways'))[$gateway]['test'] ?? true) !== false;
    }

    public function secret(string $key): string
    {
        return $this->settings->string("shop.{$key}");
    }
}
