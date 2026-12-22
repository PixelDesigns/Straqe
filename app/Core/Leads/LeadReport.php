<?php

declare(strict_types=1);

namespace App\Core\Leads;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Kereső és mérés → Lead-források: the leads of a period by where they came from. */
final readonly class LeadReport
{
    /**
     * @return array{total: int, forms: int, orders: int, value: int, currency: string|null, channels: list<array{channel: string, forms: int, orders: int, value: int}>, sources: list<array{source: string|null, medium: string|null, campaign: string|null, forms: int, orders: int, value: int}>, landings: list<array{page: string, count: int}>}
     */
    public function summary(CarbonInterface $since): array
    {
        $rows = DB::table('lead_sources')->where('created_at', '>=', $since);
        $sums = fn (Builder $query): Builder => $query->selectRaw("sum(subject_type = 'form') as forms, sum(subject_type = 'order') as orders, coalesce(sum(value), 0) as value");
        $count = fn (object $row): array => ['forms' => (int) data_get($row, 'forms'), 'orders' => (int) data_get($row, 'orders'), 'value' => (int) data_get($row, 'value')];
        $total = $sums((clone $rows))->first();

        return [
            'total' => (int) (clone $rows)->count(),
            'currency' => ($currency = (clone $rows)->whereNotNull('currency')->value('currency')) === null ? null : (string) $currency,
            ...($total === null ? ['forms' => 0, 'orders' => 0, 'value' => 0] : $count($total)),
            'channels' => array_values($sums((clone $rows))->addSelect('channel')->groupBy('channel')->orderByRaw('count(*) desc')->get()
                ->map(fn (object $row): array => ['channel' => (string) data_get($row, 'channel'), ...$count($row)])->all()),
            'sources' => array_values($sums((clone $rows))->addSelect(['source', 'medium', 'campaign'])->groupBy(['source', 'medium', 'campaign'])->orderByRaw('count(*) desc')->limit(50)->get()
                ->map(fn (object $row): array => ['source' => self::text(data_get($row, 'source')), 'medium' => self::text(data_get($row, 'medium')), 'campaign' => self::text(data_get($row, 'campaign')), ...$count($row)])->all()),
            'landings' => array_values((clone $rows)->whereNotNull('landing_page')->selectRaw('landing_page as page, count(*) as count')->groupBy('landing_page')->orderByRaw('count(*) desc')->limit(20)->get()
                ->map(fn (object $row): array => ['page' => (string) data_get($row, 'page'), 'count' => (int) data_get($row, 'count')])->all()),
        ];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** The clicks of Google Ads that became leads, in its offline conversion format. */
    public function googleAds(CarbonInterface $since, string $conversion, string $timezone): StreamedResponse
    {
        return response()->streamDownload(function () use ($since, $conversion, $timezone): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "Parameters:TimeZone={$timezone}\n");
            fwrite($out, "Google Click ID,Conversion Name,Conversion Time,Conversion Value,Conversion Currency\n");

            DB::table('lead_sources')->where('created_at', '>=', $since)->whereNotNull('gclid')->orderBy('id')->chunkById(500, function ($rows) use ($out, $conversion, $timezone): void {
                foreach ($rows as $row) {
                    $at = CarbonImmutable::parse((string) $row->created_at, 'UTC')->setTimezone($timezone)->format('Y-m-d H:i:s');
                    $value = $row->value === null ? '' : number_format((int) $row->value / 10000, 2, '.', '');
                    fputcsv($out, [(string) $row->gclid, $conversion, $at, $value, $row->value === null ? '' : (string) $row->currency], ',', '"', '');
                }
            });

            fclose($out);
        }, 'google-ads-konverziok-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
