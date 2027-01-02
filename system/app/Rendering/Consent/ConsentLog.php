<?php

declare(strict_types=1);

namespace App\Rendering\Consent;

use App\Content\Locales;
use App\Core\System\Csv;
use App\Core\System\Value;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The proof of the consents (GDPR 7. (1), D-202): when, to which text and to
 * what. Without a name or an IP address. Who agreed to something has a random
 * number in their own consent cookie, and can show with it which line is
 * theirs; who refused gets none.
 */
final readonly class ConsentLog
{
    public const int KEPT_MONTHS = 24;

    public function __construct(private Tracking $tracking, private CookieList $list, private Locales $locales) {}

    /** @param list<string> $categories what the banner asked for */
    public function record(bool $statistics, bool $marketing, ?string $id, ?string $before, array $categories): void
    {
        $agreed = $statistics || $marketing;

        DB::table('consent_log')->insert([
            'consent_id' => $agreed ? $id : $before,
            'previous_id' => $agreed ? $before : null,
            'event' => match (true) {
                $agreed && ($statistics || ! in_array('statistics', $categories, true)) && ($marketing || ! in_array('marketing', $categories, true)) => 'all',
                $agreed => 'some',
                $before !== null => 'withdrawn',
                default => 'refused',
            },
            'statistics' => $statistics,
            'marketing' => $marketing,
            'text_id' => $this->text($categories),
            'created_at' => now(),
        ]);
    }

    /**
     * What the visitor read: kept once, as long as it is the same.
     *
     * @param  list<string>  $categories
     */
    private function text(array $categories): string
    {
        sort($categories);
        $shown = [
            'language' => $this->locales->current(),
            'version' => $this->tracking->version(),
            ...$this->tracking->texts(),
            'categories' => json_encode(array_map(fn (string $category): string => __("public.consent_{$category}").': '.__("public.consent_{$category}_help"), $categories), JSON_UNESCAPED_UNICODE),
            'listed' => json_encode(array_map(fn (array $rows): array => array_column($rows, 'name'), $this->list->forBanner()), JSON_UNESCAPED_UNICODE),
        ];
        $id = hash('sha256', (string) json_encode($shown));
        DB::table('consent_texts')->insertOrIgnore(['id' => $id, ...$shown, 'created_at' => now()]);

        return $id;
    }

    /** @return array<string, int> how many of each, since then */
    public function counts(CarbonInterface $since): array
    {
        $counts = DB::table('consent_log')->where('created_at', '>=', $since)->groupBy('event')->selectRaw('event, count(*) as count')->pluck('count', 'event');

        return array_map(fn (string $event): int => Value::int($counts[$event] ?? 0), ['all' => 'all', 'some' => 'some', 'refused' => 'refused', 'withdrawn' => 'withdrawn']);
    }

    /** Every line with the words that stood there, for an authority or a visitor who asks. */
    public function csv(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            // Excel only knows UTF-8 by this mark.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, Value::strings(__('disclosures.log')), ';', '"', '');
            $texts = [];

            foreach (DB::table('consent_log')->orderBy('id')->lazyById(1000) as $row) {
                $text = $texts[Value::string($row->text_id)] ??= (array) DB::table('consent_texts')->find(Value::string($row->text_id));
                fputcsv($out, array_map(self::cell(...), [
                    $row->created_at, $row->consent_id, $row->previous_id, __('disclosures.events.'.Value::string($row->event)), $row->statistics, $row->marketing,
                    $text['language'] ?? '', $text['version'] ?? '', $text['title'] ?? '', $text['text'] ?? '',
                    implode(' | ', Value::strings(json_decode(Value::string($text['categories'] ?? ''), true))),
                    implode(' | ', array_merge(...array_map(Value::strings(...), Value::list(json_decode(Value::string($text['listed'] ?? ''), true))))),
                ]), ';', '"', '');
            }

            fclose($out);
        }, 'hozzajarulasok.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    public function prune(): void
    {
        DB::table('consent_log')->where('created_at', '<', now()->subMonths(self::KEPT_MONTHS))->delete();
        DB::table('consent_texts')->where('created_at', '<', now()->subMonths(self::KEPT_MONTHS))->whereNotExists(fn (QueryBuilder $log) => $log->from('consent_log')->whereColumn('text_id', 'consent_texts.id'))->delete();
    }

    /** A text that begins like a formula is not one (the words of the banner are the site's own, a table program would still run them). */
    private static function cell(mixed $value): string
    {
        $text = is_scalar($value) ? (string) $value : '';

        return Csv::safe($text);
    }
}
