<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Payments\Gateways;
use App\Core\Payments\GatewaySettings;
use App\Core\Payments\Payments;
use App\Core\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Integrációk → Online fizetés: the accounts at the payment providers, for everything that is paid on the site (D-147). */
final readonly class PaymentSettingsController
{
    private const array SECRETS = ['barion' => ['barion_key'], 'simplepay' => ['simplepay_key'], 'stripe' => ['stripe_key', 'stripe_webhook']];

    public function __construct(private Gateways $gateways, private GatewaySettings $online) {}

    public function show(): Response
    {
        $keys = array_keys(Gateways::ALL);

        return Inertia::render('site/Payments', [
            'values' => [
                'gateways' => array_map(fn (string $key): array => [
                    'enabled' => $this->isUsed($key),
                    'test' => $this->online->isTest($key),
                    ...array_map(fn (string $field): string => $this->online->text($key, $field), array_combine(GatewaySettings::FIELDS[$key], GatewaySettings::FIELDS[$key])),
                ], array_combine($keys, $keys)),
                'secrets' => array_fill_keys(Gateways::SECRETS, ''),
            ],
            // For the provider's own settings.
            'notifyUrls' => array_map(fn (string $key): string => route(Payments::NOTIFY_ROUTE, $key), array_combine($keys, $keys)),
            'currencies' => array_map(fn (string $key): array => $this->gateways->get($key)?->currencies() ?? [], array_combine($keys, $keys)),
            // Only whether it is there: a key never goes back to the browser.
            'hasSecret' => array_map(fn (string $key): bool => $this->online->secret($key) !== '', array_combine(Gateways::SECRETS, Gateways::SECRETS)),
        ]);
    }

    public function update(Request $request, Settings $settings, ActivityLogger $log): RedirectResponse
    {
        $rules = [];

        foreach (self::SECRETS as $key => $secrets) {
            $isOn = $request->boolean("gateways.{$key}.enabled");

            foreach (GatewaySettings::FIELDS[$key] as $field) {
                $rules["gateways.{$key}.{$field}"] = [$isOn ? 'required' : 'nullable', 'string', $field === 'payee' ? 'email' : 'min:1', 'max:200'];
            }

            foreach ($secrets as $secret) {
                $rules["secrets.{$secret}"] = [$isOn && $this->online->secret($secret) === '' ? 'required' : 'nullable', 'string', 'max:500', ...($secret === 'stripe_key' ? ['regex:/^\s*[sr]k_(test|live)_\w+\s*$/'] : []), ...($secret === 'stripe_webhook' ? ['starts_with:whsec_'] : [])];
            }
        }

        $input = $request->validate([
            'gateways' => ['required', 'array:'.implode(',', array_keys(Gateways::ALL))],
            'gateways.*.enabled' => ['required', 'boolean'],
            'gateways.*.test' => ['required', 'boolean'],
            'secrets' => ['array:'.implode(',', Gateways::SECRETS)],
            ...$rules,
        ], [], [
            ...array_map(fn (string $field): string => (string) __("payments.fields.{$field}"), ['gateways.barion.payee' => 'payee', 'gateways.simplepay.merchant' => 'merchant', 'gateways.simplepay.company' => 'company', 'gateways.simplepay.seat' => 'seat']),
            ...array_fill_keys(array_map(fn (string $key): string => "secrets.{$key}", Gateways::SECRETS), (string) __('payments.fields.secret')),
        ]);
        $on = array_filter($input['gateways'], fn (mixed $gateway): bool => is_array($gateway) && $gateway['enabled']);
        $values = ['payments.gateways' => array_map(fn (array $gateway): array => array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, [...array_diff_key($gateway, ['enabled' => 1]), 'test' => (bool) $gateway['test']]), $on)];

        foreach (self::SECRETS as $key => $secrets) {
            foreach ($secrets as $secret) {
                $typed = trim((string) ($input['secrets'][$secret] ?? ''));

                // An empty one keeps what is there; a provider switched off gives its keys back.
                if (! isset($on[$key])) {
                    $values["payments.{$secret}"] = '';
                } elseif ($typed !== '') {
                    $values["payments.{$secret}"] = $typed;
                }
            }
        }

        $settings->set($values);
        $log->log('settings.updated', meta: ['section' => 'payments']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('payments.saved')]);

        return back();
    }

    private function isUsed(string $key): bool
    {
        return array_any(self::SECRETS[$key], fn (string $secret): bool => $this->online->secret($secret) !== '')
            || array_any(GatewaySettings::FIELDS[$key], fn (string $field): bool => $this->online->text($key, $field) !== '');
    }
}
