<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Dashboard\DashboardCards;
use App\Core\Modules\ModuleOffers;
use App\Core\System\SystemHealth;
use App\Core\Update\Releases;
use App\Core\Update\Updater;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(Request $request, SystemHealth $health, DashboardCards $cards, ModuleOffers $offers, Updater $updater, Releases $releases): Response
    {
        $user = $request->user() ?? abort(401);

        return Inertia::render('Dashboard', [
            'problemCount' => $user->hasCapability('system.health') ? $health->problemCount() : 0,
            // A newer Straqe, for who can install it (D-163).
            'newVersion' => $user->hasCapability('system.update') && $updater->isAvailable() ? $releases->newer()['version'] ?? null : null,
            // Features that are off, for who can switch them on (D-128).
            'offers' => $user->hasCapability('developer.modules') ? $offers->all() : [],
            'cards' => $cards->for($user),
            // The visits come after the page (dashboard/analytics): only whether to ask.
            'analytics' => [
                'canView' => $user->hasCapability('analytics.view'),
                'canSetUp' => $user->hasCapability('settings.general'),
            ],
        ]);
    }
}
