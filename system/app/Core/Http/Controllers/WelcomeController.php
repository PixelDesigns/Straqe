<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Install\FirstLogin;
use App\Core\Users\Avatars;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

/** The end of the installation: signs its owner in and asks them to protect the account. */
class WelcomeController
{
    public function __invoke(Request $request, FirstLogin $firstLogin, Avatars $avatars): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            $user = $firstLogin->take($request);

            if ($user === null || ! $user->isActive()) {
                return redirect()->route('login', ['installed' => 1]);
            }

            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            // They typed it a few minutes ago: the two-factor setup need not ask again.
            $request->session()->passwordConfirmed();

            return redirect()->route('welcome')->withCookie(Cookie::forget(FirstLogin::COOKIE));
        }

        if (! $user->mustSetUpTwoFactor()) {
            return redirect()->route('dashboard');
        }

        $photo = $avatars->path($user);

        return Inertia::render('install/Done', [
            'name' => $user->first_name ?? $user->name,
            // Until the account is protected no other address opens, not even that of the photo.
            'photo' => $photo === null ? null : Avatars::inline($photo),
            'login' => route('login'),
        ]);
    }
}
