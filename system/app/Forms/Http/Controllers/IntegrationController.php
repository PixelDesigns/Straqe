<?php

declare(strict_types=1);

namespace App\Forms\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Modules\Modules;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Forms\Captcha;
use App\Forms\Newsletter\NewsletterException;
use App\Forms\Newsletter\Newsletters;
use App\Forms\Shop\ShopNewsletter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Integrations: the keys of the newsletter services (D-086).
 * A key never leaves the server; empty means "keep the saved one".
 */
final readonly class IntegrationController
{
    public function __construct(private Newsletters $newsletters, private Settings $settings) {}

    public function show(Modules $modules): Response
    {
        return Inertia::render('forms/Integrations', [
            'providers' => array_map(fn (string $provider): array => [
                'key' => $provider,
                'configured' => $this->newsletters->key($provider) !== '',
            ], array_keys(Newsletters::PROVIDERS)),
            'captcha' => [
                'provider' => $this->settings->string('captcha.provider'),
                'site_key' => $this->settings->string('captcha.site_key'),
                'has_secret' => $this->settings->string('captcha.secret') !== '',
                'score' => Value::float($this->settings->get('captcha.score')),
            ],
            // At the registration of the shop; null while there is no shop.
            'customers' => $modules->isEnabled('shop') ? (array) $this->settings->get(ShopNewsletter::SETTING) : null,
            'captchaProviders' => array_keys(Captcha::PROVIDERS),
        ]);
    }

    public function update(Request $request, ActivityLogger $log): RedirectResponse
    {
        $request->validate([
            'keys' => ['array'],
            'keys.*' => ['nullable', 'string', 'max:500'],
            'remove' => ['array'],
            'remove.*' => ['string'],
            'customers' => ['sometimes', 'array'],
            'customers.provider' => ['nullable', 'string', 'in:'.implode(',', $this->newsletters->configured())],
            'customers.list' => ['nullable', 'required_with:customers.provider', 'string', 'max:100'],
            'captcha' => ['sometimes', 'array'],
            'captcha.provider' => ['nullable', 'string', 'in:'.implode(',', array_keys(Captcha::PROVIDERS))],
            'captcha.site_key' => ['nullable', 'string', 'max:200'],
            'captcha.secret' => ['nullable', 'string', 'max:500'],
            'captcha.score' => ['nullable', 'numeric', 'min:0.1', 'max:0.9'],
        ]);
        $values = [];

        if ($request->has('captcha')) {
            $provider = Value::string($request->input('captcha.provider', ''));
            $values['captcha.provider'] = $provider;
            $values['captcha.site_key'] = trim(Value::string($request->input('captcha.site_key', '')));
            $values['captcha.score'] = Value::float($request->input('captcha.score') ?? 0.5);

            // Empty keeps the saved secret; a new service needs a new one.
            if ($request->filled('captcha.secret')) {
                $values['captcha.secret'] = trim(Value::string($request->input('captcha.secret')));
            } elseif ($provider !== $this->settings->string('captcha.provider') || $provider === '') {
                $values['captcha.secret'] = null;
            }
        }

        if ($request->has('customers')) {
            $values[ShopNewsletter::SETTING] = ['provider' => Value::string($request->input('customers.provider', '')), 'list' => Value::string($request->input('customers.list', ''))];
        }

        foreach (array_keys(Newsletters::PROVIDERS) as $provider) {
            if (in_array($provider, (array) $request->input('remove', []), true)) {
                $values[Newsletters::setting($provider)] = null;
            } elseif (($key = trim(Value::string($request->input("keys.{$provider}", '')))) !== '') {
                $values[Newsletters::setting($provider)] = $key;
            }
        }

        if ($values !== []) {
            $this->settings->set($values);
            $log->log('settings.integrations', null, ['providers' => array_keys($values)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('modules.saved')]);

        return back();
    }

    /** Asks the service for its lists: that also shows whether the key works. */
    public function lists(string $provider): JsonResponse
    {
        $service = $this->newsletters->provider($provider);
        $key = $this->newsletters->key($provider);

        if ($service === null || $key === '') {
            return response()->json(['message' => __('forms.newsletter.no_key')], 422);
        }

        try {
            return response()->json(['lists' => $service->lists($key)]);
        } catch (NewsletterException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        } catch (ConnectionException) {
            return response()->json(['message' => __('forms.newsletter.unreachable')], 422);
        }
    }
}
