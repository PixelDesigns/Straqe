<?php

declare(strict_types=1);

namespace App\Statistics;

use App\Core\Leads\LeadSources;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The site's own statistics (D-202): how many times a page was opened in a
 * day, and where the visitors came from. Only daily sums are kept, never a
 * line of a visit, and nothing that tells one visitor from another: it knows
 * of visits, not of people.
 */
final readonly class Visits
{
    /** Counted only after the statistics consent, for who reads the law the strictest way. */
    public const string CONSENT = 'statistics.consent';

    /** What the French authority advises for statistics of this kind. */
    public const int KEPT_MONTHS = 25;

    private const string TABLE = 'visits';

    /** So that made up addresses can not fill the table. */
    private const int NAMES_A_DAY = 2000;

    private const string OTHER = '…';

    private const array DEVICES = ['phone', 'tablet', 'desktop'];

    public function __construct(private Settings $settings) {}

    public function waitsForConsent(): bool
    {
        return $this->settings->get(self::CONSENT) === true;
    }

    /**
     * @param  array<mixed>  $sent  what the script of the page says: path, arrived, device, and of an arrival the campaign and the site it came from
     */
    public function count(array $sent): void
    {
        $path = self::path($sent['path'] ?? null);

        if ($path === null) {
            return;
        }

        $arrived = ($sent['arrived'] ?? false) === true ? 1 : 0;
        $this->add('total', '', 1, $arrived);
        $this->add('page', $this->hasRoomFor('page', $path) ? $path : self::OTHER, 1, $arrived);

        if ($arrived === 0) {
            return;
        }

        $device = $sent['device'] ?? null;
        $from = LeadSources::classify(array_intersect_key($sent, array_flip(['utm_source', 'utm_medium', 'utm_campaign', 'click', 'referrer'])));
        $source = $from['channel'].':'.($from['source'] ?? '');
        $this->add('source', $this->hasRoomFor('source', $source) ? $source : $from['channel'].':'.self::OTHER, 0, 1);
        $this->add('device', in_array($device, self::DEVICES, true) ? $device : 'desktop', 0, 1);

        if ($from['campaign'] !== null) {
            $this->add('campaign', $this->hasRoomFor('campaign', $from['campaign']) ? $from['campaign'] : self::OTHER, 0, 1);
        }
    }

    /**
     * @return array{totals: array{views: array{int, int}, visits: array{int, int}}, daily: list<array{date: string, views: int, visits: int}>, pages: list<array{name: string, views: int, visits: int}>, sources: list<array{channel: string, source: string, visits: int}>, campaigns: list<array{name: string, visits: int}>, devices: list<array{name: string, visits: int}>}
     */
    public function report(int $days): array
    {
        $today = $this->today();
        $first = $today->subDays($days - 1);
        $daily = DB::table(self::TABLE)->where('kind', 'total')->where('day', '>=', $first->toDateString())->get()->keyBy(fn (object $row): string => substr(Value::string(data_get($row, 'day')), 0, 10));
        $before = DB::table(self::TABLE)->where('kind', 'total')->whereBetween('day', [$first->subDays($days)->toDateString(), $first->subDay()->toDateString()]);
        $named = fn (string $kind, string $by, int $limit): array => $this->top($kind, $first, $by, $limit);

        return [
            'totals' => [
                'views' => [Value::int($daily->sum('views')), (int) (clone $before)->sum('views')],
                'visits' => [Value::int($daily->sum('visits')), (int) (clone $before)->sum('visits')],
            ],
            'daily' => array_map(function (int $ago) use ($today, $daily): array {
                $date = $today->subDays($ago)->toDateString();

                return ['date' => $date, 'views' => Value::int(data_get($daily->get($date), 'views', 0)), 'visits' => Value::int(data_get($daily->get($date), 'visits', 0))];
            }, range($days - 1, 0)),
            'pages' => $named('page', 'views', 30),
            'sources' => array_map(function (array $row): array {
                [$channel, $source] = [...explode(':', $row['name'], 2), ''];

                return ['channel' => $channel, 'source' => $source, 'visits' => $row['visits']];
            }, $named('source', 'visits', 20)),
            'campaigns' => array_map(fn (array $row): array => ['name' => $row['name'], 'visits' => $row['visits']], $named('campaign', 'visits', 10)),
            'devices' => array_map(fn (array $row): array => ['name' => $row['name'], 'visits' => $row['visits']], $named('device', 'visits', 3)),
        ];
    }

    /** @return array{visits: int, pages: list<array{name: string, views: int, visits: int}>} the last days in short, for the dashboard */
    public function brief(int $days): array
    {
        $first = $this->today()->subDays($days - 1);

        return [
            'visits' => (int) DB::table(self::TABLE)->where('kind', 'total')->where('day', '>=', $first->toDateString())->sum('visits'),
            'pages' => $this->top('page', $first, 'views', 3),
        ];
    }

    public function prune(): void
    {
        DB::table(self::TABLE)->where('day', '<', $this->today()->subMonths(self::KEPT_MONTHS)->toDateString())->delete();
    }

    /** @return list<array{name: string, views: int, visits: int}> */
    private function top(string $kind, CarbonImmutable $first, string $by, int $limit): array
    {
        return array_values(DB::table(self::TABLE)->where('kind', $kind)->where('day', '>=', $first->toDateString())
            ->groupBy('name')->selectRaw('name, sum(views) as views, sum(visits) as visits')->orderByDesc($by)->orderBy('name')->limit($limit)->get()
            ->map(fn (object $row): array => ['name' => Value::string(data_get($row, 'name')), 'views' => Value::int(data_get($row, 'views')), 'visits' => Value::int(data_get($row, 'visits'))])->all());
    }

    /** The address without what stands after "?", and without a secret: a long word of letters and numbers opens something. */
    private static function path(mixed $path): ?string
    {
        if (! is_string($path) || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        $path = rawurldecode(strtok($path, '?#') ?: '/');
        $path = (string) preg_replace('#(?<=/)[A-Za-z0-9]{24,}(?=/|$)#', self::OTHER, $path);

        return mb_check_encoding($path, 'UTF-8') && preg_match('/[\x00-\x1f]/', $path) !== 1 ? mb_substr($path === '/' ? $path : rtrim($path, '/'), 0, 190) : null;
    }

    /** The names come from outside: a day keeps only so many of each kind. */
    private function hasRoomFor(string $kind, string $name): bool
    {
        $today = DB::table(self::TABLE)->where('day', $this->today()->toDateString())->where('kind', $kind);

        return (clone $today)->where('name', mb_substr($name, 0, 190))->exists() || $today->count() < self::NAMES_A_DAY;
    }

    private function add(string $kind, string $name, int $views, int $visits): void
    {
        DB::table(self::TABLE)->upsert(
            [['day' => $this->today()->toDateString(), 'kind' => $kind, 'name' => mb_substr($name, 0, 190), 'views' => $views, 'visits' => $visits]],
            ['day', 'kind', 'name'],
            ['views' => DB::raw('views + values(views)'), 'visits' => DB::raw('visits + values(visits)')],
        );
    }

    /** A day begins when it does for the site. */
    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->settings->string('site.timezone') ?: 'Europe/Budapest')->startOfDay();
    }
}
