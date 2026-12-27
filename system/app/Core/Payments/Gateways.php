<?php

declare(strict_types=1);

namespace App\Core\Payments;

use App\Core\Settings\Settings;
use Illuminate\Contracts\Container\Container;

/** The providers of online payment, by the key of the payment method. */
final readonly class Gateways
{
    /** @var array<string, class-string<Gateway>> */
    public const array ALL = ['barion' => Barion::class, 'simplepay' => SimplePay::class, 'stripe' => Stripe::class, 'revolut' => Revolut::class, 'paypal' => PayPal::class, 'mollie' => Mollie::class];

    /** The secrets in the settings: "payments.barion_key". */
    public const array SECRETS = ['barion_key', 'simplepay_key', 'stripe_key', 'stripe_webhook', 'revolut_key', 'paypal_key', 'mollie_key'];

    public function __construct(private Container $container) {}

    public static function define(Settings $settings): void
    {
        // What is not a secret: test mode, the account's name, the company for SimplePay's statement.
        $settings->define('payments.gateways', []);

        foreach (self::SECRETS as $key) {
            $settings->define("payments.{$key}", '', encrypted: true, autoload: false);
        }
    }

    public function get(string $key): ?Gateway
    {
        return isset(self::ALL[$key]) ? $this->container->make(self::ALL[$key]) : null;
    }

    /** Can somebody pay with it in this currency? */
    public function takes(string $key, string $currency): bool
    {
        $gateway = $this->get($key);

        return $gateway !== null && in_array($currency, $gateway->currencies(), true) && $gateway->isReady();
    }

    /** @return list<string> the ones that can be used in this currency */
    public function ready(string $currency): array
    {
        return array_values(array_filter(array_keys(self::ALL), fn (string $key): bool => $this->takes($key, $currency)));
    }

    /** What has to be told about a provider before paying, in the words it asks for. */
    public function statement(string $key, string $data): string
    {
        $settings = $this->container->make(GatewaySettings::class);

        return isset(self::ALL[$key]) ? (string) __("payments_public.statements.{$key}", [
            'data' => $data,
            'company' => $settings->text('simplepay', 'company'),
            'seat' => $settings->text('simplepay', 'seat'),
            'site' => (string) parse_url(config()->string('app.url'), PHP_URL_HOST),
        ]) : '';
    }

    /** Asked for by SimplePay's rules: where the payment is chosen, linked to its own information. */
    public static function simplePayLogo(string $locale): string
    {
        $info = $locale === 'hu' ? 'Fizetesi_tajekoztato' : 'Payment_information';

        return '<a class="shop-logo" href="https://simplepartner.hu/PaymentService/'.$info.'.pdf" target="_blank" rel="noopener"><img width="200" height="50" alt="'.e(__('payments_public.simplepay_logo')).'" src="data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('payments/simplepay.png'))).'"></a>';
    }
}
