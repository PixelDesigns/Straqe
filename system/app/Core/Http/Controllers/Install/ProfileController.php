<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers\Install;

use App\Core\Http\Requests\Install\ProfileRequest;
use App\Core\Install\InstallSteps;
use App\Core\System\Value;
use App\Core\Users\Avatars;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The picture of the first user and the name others see. Can be skipped. */
class ProfileController
{
    public function show(Request $request): Response|RedirectResponse
    {
        return InstallSteps::missingBefore($request, 'profile') ?? Inertia::render('install/Profile', [
            'name' => self::name($request),
        ]);
    }

    public function store(ProfileRequest $request, Avatars $avatars): RedirectResponse
    {
        if ($back = InstallSteps::missingBefore($request, 'profile')) {
            return $back;
        }

        $avatar = $avatars->fromForm(Value::text($request->input('avatar')), $request->file('photo'));
        // Somebody who came back here in the browser: the photo before is not needed.
        $avatars->forget(Value::text($request->session()->get('install.profile.avatar')));
        $request->session()->put('install.profile', [
            'name' => $request->filled('name') ? $request->string('name')->toString() : self::name($request),
            'avatar' => $avatar,
        ]);

        return redirect()->route('install.appearance');
    }

    /** As it is written in the language of the installer. */
    private static function name(Request $request): string
    {
        /** @var array{first_name: string, last_name: string} $account */
        $account = $request->session()->get('install.account');

        return app()->getLocale() === 'hu'
            ? "{$account['last_name']} {$account['first_name']}"
            : "{$account['first_name']} {$account['last_name']}";
    }
}
