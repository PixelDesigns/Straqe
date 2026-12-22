<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Core\Activity\ActivityLogger;
use App\Core\Settings\Settings;
use App\Shop\Checkout\Methods;
use App\Shop\Payments\Gateways;
use App\Shop\Payments\GatewaySettings;
use App\Shop\Payments\Payments;
use App\Shop\Pricing\Price;
use App\Shop\Shipping\PickupPoints;
use App\Shop\ShopSettings;
use App\Shop\Storefront\WithdrawalPage;
use App\Shop\Tax\Countries;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Webshop → Szállítás és fizetés. Access is checked by the "can" middleware of the routes. */
final readonly class CheckoutSettingsController
{
    public function show(ShopSettings $shop, Settings $settings, Locales $locales, Gateways $gateways, GatewaySettings $online, PickupPoints $points): Response
    {
        $page = fn (string $key): ?array => ($entry = Entry::query()->find($settings->string($key), ['id', 'title', 'type'])) === null ? null : ['id' => $entry->id, 'title' => $entry->title, 'type' => $entry->type];
        $rates = $shop->rates();
        $vat = fn (?string $key): string => in_array($key, array_column($rates, 'key'), true) ? (string) $key : $rates[0]['key'];

        return Inertia::render('shop/Checkout', [
            'values' => [
                'notify' => $shop->notify(),
                'terms_page' => $settings->string('shop.terms_page') ?: null,
                'privacy_page' => $settings->string('shop.privacy_page') ?: null,
                'shipping' => array_map(fn (array $method): array => [
                    ...$method,
                    'countries' => $method['countries'] ?? [],
                    'names' => (object) $method['names'],
                    'notes' => (object) $method['notes'],
                    'price' => Price::decimal($method['price']),
                    'vat' => $vat($method['vat']),
                    'free_from' => $method['free_from'] === null ? null : Price::decimal($method['free_from']),
                ], $shop->shipping()),
                'gateways' => array_map(fn (string $key): array => ['test' => $online->isTest($key), ...array_map(fn (string $field): string => $online->text($key, $field), array_combine(GatewaySettings::FIELDS[$key], GatewaySettings::FIELDS[$key]))], array_combine(array_keys(Gateways::ALL), array_keys(Gateways::ALL))),
                'secrets' => array_fill_keys(Gateways::SECRETS, ''),
                'packeta' => $points->packeta(),
                'payments' => array_map(fn (array $method): array => [
                    ...$method, 'notes' => (object) $method['notes'], 'fee' => Price::decimal($method['fee']), 'vat' => $vat($method['vat']),
                ], $shop->payments()),
            ],
            'gateways' => array_map(fn (string $key): array => [
                'takes' => in_array($shop->currency(), $gateways->get($key)?->currencies() ?? [], true),
                // For the provider's own settings.
                'notify_url' => route(Payments::NOTIFY_ROUTE, $key),
            ], array_combine(array_keys(Gateways::ALL), array_keys(Gateways::ALL))),
            // Only whether it is there: a key never goes back to the browser.
            'hasSecret' => array_map(fn (string $key): bool => $online->secret($key) !== '', array_combine(Gateways::SECRETS, Gateways::SECRETS)),
            'pages' => ['terms_page' => $page('shop.terms_page'), 'privacy_page' => $page('shop.privacy_page')],
            // For the methods that do not go everywhere.
            'countries' => array_map(fn (string $code): array => ['code' => $code, 'name' => Countries::name($code, app()->getLocale())], $shop->countries()),
            'withdrawalUrl' => rtrim(config()->string('app.url'), '/').'/'.WithdrawalPage::PATH,
            'languages' => $locales->options(),
            'rates' => $rates,
            'currency' => $shop->currency(),
            'exempt' => $shop->isExempt(),
        ]);
    }

    public function update(Request $request, Settings $settings, ShopSettings $shop, Locales $locales, ActivityLogger $log, Gateways $gateways, GatewaySettings $online): RedirectResponse
    {
        $price = ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/'];
        $vat = ['required', 'string', Rule::in(array_column($shop->rates(), 'key'))];
        $default = $locales->default();
        $input = $request->validate([
            'notify' => ['nullable', 'email', 'max:254'],
            'terms_page' => ['nullable', 'string', Rule::exists('entries', 'id')->where('type', 'page')],
            'privacy_page' => ['nullable', 'string', Rule::exists('entries', 'id')->where('type', 'page')],
            'shipping' => ['present', 'list', 'max:20'],
            'shipping.*.key' => ['present', 'nullable', 'string', 'distinct'],
            'shipping.*.enabled' => ['required', 'boolean'],
            'shipping.*.kind' => ['required', Rule::in(Methods::SHIPPING)],
            "shipping.*.names.{$default}" => ['required', 'string', 'max:100'],
            'shipping.*.names.*' => ['nullable', 'string', 'max:100'],
            'shipping.*.notes.*' => ['nullable', 'string', 'max:500'],
            'shipping.*.countries' => ['array'],
            'shipping.*.countries.*' => ['string', Rule::in($shop->countries())],
            'shipping.*.price' => $price,
            'shipping.*.vat' => $vat,
            'shipping.*.free_from' => ['present', 'nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/'],
            'payments' => ['required', 'array:'.implode(',', Methods::PAYMENTS)],
            'payments.*.enabled' => ['required', 'boolean'],
            'payments.*.notes.*' => ['nullable', 'string', 'max:2000'],
            'payments.*.fee' => $price,
            'payments.*.vat' => $vat,
            'gateways' => ['required', 'array:'.implode(',', array_keys(Gateways::ALL))],
            'gateways.*.test' => ['required', 'boolean'],
            ...$this->onlineRules($request, $shop, $gateways, $online),
            'secrets' => ['array:'.implode(',', Gateways::SECRETS)],
            'packeta.key' => [in_array('packeta', array_column(array_filter((array) $request->input('shipping'), fn (mixed $method): bool => is_array($method) && ($method['enabled'] ?? false)), 'kind'), true) ? 'required' : 'nullable', 'string', 'regex:/^[A-Za-z0-9]{16}$/'],
            'packeta.sender' => ['nullable', 'string', 'max:64'],
        ], ['regex' => __('shop.errors.price')], [
            "shipping.*.names.{$default}" => __('shop.fields.method_name'),
            'shipping.*.price' => __('shop.fields.price'),
            'shipping.*.free_from' => __('shop.fields.free_from'),
            'payments.*.fee' => __('shop.fields.fee'),
            'packeta.key' => __('shop.fields.packeta_key'),
            ...array_map(fn (string $field): string => (string) __("shop.fields.{$field}"), ['gateways.barion.payee' => 'payee', 'gateways.simplepay.merchant' => 'merchant', 'gateways.simplepay.company' => 'company', 'gateways.simplepay.seat' => 'seat', ...array_fill_keys(array_map(fn (string $key): string => "secrets.{$key}", Gateways::SECRETS), 'secret')]),
        ]);
        $known = array_column($shop->shipping(), 'key');
        $texts = fn (mixed $texts): array => array_filter(array_intersect_key((array) $texts, array_flip($locales->all())), fn (mixed $text): bool => is_string($text) && $text !== '');

        $settings->set([
            'shop.notify' => (string) ($input['notify'] ?? ''),
            'shop.terms_page' => (string) ($input['terms_page'] ?? ''),
            'shop.privacy_page' => (string) ($input['privacy_page'] ?? ''),
            'shop.shipping' => array_map(fn (array $method): array => [
                // A cart remembers the chosen one by its key.
                'key' => in_array($method['key'], $known, true) ? $method['key'] : strtolower(Str::random(8)),
                'enabled' => (bool) $method['enabled'],
                'kind' => $method['kind'],
                'names' => $texts($method['names']),
                'notes' => $texts($method['notes'] ?? []),
                'price' => Price::parse($method['price']) ?? 0,
                'vat' => $method['vat'],
                'countries' => array_values(array_unique($method['countries'] ?? [])),
                'free_from' => $method['free_from'] === null ? null : Price::parse($method['free_from']),
            ], $input['shipping']),
            'shop.payments' => array_map(fn (array $method): array => [
                'enabled' => (bool) $method['enabled'],
                'notes' => $texts($method['notes'] ?? []),
                'fee' => Price::parse($method['fee']) ?? 0,
                'vat' => $method['vat'],
            ], $input['payments']),
            'shop.packeta' => ['key' => (string) ($input['packeta']['key'] ?? ''), 'sender' => trim((string) ($input['packeta']['sender'] ?? ''))],
            'shop.gateways' => array_map(fn (array $gateway): array => array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, [...$gateway, 'test' => (bool) $gateway['test']]), array_filter($input['gateways'], is_array(...))),
            // An empty one keeps what is there.
            ...collect((array) ($input['secrets'] ?? []))->filter(fn (mixed $secret): bool => is_string($secret) && trim($secret) !== '')->mapWithKeys(fn (string $secret, string $key): array => ["shop.{$key}" => trim($secret)])->all(),
        ]);
        $log->log('settings.updated', meta: ['section' => 'shop']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    /**
     * A provider that is switched on needs everything filled in, and the currency of the shop.
     *
     * @return array<string, list<mixed>>
     */
    private function onlineRules(Request $request, ShopSettings $shop, Gateways $gateways, GatewaySettings $online): array
    {
        $rules = [];
        $secrets = ['barion' => ['barion_key'], 'simplepay' => ['simplepay_key'], 'stripe' => ['stripe_key', 'stripe_webhook']];

        foreach (array_keys(Gateways::ALL) as $key) {
            $isOn = $request->boolean("payments.{$key}.enabled");

            if ($isOn && ! in_array($shop->currency(), $gateways->get($key)?->currencies() ?? [], true)) {
                $rules["payments.{$key}.enabled"] = ['required', fn (string $attribute, mixed $value, Closure $fail) => $fail(__('shop.errors.gateway_currency', ['currency' => $shop->currency()]))];
            }

            foreach (GatewaySettings::FIELDS[$key] as $field) {
                $rules["gateways.{$key}.{$field}"] = [$isOn ? 'required' : 'nullable', 'string', $field === 'payee' ? 'email' : 'min:1', 'max:200'];
            }

            foreach ($secrets[$key] as $secret) {
                $rules["secrets.{$secret}"] = [$isOn && $online->secret($secret) === '' ? 'required' : 'nullable', 'string', 'max:500', ...($secret === 'stripe_key' ? ['regex:/^\s*[sr]k_(test|live)_\w+\s*$/'] : []), ...($secret === 'stripe_webhook' ? ['starts_with:whsec_'] : [])];
            }
        }

        return $rules;
    }
}
