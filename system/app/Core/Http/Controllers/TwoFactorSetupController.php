<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\System\Cron;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TwoFactorSetupController
{
    public function __invoke(Request $request, Cron $cron): Response
    {
        $user = $request->user() ?? abort(401);

        return Inertia::render('auth/TwoFactorSetup', [
            'started' => $user->two_factor_secret !== null,
            'enabled' => $user->hasEnabledTwoFactorAuthentication(),
            // Right after the installation the cron job is the next thing to do.
            'nextUrl' => $user->hasCapability('system.health') && $cron->lastRun() === null
                ? route('system.health', absolute: false)
                : route('dashboard', absolute: false),
        ]);
    }
}
