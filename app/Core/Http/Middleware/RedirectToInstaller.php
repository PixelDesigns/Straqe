<?php

declare(strict_types=1);

namespace App\Core\Http\Middleware;

use App\Core\Install\Installation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Until the installation is finished every page leads to the installer. */
class RedirectToInstaller
{
    public function __construct(private readonly Installation $installation) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->installation->isInstalled() && ! $request->is('install', 'install/*', 'up')) {
            return redirect('/install');
        }

        return $next($request);
    }
}
