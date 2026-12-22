<?php

declare(strict_types=1);

namespace App\Rendering\Http\Middleware;

use App\Rendering\Performance\MeasureToken;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells the admin's performance check (D-124) what making a page cost, in a
 * header. Only with its signed word: for everybody else nothing is measured.
 */
final class MeasureRendering
{
    public const string HEADER = 'X-CMS-Measure';

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->query(MeasureToken::QUERY);

        if (! is_string($token) || ! MeasureToken::isValid('/'.trim($request->path(), '/'), $token)) {
            return $next($request);
        }

        $began = (float) $request->server('REQUEST_TIME_FLOAT', (string) microtime(true));
        $request->query->remove(MeasureToken::QUERY);
        /** @var array<string, int> $seen */
        $seen = [];
        $queryTime = 0.0;
        DB::listen(function (QueryExecuted $query) use (&$seen, &$queryTime): void {
            $key = hash('xxh128', $query->sql.serialize($query->bindings));
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $queryTime += $query->time;
        });

        $response = $next($request);
        $queries = array_sum($seen);
        $response->headers->set(self::HEADER, (string) json_encode([
            'ms' => (int) round((microtime(true) - $began) * 1000),
            'queries' => $queries,
            'repeated' => $queries - count($seen),
            'query_ms' => (int) round($queryTime),
            'memory_mb' => (int) round(memory_get_peak_usage(true) / 1048576),
        ]));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
