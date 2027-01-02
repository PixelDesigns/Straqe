<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Models\User;
use App\Core\System\Value;
use App\Core\Users\Avatars;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AvatarController
{
    public function __construct(private readonly Avatars $avatars) {}

    public function show(User $user): BinaryFileResponse
    {
        Gate::authorize('seePhoto', $user);
        $path = $this->avatars->path($user);
        abort_if($path === null, 404);

        return response()->file($path, [
            'Cache-Control' => 'private, max-age=604800',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** One's own: the account page. */
    public function update(Request $request): RedirectResponse
    {
        $request->validate([...Avatars::rules(), 'public' => ['required', 'boolean']]);
        $user = $request->user() ?? abort(401);
        $keep = $request->boolean('keep');
        $user->avatar_public = $request->boolean('public');
        $this->avatars->set($user, $keep ? $user->avatar : $this->avatars->fromForm(Value::text($request->input('avatar')), $request->file('photo')));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.profile_updated')]);

        return to_route('profile.edit');
    }
}
