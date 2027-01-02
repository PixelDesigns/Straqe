<?php

declare(strict_types=1);

namespace App\Statistics\Http;

use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Statistics\Visits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Kereső és mérés → Látogatottság (D-202). */
final readonly class StatisticsController
{
    private const array PERIODS = [7, 30, 90, 365];

    public function __construct(private Visits $visits) {}

    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $days = $request->integer('days', 30);
        $days = in_array($days, self::PERIODS, true) ? $days : 30;

        return Inertia::render('site/Visits', [
            'days' => $days,
            'periods' => self::PERIODS,
            'report' => $this->visits->report($days),
            'consent' => $this->visits->waitsForConsent(),
            'canSet' => $user->hasCapability('settings.general'),
            'kept' => Visits::KEPT_MONTHS,
        ]);
    }

    public function update(Request $request, Settings $settings, ActivityLogger $log): RedirectResponse
    {
        $request->validate(['consent' => ['required', 'boolean']]);
        $settings->set([Visits::CONSENT => $request->boolean('consent')]);
        $log->log('settings.updated', meta: ['section' => 'statistics']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }
}
