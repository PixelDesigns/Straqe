<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers\Install;

use App\Core\Install\FirstLogin;
use App\Core\Install\Installer;
use App\Core\Install\InstallSteps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The installation itself, once every question has its answer. The page asks
 * again and again until it is done, so no request is long, and what it shows
 * is where the work really stands.
 */
class RunController
{
    private const float SECONDS = 3.0;

    /** Of the whole work; the rest is the account, the settings and the modules. */
    private const int TABLES = 90;

    public function show(Request $request): Response|RedirectResponse
    {
        return InstallSteps::missingBefore($request, 'run') ?? Inertia::render('install/Run');
    }

    public function store(Request $request, Installer $installer, FirstLogin $firstLogin): JsonResponse
    {
        abort_if(InstallSteps::missingBefore($request, 'run') !== null, 409);
        $answers = $request->session()->get('install');

        try {
            $tables = $installer->makeTables(microtime(true) + self::SECONDS);

            if ($tables['done'] < $tables['total']) {
                return response()->json(['percent' => (int) floor(self::TABLES * $tables['done'] / $tables['total']), 'next' => null]);
            }

            $user = $installer->install($answers['account'], $answers['profile'], $answers['site'], $answers['kind']['modules'], $request->root());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => __('install.failed')], 500);
        }

        $request->session()->invalidate();

        // The page loads the address anew: the admin path may have changed, and
        // sessions move to the database from here on.
        return response()
            ->json(['percent' => 100, 'next' => "/{$answers['site']['admin_path']}/welcome"])
            ->withCookie($firstLogin->cookieFor($user, $request->isSecure()));
    }
}
