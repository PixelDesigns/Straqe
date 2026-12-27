<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers\Install;

use App\Core\Http\Requests\Install\DatabaseRequest;
use App\Core\Install\DatabaseProbe;
use App\Core\Install\EnvironmentFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DatabaseController
{
    public function show(): Response
    {
        return Inertia::render('install/Database');
    }

    public function store(DatabaseRequest $request, DatabaseProbe $probe, EnvironmentFile $environment): RedirectResponse
    {
        $credentials = $request->credentials();
        $problem = $probe->problem($credentials);

        if ($problem !== null) {
            throw ValidationException::withMessages(['database' => __($problem)]);
        }

        $environment->set([
            'DB_HOST' => $credentials['host'],
            'DB_PORT' => (string) $credentials['port'],
            'DB_DATABASE' => $credentials['database'],
            'DB_USERNAME' => $credentials['username'],
            'DB_PASSWORD' => $credentials['password'],
        ]);
        $request->session()->put('install.database', true);

        return redirect()->route('install.account');
    }
}
