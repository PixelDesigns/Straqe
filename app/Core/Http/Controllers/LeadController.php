<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Leads\LeadReport;
use App\Core\Leads\LeadSources;
use App\Core\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Kereső és mérés → Lead-források (D-123). */
final readonly class LeadController
{
    private const array PERIODS = [7, 30, 90, 365];

    public function __construct(private Settings $settings, private LeadReport $report) {}

    public function show(Request $request): Response
    {
        $days = $this->days($request);

        return Inertia::render('site/Leads', [
            'enabled' => $this->settings->get(LeadSources::SETTING) === true,
            'conversion' => $this->settings->string('leads.conversion'),
            'days' => $days,
            'periods' => self::PERIODS,
            'report' => $this->report->summary(now()->subDays($days)),
        ]);
    }

    public function update(Request $request, ActivityLogger $log): RedirectResponse
    {
        $request->validate(['enabled' => ['required', 'boolean'], 'conversion' => ['nullable', 'string', 'max:100']]);
        $this->settings->set([LeadSources::SETTING => $request->boolean('enabled'), 'leads.conversion' => trim($request->string('conversion')->toString())]);
        $log->log('settings.updated', meta: ['section' => 'leads']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    public function googleAds(Request $request): StreamedResponse
    {
        $conversion = $this->settings->string('leads.conversion');
        abort_if($conversion === '', 422);

        return $this->report->googleAds(now()->subDays($this->days($request)), $conversion, $this->settings->string('site.timezone'));
    }

    private function days(Request $request): int
    {
        $days = $request->integer('days', 30);

        return in_array($days, self::PERIODS, true) ? $days : 30;
    }
}
