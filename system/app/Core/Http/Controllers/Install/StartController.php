<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers\Install;

use App\Core\Http\Middleware\EnsureInstallerIsUnlocked;
use App\Core\Install\InstallCode;
use App\Core\System\ServerRequirements;
use App\Core\System\Value;
use App\Core\System\WebExposure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StartController
{
    public function show(ServerRequirements $requirements, InstallCode $code): Response
    {
        return Inertia::render('install/Start', [
            'checks' => $requirements->checks(),
            'passes' => $requirements->passes(),
            'codeFile' => $code->displayPath(),
        ]);
    }

    public function store(Request $request, ServerRequirements $requirements, InstallCode $code, WebExposure $exposure): RedirectResponse
    {
        $input = $request->validate(['code' => ['required', 'string', 'max:20']]);

        if (! $code->matches(Value::string($input['code']))) {
            throw ValidationException::withMessages(['code' => __('install.wrong_code')]);
        }

        if (! $requirements->passes()) {
            throw ValidationException::withMessages(['code' => __('install.requirements_missing')]);
        }

        // Passwords are about to be written down: not where anybody can read them.
        if ($exposure->check($request->root()) === true) {
            throw ValidationException::withMessages(['code' => __('system.hints.exposed')]);
        }

        $request->session()->regenerate();
        $request->session()->put(EnsureInstallerIsUnlocked::SESSION_KEY, true);

        return redirect()->route('install.database');
    }
}
