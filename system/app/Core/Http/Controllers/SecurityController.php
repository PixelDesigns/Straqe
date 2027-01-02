<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Http\Requests\PasswordUpdateRequest;
use App\Core\Http\Requests\TwoFactorAuthenticationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

class SecurityController
{
    /**
     * Show the user's security settings page.
     */
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $props = [
            'canManageTwoFactor' => Features::canManageTwoFactorAuthentication(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ];

        if (Features::canManageTwoFactorAuthentication()) {
            $request->ensureStateIsValid();

            $user = $request->user() ?? abort(401);
            $props['twoFactorEnabled'] = $user->hasEnabledTwoFactorAuthentication();
            $props['twoFactorRequired'] = $user->role->requires_two_factor;
            $props['requiresConfirmation'] = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        return Inertia::render('account/Security', $props);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request, ActivityLogger $log): RedirectResponse
    {
        ($request->user() ?? abort(401))->update([
            'password' => $request->password,
        ]);

        $log->log('auth.password_changed');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.password_updated')]);

        return back();
    }
}
