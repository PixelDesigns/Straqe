<?php

declare(strict_types=1);

namespace App\Shop\Checkout;

use App\Content\Locales;
use App\Core\Money\Price;
use App\Core\Payments\Gateways;
use App\Shop\Cart\Basket;
use App\Shop\Cart\Line;
use App\Shop\Coupons\Discount;
use App\Shop\Models\Product;
use App\Shop\Shipping\PickupPoints;
use App\Shop\ShopSettings;
use App\Shop\Tax\Taxation;

/** The shipping and payment methods of Webshop → Szállítás és fizetés. */
final readonly class Methods
{
    /** To an address, or fetched by the customer. */
    public const array SHIPPING = ['delivery', 'pickup', ...PickupPoints::CARRIERS];

    public const array PAYMENTS = ['cod', 'transfer', ...self::ONLINE];

    /** On the page of a provider (Payments\Gateways). */
    public const array ONLINE = ['barion', 'simplepay', 'stripe', 'revolut', 'paypal', 'mollie'];

    public function __construct(private ShopSettings $shop, private Locales $locales, private Gateways $gateways, private PickupPoints $points) {}

    public static function isOnline(string $payment): bool
    {
        return in_array($payment, self::ONLINE, true);
    }

    /**
     * @param  string|null  $country  where it has to go; null for all, whatever the country
     * @param  Discount|null  $discount  of a coupon: free shipping, or less to reach the free limit
     * @return array<string, Method> by key
     */
    public function shipping(Basket $basket, Taxation $tax, ?string $country, ?Discount $discount = null): array
    {
        $methods = [];

        foreach ($basket->needsShipping ? $this->shop->shipping() : [] as $method) {
            $countries = $method['kind'] === 'pickup' ? [] : $method['countries'] ?? [];

            // To a pickup point: only where the carrier has points, and with its key.
            if (in_array($method['kind'], PickupPoints::CARRIERS, true)) {
                $countries = array_values(array_intersect($countries ?: $this->shop->countries(), $this->points->countries($method['kind'])));

                if ($countries === [] || ! $this->points->isReady($method['kind'])) {
                    continue;
                }
            }

            if ($method['enabled'] && self::carries($method, $basket) && ($country === null || $countries === [] || in_array($country, $countries, true))) {
                $free = $discount?->freeShipping === true || ($method['free_from'] !== null && $basket->gross() - ($discount?->gross() ?? 0) >= $method['free_from']);
                $name = $this->text($method['names']);
                $methods[$method['key']] = new Method($method['key'], $method['kind'], $name, $this->text($method['notes']), $this->line('shipping', $name, $free ? 0 : $method['price'], $method['vat'], $tax, 'physical'), $countries);
            }
        }

        return $methods;
    }

    /**
     * Whether the parcel is within the weights of the method.
     *
     * @param  array{min_weight?: int|null, max_weight?: int|null}  $method
     */
    private static function carries(array $method, Basket $basket): bool
    {
        $weight = $basket->weight();

        return $weight >= ($method['min_weight'] ?? 0) && $weight <= ($method['max_weight'] ?? PHP_INT_MAX);
    }

    /** @return array<string, Method> by key */
    public function payments(Basket $basket, Taxation $tax): array
    {
        $methods = [];

        foreach ($this->shop->payments() as $key => $method) {
            if ($method['enabled'] && (! self::isOnline($key) || $this->gateways->takes($key, $this->shop->currency()))) {
                $name = (string) __("shop_public.payments.{$key}");
                $methods[$key] = new Method($key, $key, $name, $this->gateways->get($key)?->isTest() === true ? (string) __('shop_public.pay.test') : $this->text($method['notes']), $this->line('payment', $name, self::isOnline($key) ? 0 : $method['fee'], $method['vat'], $tax, $basket->kind()));
            }
        }

        return $methods;
    }

    /** What comes with the goods is taxed like the goods. */
    private function line(string $kind, string $name, int $net, ?string $vat, Taxation $tax, string $with): Line
    {
        $rate = $tax->rate($vat, $with);

        return new Line($kind, $name, 1, $net, Price::gross($net, $rate, $this->shop->currency()), $rate, $tax->name($vat, $with));
    }

    /** @param array<string, string> $texts */
    private function text(array $texts): string
    {
        $texts = array_filter($texts, fn (string $text): bool => $text !== '');

        return Product::nameIn($texts, $this->locales->current(), $this->locales->default());
    }
}
