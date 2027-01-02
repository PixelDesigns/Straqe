<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Shop\Invoicing\Billingo;
use App\Shop\Invoicing\InvoiceException;
use App\Shop\Invoicing\Invoicers;
use App\Shop\Invoicing\InvoicingSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Webshop → Számlázás. Access is checked by the "can" middleware of the routes. */
final readonly class InvoicingSettingsController
{
    public function show(InvoicingSettings $settings, Billingo $billingo): Response
    {
        $blocks = null;
        $problem = null;

        // Its invoice pads, to choose from: only with a saved key.
        if ($settings->secret('billingo_key') !== '') {
            try {
                $blocks = $billingo->blocks();
            } catch (InvoiceException $error) {
                $problem = $error->getMessage();
            }
        }

        return Inertia::render('shop/Invoicing', [
            'values' => [
                'provider' => $settings->provider(),
                'electronic' => $settings->isElectronic(),
                'prefix' => $settings->text('prefix'),
                'block' => $settings->text('block') === '' ? null : (int) $settings->text('block'),
                'secrets' => array_fill_keys(InvoicingSettings::SECRETS, ''),
            ],
            // Only whether it is there: a key never goes back to the browser.
            'hasSecret' => array_map(fn (string $key): bool => $settings->secret($key) !== '', array_combine(InvoicingSettings::SECRETS, InvoicingSettings::SECRETS)),
            'blocks' => $blocks,
            'blocksProblem' => $problem,
        ]);
    }

    public function update(Request $request, Settings $settings, InvoicingSettings $invoicing, ActivityLogger $log): RedirectResponse
    {
        $provider = $request->string('provider')->toString();
        $needs = fn (string $secret): string => $provider === explode('_', $secret)[0] && $invoicing->secret($secret) === '' ? 'required' : 'nullable';
        $input = $request->validate([
            'provider' => ['present', 'nullable', Rule::in(['', ...array_keys(Invoicers::ALL)])],
            'electronic' => ['required', 'boolean'],
            'prefix' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9]*$/'],
            // The pads can be chosen once the key is saved.
            'block' => [$provider === 'billingo' && $invoicing->secret('billingo_key') !== '' ? 'required' : 'nullable', 'integer', 'min:1'],
            'secrets' => ['array:'.implode(',', InvoicingSettings::SECRETS)],
            'secrets.szamlazz_key' => [$needs('szamlazz_key'), 'string', 'max:200'],
            'secrets.billingo_key' => [$needs('billingo_key'), 'string', 'max:200'],
        ], attributes: ['secrets.szamlazz_key' => __('shop.fields.secret'), 'secrets.billingo_key' => __('shop.fields.secret'), 'block' => __('shop.fields.block'), 'prefix' => __('shop.fields.prefix')]);

        $settings->set([
            'shop.invoicing' => ['provider' => Value::string($input['provider'] ?? ''), 'electronic' => $request->boolean('electronic'), 'prefix' => Value::string($input['prefix'] ?? ''), 'block' => $input['block'] ?? null],
            // An empty one keeps what is there; the Agent key only works in lower case.
            ...collect((array) ($input['secrets'] ?? []))->filter(fn (mixed $secret): bool => is_string($secret) && trim($secret) !== '')
                ->mapWithKeys(fn (string $secret, string $key): array => ["shop.{$key}" => $key === 'szamlazz_key' ? strtolower(trim($secret)) : trim($secret)])->all(),
        ]);
        $log->log('settings.updated', meta: ['section' => 'shop']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }
}
