<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Dashboard\DashboardCards;
use App\Core\Modules\ModuleOffers;
use App\Core\System\SystemHealth;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(Request $request, SystemHealth $health, DashboardCards $cards, ModuleOffers $offers): Response
    {
        return Inertia::render('Dashboard', [
            'problemCount' => $request->user()->hasCapability('system.health') ? $health->problemCount() : 0,
            // Features that are off, for who can switch them on (D-128).
            'offers' => $request->user()->hasCapability('developer.modules') ? $offers->all() : [],
            'cards' => $cards->for($request->user()),
            // The visits come after the page (dashboard/analytics): only whether to ask.
            'analytics' => [
                'canView' => $request->user()->hasCapability('analytics.view'),
                'canSetUp' => $request->user()->hasCapability('settings.general'),
            ],
        ]);
    }
}
