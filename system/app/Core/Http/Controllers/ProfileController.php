<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Http\Requests\ProfileUpdateRequest;
use App\Core\Language\AdminLanguage;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('account/Profile', [
            'language' => $request->user()?->preferredLocale(),
            'bio' => $request->user()?->bio,
            'lastName' => $request->user()?->last_name,
            'firstName' => $request->user()?->first_name,
            'avatarPublic' => $request->user()?->avatar_public,
            'languages' => AdminLanguage::ALL,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user() ?? abort(401);
        $user->fill(Value::map($request->safe()->except('current_password', 'language')));
        $user->locale = $request->safe()->string('language', $user->locale)->toString();

        $user->save();

        // The answer is already in the new language; the next page loads its texts (HandleInertiaRequests::version).
        app()->setLocale($user->preferredLocale());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.profile_updated')]);

        return to_route('profile.edit');
    }
}
