<?php

declare(strict_types=1);

namespace App\Statistics\Http;

use App\Core\Http\ClientIp;
use App\Core\Http\SameOrigin;
use App\Statistics\Visits;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

/** What the script of a page tells. No session and no cookie; the address of the visitor is not kept, only counted for the limit. */
final readonly class VisitController
{
    public const string PATH = 'cms-latogatas';

    private const string ROBOTS = '/bot|crawl|spider|slurp|headless|lighthouse|preview|monitor|pingdom|curl|wget|python|scan/i';

    public function __invoke(Request $request, Visits $visits): Response
    {
        abort_unless(SameOrigin::passes($request), 403);
        $key = 'visit|'.ClientIp::key($request);

        // Who works on the site is no visitor: the admin's cookie tells.
        if ($request->cookies->has(config()->string('session.cookie')) || preg_match(self::ROBOTS, (string) $request->userAgent()) === 1 || RateLimiter::tooManyAttempts($key, 60)) {
            return response()->noContent();
        }

        RateLimiter::hit($key, 60);
        $visits->count($request->json()->all());

        return response()->noContent();
    }
}
