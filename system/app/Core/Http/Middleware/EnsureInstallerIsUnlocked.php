<?php

declare(strict_types=1);

namespace App\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstallerIsUnlocked
{
    public const string SESSION_KEY = 'install.unlocked';

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        return $request->session()->get(self::SESSION_KEY) === true
            ? $next($request)
            : redirect()->route('install.start');
    }
}
