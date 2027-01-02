<?php

declare(strict_types=1);

namespace App\Documents;

use App\Core\Http\UserAgent;
use App\Core\Settings\SiteTime;
use App\Core\System\Value;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** How many times the documents were opened, by day: numbers only, nothing about who it was. */
final readonly class Stats
{
    public const string DOWNLOAD = 'download';

    public const string VIEW = 'view';

    /** The daily numbers; the sum of the downloads stays with the document. */
    private const int KEEP_MONTHS = 25;

    public function __construct(private SiteTime $time) {}

    public function hit(string $documentId, string $event, Request $request): void
    {
        // A robot, or the rest of a file asked for in pieces: not one more reader.
        if (! $request->isMethod('GET') || new UserAgent((string) $request->userAgent())->system === '' || preg_match('/^bytes=(?!0-)/', (string) $request->headers->get('Range')) === 1) {
            return;
        }

        DB::statement('insert into document_stats (day, document_id, event, hits) values (?, ?, ?, 1) on duplicate key update hits = hits + 1', [substr($this->time->toInput(now()), 0, 10), $documentId, $event]);

        if ($event === self::DOWNLOAD) {
            DB::table('documents')->where('id', $documentId)->increment('downloads');
        }
    }

    /** @return array{download: int, view: int} of the last days */
    public function recent(string $documentId, int $days = 30): array
    {
        $rows = DB::table('document_stats')->where('document_id', $documentId)->where('day', '>', now()->subDays($days)->format('Y-m-d'))->groupBy('event')->selectRaw('event, sum(hits) as hits')->pluck('hits', 'event');

        return ['download' => Value::int($rows[self::DOWNLOAD] ?? 0), 'view' => Value::int($rows[self::VIEW] ?? 0)];
    }

    public function purge(): void
    {
        DB::table('document_stats')->where('day', '<', now()->subMonths(self::KEEP_MONTHS)->format('Y-m-d'))->delete();
    }
}
