<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Shop\Shipping\Couriers\Couriers;
use App\Shop\Shipping\CourierSettings;
use App\Shop\Shipping\DpdLists;
use App\Shop\Shipping\PickupPoints;
use App\Shop\Tax\Countries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Webshop → Futárszolgálatok. Access is checked by the "can" middleware of the routes. */
final readonly class CourierSettingsController
{
    public function show(CourierSettings $settings, Couriers $couriers, PickupPoints $points): Response
    {
        $secrets = array_merge(...array_values(CourierSettings::SECRETS));

        return Inertia::render('shop/Couriers', [
            'values' => [
                'sender' => [...$settings->sender(), ...$settings->box()],
                'couriers' => array_map(fn (string $carrier): array => [
                    ...array_combine(CourierSettings::FIELDS[$carrier], array_map(fn (string $field): string => $settings->text($carrier, $field), CourierSettings::FIELDS[$carrier])),
                    'test' => $settings->isTest($carrier),
                ], array_combine(array_keys(CourierSettings::FIELDS), array_keys(CourierSettings::FIELDS))),
                'secrets' => array_fill_keys($secrets, ''),
            ],
            'carriers' => array_map(fn (string $carrier): array => [
                'key' => $carrier, 'name' => PickupPoints::NAMES[$carrier], 'fields' => CourierSettings::FIELDS[$carrier], 'secrets' => CourierSettings::SECRETS[$carrier],
                'testable' => in_array($carrier, CourierSettings::TESTABLE, true), 'ready' => in_array($carrier, $couriers->ready(), true),
            ], array_keys(CourierSettings::FIELDS)),
            // The point lists that come only on request.
            'large' => array_map(fn (array $list): array => [...$list, 'name' => Countries::name($list['code'], app()->getLocale())], $points->large()),
            // Only whether it is there: a key never goes back to the browser.
            'hasSecret' => array_map(fn (string $key): bool => $settings->secret($key) !== '', array_combine($secrets, $secrets)),
        ]);
    }

    /** The large list of a country: fetched in the background, then every night. */
    public function addPoints(string $country, DpdLists $lists, ActivityLogger $log): RedirectResponse
    {
        $lists->add($country);
        $log->log('settings.updated', meta: ['section' => 'shop']);

        return back();
    }

    public function removePoints(string $country, PickupPoints $points, ActivityLogger $log): RedirectResponse
    {
        $points->removeLarge($country);
        $log->log('settings.updated', meta: ['section' => 'shop']);

        return back();
    }

    public function update(Request $request, Settings $settings, ActivityLogger $log): RedirectResponse
    {
        $secrets = array_merge(...array_values(CourierSettings::SECRETS));
        $rules = [
            'sender' => ['required', 'array'],
            'sender.name' => ['nullable', 'string', 'max:100'],
            'sender.contact' => ['nullable', 'string', 'max:100'],
            'sender.phone' => ['nullable', 'string', 'max:20', 'regex:/^\+\d{7,15}$/'],
            'sender.email' => ['nullable', 'email', 'max:150'],
            'sender.zip' => ['nullable', 'string', 'max:10'],
            'sender.city' => ['nullable', 'string', 'max:50'],
            'sender.address' => ['nullable', 'string', 'max:100'],
            'sender.length' => ['required', 'integer', 'min:1', 'max:300'],
            'sender.width' => ['required', 'integer', 'min:1', 'max:300'],
            'sender.height' => ['required', 'integer', 'min:1', 'max:300'],
            'sender.weight' => ['required', 'integer', 'min:1', 'max:70000'],
            'secrets' => ['array:'.implode(',', $secrets)],
            // DPD's token is a long one.
            'secrets.*' => ['nullable', 'string', 'max:4000'],
        ];

        foreach (CourierSettings::FIELDS as $carrier => $fields) {
            $rules["couriers.{$carrier}.test"] = ['boolean'];

            foreach ($fields as $field) {
                $rules["couriers.{$carrier}.{$field}"] = ['nullable', 'string', 'max:100', ...($carrier === 'gls' && $field === 'client' ? ['regex:/^\d+$/'] : [])];
            }
        }

        $input = $request->validate($rules, ['sender.phone.regex' => __('shop.errors.courier_phone')], [
            'sender.phone' => __('shop.fields.phone'), 'sender.email' => __('shop.fields.email'), 'couriers.gls.client' => __('shop.fields.gls_client'),
        ]);
        $text = fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '';

        $settings->set([
            'shop.sender' => [
                ...array_combine(CourierSettings::SENDER, array_map(fn (string $field): string => $text(data_get($input, ['sender', $field])), CourierSettings::SENDER)),
                ...array_combine(array_keys(CourierSettings::BOX), array_map(fn (string $field): int => Value::int(data_get($input, ['sender', $field])), array_keys(CourierSettings::BOX))),
            ],
            'shop.couriers' => array_map(fn (string $carrier): array => [
                ...array_combine(CourierSettings::FIELDS[$carrier], array_map(fn (string $field): string => $text(data_get($input, ['couriers', $carrier, $field])), CourierSettings::FIELDS[$carrier])),
                'test' => data_get($input, ['couriers', $carrier, 'test']) ? '1' : '',
            ], array_combine(array_keys(CourierSettings::FIELDS), array_keys(CourierSettings::FIELDS))),
            // An empty one keeps what is there.
            ...collect((array) ($input['secrets'] ?? []))->filter(fn (mixed $secret): bool => $text($secret) !== '')->mapWithKeys(fn (mixed $secret, string $key): array => ["shop.{$key}" => $text($secret)])->all(),
        ]);
        $log->log('settings.updated', meta: ['section' => 'shop']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }
}
