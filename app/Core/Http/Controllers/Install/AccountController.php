<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers\Install;

use App\Core\Http\Requests\Install\AccountRequest;
use App\Core\Install\Installer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

class AccountController
{
    public function show(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has('install.site')) {
            return redirect()->route('install.site');
        }

        return Inertia::render('install/Account', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(AccountRequest $request, Installer $installer): HttpResponse
    {
        /** @var array{name: string, locale: string, timezone: string, admin_path: string}|null $site */
        $site = $request->session()->get('install.site');

        if ($site === null) {
            return redirect()->route('install.site');
        }

        try {
            $installer->install(
                $site,
                $request->root(),
                $request->string('name')->toString(),
                $request->string('email')->toString(),
                $request->string('password')->toString(),
            );
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['install' => __('install.failed')]);
        }

        $request->session()->invalidate();

        // A full page load: the admin path may have changed, and sessions move
        // to the database from here on.
        return Inertia::location("/{$site['admin_path']}/login?installed=1");
    }
}
