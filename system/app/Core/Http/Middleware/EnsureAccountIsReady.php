<?php

declare(strict_types=1);

namespace App\Core\Http\Middleware;

use App\Core\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of disabled users, and keeps everyone whose role needs
 * two-factor authentication on the setup page until it is done.
 */
class EnsureAccountIsReady
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if (! $user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->guest(route('login'));
        }

        if ($user->role->requires_two_factor && $request->routeIs('two-factor.disable')) {
            abort(Response::HTTP_FORBIDDEN);
        }

        if ($user->mustSetUpTwoFactor() && ! $request->routeIs('welcome', 'two-factor.*', 'password.confirm*', 'password.confirmation', 'logout')) {
            return $request->expectsJson()
                ? abort(Response::HTTP_FORBIDDEN)
                : redirect()->route('two-factor.setup');
        }

        return $next($request);
    }
}
