<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Core\Activity\ActivityLogger;
use App\Core\Money\Price;
use App\Core\Payments\Gateways;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Shop\Checkout\Methods;
use App\Shop\Shipping\PickupPoints;
use App\Shop\Shipping\Tracking;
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
    public function show(ShopSettings $shop, Settings $settings, Locales $locales, Gateways $gateways, PickupPoints $points): Response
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
                    'min_weight' => $method['min_weight'] ?? null,
                    'max_weight' => $method['max_weight'] ?? null,
                    'carrier' => $method['carrier'] ?? '',
                    'tracking_url' => $method['tracking_url'] ?? '',
                    'names' => (object) $method['names'],
                    'notes' => (object) $method['notes'],
                    'price' => Price::decimal($method['price']),
                    'vat' => $vat($method['vat']),
                    'free_from' => $method['free_from'] === null ? null : Price::decimal($method['free_from']),
                ], $shop->shipping()),
                'packeta' => $points->packeta(),
                'payments' => array_map(fn (array $method): array => [
                    ...$method, 'notes' => (object) $method['notes'], 'fee' => Price::decimal($method['fee']), 'vat' => $vat($method['vat']),
                ], $shop->payments()),
            ],
            // Their keys are on Integrációk → Online fizetés, for the whole site.
            'gateways' => array_map(fn (string $key): array => [
                'takes' => in_array($shop->currency(), $gateways->get($key)?->currencies() ?? [], true),
                'ready' => $gateways->get($key)?->isReady() === true,
                'test' => $gateways->get($key)?->isTest() === true,
            ], array_combine(array_keys(Gateways::ALL), array_keys(Gateways::ALL))),
            'pages' => ['terms_page' => $page('shop.terms_page'), 'privacy_page' => $page('shop.privacy_page')],
            // For the methods that do not go everywhere.
            'countries' => array_map(fn (string $code): array => ['code' => $code, 'name' => Countries::name($code, app()->getLocale())], $shop->countries()),
            'withdrawalUrl' => rtrim(config()->string('app.url'), '/').'/'.WithdrawalPage::PATH,
            'languages' => $locales->options(),
            'rates' => $rates,
            'carriers' => array_keys(Tracking::CARRIERS),
            // Those with pickup points, and whether they can be chosen now.
            'points' => array_map(fn (string $carrier): array => ['ready' => $carrier === 'packeta' || $points->isReady($carrier), 'searched' => in_array($carrier, PickupPoints::SEARCHED, true), 'cod' => ! in_array($carrier, PickupPoints::WITHOUT_COD, true)], array_combine(PickupPoints::CARRIERS, PickupPoints::CARRIERS)),
            'currency' => $shop->currency(),
            'exempt' => $shop->isExempt(),
        ]);
    }

    public function update(Request $request, Settings $settings, ShopSettings $shop, Locales $locales, ActivityLogger $log, Gateways $gateways): RedirectResponse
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
            'shipping.*.min_weight' => ['nullable', 'integer', 'between:0,10000000'],
            'shipping.*.max_weight' => ['nullable', 'integer', 'between:1,10000000', 'gte:shipping.*.min_weight'],
            'shipping.*.carrier' => ['nullable', 'string', Rule::in([...array_keys(Tracking::CARRIERS), Tracking::OTHER])],
            'shipping.*.tracking_url' => ['nullable', 'string', 'max:300', 'required_if:shipping.*.carrier,'.Tracking::OTHER, 'regex:#^https?://[^\s]+$#i', 'regex:/\{code\}/'],
            'shipping.*.price' => $price,
            'shipping.*.vat' => $vat,
            'shipping.*.free_from' => ['present', 'nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/'],
            'payments' => ['required', 'array:'.implode(',', Methods::PAYMENTS)],
            'payments.*.enabled' => ['required', 'boolean'],
            'payments.*.notes.*' => ['nullable', 'string', 'max:2000'],
            'payments.*.fee' => $price,
            'payments.*.vat' => $vat,
            ...$this->onlineRules($request, $shop, $gateways),
            'packeta.key' => [in_array('packeta', array_column(array_filter((array) $request->input('shipping'), fn (mixed $method): bool => is_array($method) && ($method['enabled'] ?? false)), 'kind'), true) ? 'required' : 'nullable', 'string', 'regex:/^[A-Za-z0-9]{16}$/'],
            'packeta.sender' => ['nullable', 'string', 'max:64'],
        ], ['shipping.*.tracking_url.regex' => __('shop.errors.tracking_url'), 'regex' => __('shop.errors.price')], [
            "shipping.*.names.{$default}" => __('shop.fields.method_name'),
            'shipping.*.price' => __('shop.fields.price'),
            'shipping.*.min_weight' => __('shop.fields.min_weight'),
            'shipping.*.max_weight' => __('shop.fields.max_weight'),
            'shipping.*.tracking_url' => __('shop.fields.tracking_url'),
            'shipping.*.free_from' => __('shop.fields.free_from'),
            'payments.*.fee' => __('shop.fields.fee'),
            'packeta.key' => __('shop.fields.packeta_key'),
        ]);
        $known = array_column($shop->shipping(), 'key');
        $texts = fn (mixed $texts): array => array_filter(array_intersect_key((array) $texts, array_flip($locales->all())), fn (mixed $text): bool => is_string($text) && $text !== '');

        $settings->set([
            'shop.notify' => Value::string($input['notify'] ?? ''),
            'shop.terms_page' => Value::string($input['terms_page'] ?? ''),
            'shop.privacy_page' => Value::string($input['privacy_page'] ?? ''),
            'shop.shipping' => array_map(fn (array $method): array => [
                // A cart remembers the chosen one by its key.
                'key' => in_array($method['key'], $known, true) ? $method['key'] : strtolower(Str::random(8)),
                'enabled' => (bool) $method['enabled'],
                'kind' => $method['kind'],
                'names' => $texts($method['names']),
                'notes' => $texts($method['notes'] ?? []),
                'price' => Price::parse(Value::string($method['price'])) ?? 0,
                'vat' => $method['vat'],
                'countries' => array_values(array_unique(Value::strings($method['countries'] ?? null))),
                'min_weight' => isset($method['min_weight']) ? Value::int($method['min_weight']) : null,
                'max_weight' => isset($method['max_weight']) ? Value::int($method['max_weight']) : null,
                'carrier' => Value::string($method['carrier'] ?? ''),
                'tracking_url' => ($method['carrier'] ?? '') === Tracking::OTHER ? Value::string($method['tracking_url'] ?? '') : '',
                'free_from' => $method['free_from'] === null ? null : Price::parse(Value::string($method['free_from'])),
            ], Value::rows($input['shipping'])),
            'shop.payments' => array_map(fn (array $method): array => [
                'enabled' => (bool) $method['enabled'],
                'notes' => $texts($method['notes'] ?? []),
                'fee' => Price::parse(Value::string($method['fee'])) ?? 0,
                'vat' => $method['vat'],
            ], array_map(Value::map(...), Value::map($input['payments']))),
            'shop.packeta' => ['key' => Value::string(data_get($input, 'packeta.key')), 'sender' => trim(Value::string(data_get($input, 'packeta.sender')))],
        ]);
        $log->log('settings.updated', meta: ['section' => 'shop']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    /**
     * A provider that is switched on needs its keys, and the currency of the shop.
     *
     * @return array<string, list<mixed>>
     */
    private function onlineRules(Request $request, ShopSettings $shop, Gateways $gateways): array
    {
        $rules = [];

        foreach (array_keys(Gateways::ALL) as $key) {
            if ($request->boolean("payments.{$key}.enabled") && ! $gateways->takes($key, $shop->currency())) {
                $problem = in_array($shop->currency(), $gateways->get($key)?->currencies() ?? [], true) ? 'gateway_ready' : 'gateway_currency';
                $rules["payments.{$key}.enabled"] = ['required', fn (string $attribute, mixed $value, Closure $fail) => $fail(__("shop.errors.{$problem}", ['currency' => $shop->currency()]))];
            }
        }

        return $rules;
    }
}
