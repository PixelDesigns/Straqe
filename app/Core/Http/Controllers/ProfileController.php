<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(): Response
    {
        return Inertia::render('account/Profile');
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->safe()->except('current_password'));

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.profile_updated')]);

        return to_route('profile.edit');
    }
}
