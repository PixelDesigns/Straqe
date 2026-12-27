<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers\Install;

use App\Core\Http\Requests\Install\AccountRequest;
use App\Core\Install\InstallSteps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** The first user, the developer. */
class AccountController
{
    public function show(Request $request): Response|RedirectResponse
    {
        return InstallSteps::missingBefore($request, 'account') ?? Inertia::render('install/Account', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(AccountRequest $request): RedirectResponse
    {
        // Until there is a users table it waits in the session, which is a file: only its hash.
        $request->session()->put('install.account', [
            'first_name' => $request->string('first_name')->toString(),
            'last_name' => $request->string('last_name')->toString(),
            'email' => $request->string('email')->toString(),
            'password' => Hash::make($request->string('password')->toString()),
        ]);

        return redirect()->route('install.profile');
    }
}
