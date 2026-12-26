<?php

declare(strict_types=1);

namespace App\Core\Http\Middleware;

use App\Core\Http\ClientIp;
use App\Core\Http\Responses\PasswordResetLinkResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * How many letters with a reset link may be asked for in an hour, from one
 * place and to one address. Fortify has no setting for it. Over the limit
 * the answer is the usual one, so it tells nothing.
 */
final class LimitPasswordLetters
{
    private const int FROM_ONE_PLACE = 20;

    private const int TO_ONE_ADDRESS = 5;

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('password.email')) {
            return $next($request);
        }

        $place = 'password-letters|ip|'.ClientIp::key($request);
        $address = 'password-letters|to|'.hash('sha256', Str::lower($request->string('email')->trim()->toString()));

        if (RateLimiter::tooManyAttempts($place, self::FROM_ONE_PLACE) || RateLimiter::tooManyAttempts($address, self::TO_ONE_ADDRESS)) {
            return (new PasswordResetLinkResponse)->toResponse($request);
        }

        RateLimiter::hit($place, 3600);
        RateLimiter::hit($address, 3600);

        return $next($request);
    }
}
