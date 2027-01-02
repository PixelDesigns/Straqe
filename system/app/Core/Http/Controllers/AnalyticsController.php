<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Analytics\AnalyticsException;
use App\Core\Analytics\GoogleAnalytics;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Statistics (the GA4 property and its service account) and the
 * numbers of the dashboard (D-096). The key never goes back to the browser.
 */
final readonly class AnalyticsController
{
    public function __construct(private GoogleAnalytics $analytics, private Settings $settings) {}

    public function show(): Response
    {
        return Inertia::render('site/Analytics', [
            'propertyId' => $this->settings->string('analytics.property_id'),
            'account' => $this->analytics->credentials()['client_email'] ?? null,
        ]);
    }

    public function update(Request $request, ActivityLogger $log): RedirectResponse
    {
        $request->validate([
            'property_id' => ['nullable', 'string', 'regex:/^\d{5,15}$/'],
            'credentials' => ['nullable', 'string', 'max:10000'],
            'remove' => ['boolean'],
        ]);
        $values = ['analytics.property_id' => trim(Value::string($request->input('property_id', '')))];

        if ($request->boolean('remove')) {
            $values['analytics.credentials'] = null;
        } elseif ($request->filled('credentials')) {
            $json = trim($request->string('credentials')->toString());

            if (GoogleAnalytics::parse($json) === null) {
                return back()->withErrors(['credentials' => __('core.analytics.bad_json')]);
            }

            $values['analytics.credentials'] = $json;
        }

        // What was kept for the old property or key goes, before and after the change.
        $this->analytics->forget();
        $this->settings->set($values);
        $this->analytics->forget();
        $log->log('settings.updated', meta: ['section' => 'analytics']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    /** "Kapcsolat ellenőrzése": the smallest report, so a wrong key or right shows at once. */
    public function check(): JsonResponse
    {
        try {
            $this->analytics->check();
        } catch (AnalyticsException $error) {
            return response()->json(['ok' => false, 'message' => $error->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'message' => __('core.analytics.works')]);
    }

    /** The dashboard's numbers, fetched after the page itself (it does not wait for Google). */
    public function report(Request $request): JsonResponse
    {
        if (! $this->analytics->configured()) {
            return response()->json(['configured' => false]);
        }

        try {
            return response()->json(['configured' => true, 'report' => $this->analytics->report($request->integer('days', 28), $request->boolean('fresh'))]);
        } catch (AnalyticsException $error) {
            return response()->json(['configured' => true, 'error' => $error->getMessage()]);
        }
    }
}
