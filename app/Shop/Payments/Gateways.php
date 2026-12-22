<?php

declare(strict_types=1);

namespace App\Shop\Payments;

use App\Core\Settings\Settings;
use Illuminate\Contracts\Container\Container;

/** The providers of online payment, by the key of the payment method. */
final readonly class Gateways
{
    /** @var array<string, class-string<Gateway>> */
    public const array ALL = ['barion' => Barion::class, 'simplepay' => SimplePay::class, 'stripe' => Stripe::class];

    /** The secrets in the settings: "shop.barion_key". */
    public const array SECRETS = ['barion_key', 'simplepay_key', 'stripe_key', 'stripe_webhook'];

    public function __construct(private Container $container) {}

    public static function define(Settings $settings): void
    {
        // What is not a secret: test mode, the account's name, the company for SimplePay's statement.
        $settings->define('shop.gateways', []);

        foreach (self::SECRETS as $key) {
            $settings->define("shop.{$key}", '', encrypted: true, autoload: false);
        }
    }

    public function get(string $key): ?Gateway
    {
        return isset(self::ALL[$key]) ? $this->container->make(self::ALL[$key]) : null;
    }

    /** Can the customers pay with it in this currency? */
    public function takes(string $key, string $currency): bool
    {
        $gateway = $this->get($key);

        return $gateway !== null && in_array($currency, $gateway->currencies(), true) && $gateway->isReady();
    }
}
