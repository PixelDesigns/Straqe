<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Money\Price;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Shop\Models\Product;
use App\Shop\Products\ProductService;
use App\Shop\Reviews\ReviewSettings;
use App\Shop\ShopSettings;
use App\Shop\Tax\Countries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Termékek → Bolt beállításai. Access is checked by the "can" middleware of the routes. */
final readonly class ShopSettingsController
{
    public function show(ShopSettings $shop, Settings $settings, ReviewSettings $reviews): Response
    {
        $used = Product::query()->toBase()->whereNotNull('vat')->groupBy('vat')->selectRaw('vat, count(*) as aggregate')->pluck('aggregate', 'vat');

        return Inertia::render('shop/Settings', [
            'values' => [
                'currency' => $shop->currency(),
                'vat_exempt' => $shop->isExempt(),
                'low_stock' => $shop->lowStock(),
                'download_days' => $shop->downloads()['days'],
                'download_count' => $shop->downloads()['count'],
                'show_net' => $settings->get('shop.show_net') === true,
                'reminders' => $shop->reminds(),
                'reviews' => $reviews->all(),
                'country' => $shop->country(),
                'countries' => array_values(array_diff($shop->countries(), [$shop->country()])),
                'vat_destination' => $shop->chargesDestinationVat(),
                'vat_companies' => $shop->sellsWithoutVat(),
                'vat_abroad' => (object) array_map(fn (array $rates): object => (object) array_map(fn (int $rate): float|int => $rate / 100, $rates), $shop->vatAbroad()),
                'rates' => array_map(fn (array $rate): array => ['key' => $rate['key'], 'name' => $rate['name'], 'percent' => $rate['rate'] / 100], $shop->rates()),
            ],
            'used' => (object) $used->map(fn ($count): int => Value::int($count))->all(),
            'currencies' => array_keys(Price::CURRENCIES),
            'countries' => array_map(fn (string $code, string $name): array => ['code' => $code, 'name' => $name], array_keys(Countries::names(app()->getLocale())), Countries::names(app()->getLocale())),
            // What a new row of another EU country starts with.
            'standard' => array_map(fn (int $rate): float|int => $rate / 100, Countries::EU),
            'hasProducts' => Product::query()->exists(),
        ]);
    }

    public function update(Request $request, Settings $settings, ShopSettings $shop, ProductService $products, ActivityLogger $log): RedirectResponse
    {
        $input = $request->validate([
            'currency' => ['required', 'in:'.implode(',', array_keys(Price::CURRENCIES))],
            'vat_exempt' => ['required', 'boolean'],
            'show_net' => ['required', 'boolean'],
            'reminders' => ['boolean'],
            'reviews' => ['array:enabled,everyone,photos,publish_verified,invite,invite_days'],
            'reviews.enabled' => ['required_with:reviews', 'boolean'],
            'reviews.everyone' => ['required_with:reviews', 'boolean'],
            'reviews.photos' => ['required_with:reviews', 'boolean'],
            'reviews.publish_verified' => ['required_with:reviews', 'boolean'],
            'reviews.invite' => ['required_with:reviews', 'boolean'],
            'reviews.invite_days' => ['required_with:reviews', 'integer', 'between:0,365'],
            'low_stock' => ['required', 'integer', 'between:0,100000'],
            'download_days' => ['nullable', 'integer', 'between:1,3650'],
            'download_count' => ['nullable', 'integer', 'between:1,1000'],
            'country' => ['required', Rule::in(array_keys(Countries::names(app()->getLocale())))],
            'countries' => ['present', 'list', 'max:250'],
            'countries.*' => ['string', 'distinct', Rule::in(array_keys(Countries::names(app()->getLocale())))],
            'vat_destination' => ['required', 'boolean'],
            'vat_companies' => ['required', 'boolean'],
            'vat_abroad' => ['present', 'array:'.implode(',', array_keys(Countries::EU))],
            'vat_abroad.*' => ['array'],
            'vat_abroad.*.*' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'rates' => ['required', 'list', 'min:1', 'max:10'],
            'rates.*.key' => ['present', 'nullable', 'string', 'distinct'],
            'rates.*.name' => ['required', 'string', 'max:40'],
            'rates.*.percent' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
        ], attributes: ['rates.*.name' => __('shop.fields.rate_name'), 'rates.*.percent' => __('shop.fields.rate'), 'vat_abroad.*.*' => __('shop.fields.rate')]);

        $known = array_column($shop->rates(), 'key');
        $rates = array_map(fn (array $rate): array => [
            'key' => in_array($rate['key'], $known, true) ? $rate['key'] : strtolower(Str::random(8)),
            'name' => trim(Value::string($rate['name'])),
            'rate' => (int) round(Value::float($rate['percent']) * 100),
        ], Value::rows($input['rates']));

        // Its products would quietly get another rate.
        if (Product::query()->whereIn('vat', array_diff($known, array_column($rates, 'key')))->exists()) {
            throw ValidationException::withMessages(['rates' => __('shop.errors.rate_used')]);
        }

        $before = [$shop->currency(), $shop->isExempt(), $shop->rates()];
        $settings->set([
            'shop.currency' => $input['currency'],
            'shop.vat_exempt' => $request->boolean('vat_exempt'),
            'shop.low_stock' => $request->integer('low_stock'),
            'shop.downloads' => ['days' => $request->integer('download_days') ?: $shop->downloads()['days'], 'count' => $request->integer('download_count') ?: $shop->downloads()['count']],
            'shop.show_net' => $request->boolean('show_net'),
            'shop.reminders' => $request->boolean('reminders'),
            ...($request->has('reviews') ? [ReviewSettings::KEY => [
                ...array_map(fn (string $key): bool => $request->boolean("reviews.{$key}"), ['enabled' => 'enabled', 'everyone' => 'everyone', 'photos' => 'photos', 'publish_verified' => 'publish_verified', 'invite' => 'invite']),
                'invite_days' => $request->integer('reviews.invite_days'),
            ]] : []),
            'shop.vat_rates' => $rates,
            'shop.country' => $input['country'],
            'shop.countries' => array_values(array_diff(Value::strings($input['countries']), [Value::string($input['country'])])),
            'shop.vat_destination' => $request->boolean('vat_destination'),
            'shop.vat_companies' => $request->boolean('vat_companies'),
            // Only of rates that are there; an empty one is the country's standard rate.
            'shop.vat_abroad' => array_filter(array_map(fn (array $abroad): array => array_map(
                fn (mixed $percent): int => (int) round(Value::float($percent) * 100),
                array_filter(array_intersect_key($abroad, array_flip(array_column($rates, 'key'))), is_numeric(...)),
            ), array_map(Value::array(...), Value::map($input['vat_abroad'])))),
        ]);

        if ($before !== [$shop->currency(), $shop->isExempt(), $shop->rates()]) {
            $products->repriceAll();
        }

        $log->log('settings.updated', meta: ['section' => 'shop']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }
}
