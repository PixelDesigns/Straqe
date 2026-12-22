<?php

declare(strict_types=1);

namespace App\Rendering\Redirects;

use Illuminate\Support\Facades\DB;

/**
 * Addresses visitors asked for in vain (D-072): how often, when, from
 * where. A redirect can be made from any of them. Kept for 90 days, at
 * most 10 000 addresses, so a bot cannot fill the database.
 */
final readonly class NotFoundLog
{
    public const int MAX_ROWS = 10_000;

    public const int KEEP_DAYS = 90;

    /** Missing pictures, styles and scripts (a browser's favicon.ico) are noise, not lost pages. */
    private const string ASSET = '/\.(ico|png|jpe?g|gif|svg|webp|avif|css|js|map|woff2?|ttf|eot|json|xml|txt)$/i';

    public function record(string $path, ?string $referer): void
    {
        if (preg_match(self::ASSET, $path) === 1) {
            return;
        }

        $path = mb_substr($path, 0, 512);
        // Without what follows the question mark: a search or a token of somebody else's site is no business of ours.
        $referer = $referer === null ? null : mb_substr(explode('?', explode('#', $referer)[0])[0], 0, 512);
        $now = now()->toDateTimeString();
        $updated = DB::table('not_found_log')->where('path', $path)->update([
            'hits' => DB::raw('hits + 1'),
            'last_seen_at' => $now,
            'referer' => $referer ?? DB::raw('referer'),
        ]);

        if ($updated === 0) {
            // Full, mostly of robots' tries: the oldest ones seen once make room.
            if (DB::table('not_found_log')->count() >= self::MAX_ROWS) {
                DB::table('not_found_log')->where('hits', 1)->orderBy('last_seen_at')->limit(self::MAX_ROWS / 10)->delete();
            }

            DB::table('not_found_log')->insertOrIgnore(['path' => $path, 'hits' => 1, 'referer' => $referer, 'first_seen_at' => $now, 'last_seen_at' => $now]);
        }
    }

    public function prune(): void
    {
        DB::table('not_found_log')->where('last_seen_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }

    public function forget(string $path): void
    {
        DB::table('not_found_log')->where('path', $path)->delete();
    }
}
