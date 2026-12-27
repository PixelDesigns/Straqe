<?php

declare(strict_types=1);

namespace App\Core\Payments;

use App\Core\Settings\Settings;

/** What was typed about a provider on Integrációk → Online fizetés. */
final readonly class GatewaySettings
{
    public const array FIELDS = ['barion' => ['payee'], 'simplepay' => ['merchant', 'company', 'seat'], 'stripe' => [], 'revolut' => [], 'paypal' => ['client'], 'mollie' => []];

    public function __construct(private Settings $settings) {}

    public function text(string $gateway, string $field): string
    {
        $value = ((array) $this->settings->get('payments.gateways'))[$gateway][$field] ?? '';

        return is_string($value) ? $value : '';
    }

    /** In doubt it is a test: the customer is told so. */
    public function isTest(string $gateway): bool
    {
        return (((array) $this->settings->get('payments.gateways'))[$gateway]['test'] ?? true) !== false;
    }

    public function secret(string $key): string
    {
        return $this->settings->string("payments.{$key}");
    }
}
