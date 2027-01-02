<?php

declare(strict_types=1);

namespace App\Api\Http;

use App\Api\ApiKey;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The API answers only with a valid key, sent in a header (never in the
 * address, where logs would keep it): "Authorization: Bearer …" or
 * "X-Api-Key: …". 120 requests a minute for each key.
 */
final class RequireApiKey
{
    public const int PER_MINUTE = 120;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('OPTIONS')) {
            return self::cors(response()->noContent());
        }

        $key = ApiKey::findByKey((string) ($request->bearerToken() ?? $request->header('X-Api-Key', '')));

        if ($key === null) {
            return self::cors(new JsonResponse(['message' => __('api.unauthorized')], 401, ['WWW-Authenticate' => 'Bearer']));
        }

        $limit = 'api:'.$key->id;

        if (RateLimiter::tooManyAttempts($limit, self::PER_MINUTE)) {
            return self::cors(new JsonResponse(['message' => __('api.too_many')], 429, ['Retry-After' => (string) RateLimiter::availableIn($limit)]));
        }

        RateLimiter::hit($limit, 60);

        // Written at most once a minute: the API must not write on every request.
        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->save();
        }

        /** @var Response $response */
        $response = $next($request);

        return self::cors($response);
    }

    private static function cors(Response $response): Response
    {
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('Access-Control-Allow-Methods', 'GET, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Authorization, X-Api-Key, Accept');
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
