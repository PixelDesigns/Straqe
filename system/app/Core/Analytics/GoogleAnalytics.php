<?php

declare(strict_types=1);

namespace App\Core\Analytics;

use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The visits of the site from Google Analytics 4 (D-096): a service
 * account signs in with a signed JWT (openssl), then one batch request
 * fetches everything the dashboard shows. Kept for an hour.
 */
final readonly class GoogleAnalytics
{
    public const array PERIODS = [7, 28, 90];

    private const string SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    private const string API = 'https://analyticsdata.googleapis.com/v1beta/properties/';

    public function __construct(private Settings $settings) {}

    public function propertyId(): string
    {
        $id = trim($this->settings->string('analytics.property_id'));

        return preg_match('/^\d{5,15}$/', $id) === 1 ? $id : '';
    }

    /** @return array{client_email: string, private_key: string, token_uri: string}|null */
    public function credentials(): ?array
    {
        return self::parse($this->settings->string('analytics.credentials'));
    }

    /** @return array{client_email: string, private_key: string, token_uri: string}|null a service account's JSON key, or nothing usable */
    public static function parse(string $json): ?array
    {
        $key = json_decode($json, true);

        if (! is_array($key) || ($key['type'] ?? null) !== 'service_account' || ! is_string($key['client_email'] ?? null) || ! is_string($key['private_key'] ?? null)) {
            return null;
        }

        // Not the file's own "token_uri": the signed request goes to Google and nowhere else.
        return ['client_email' => $key['client_email'], 'private_key' => $key['private_key'], 'token_uri' => 'https://oauth2.googleapis.com/token'];
    }

    public function configured(): bool
    {
        return $this->propertyId() !== '' && $this->credentials() !== null;
    }

    /**
     * Everything the dashboard shows for the last $days days (today too),
     * with the same length before it for comparison.
     *
     * @return array{days: int, totals: array<string, array{0: int, 1: int}>, daily: list<array{date: string, users: int, views: int}>, pages: list<array{path: string, views: int}>, sources: list<array{name: string, sessions: int}>, devices: list<array{name: string, users: int}>, fetched_at: string}
     *
     * @throws AnalyticsException
     */
    public function report(int $days, bool $fresh = false): array
    {
        $days = in_array($days, self::PERIODS, true) ? $days : 28;
        $key = 'analytics:report:'.$this->propertyId().':'.$days;

        if ($fresh) {
            Cache::forget($key);
        }

        /** @var array{days: int, totals: array<string, array{0: int, 1: int}>, daily: list<array{date: string, users: int, views: int}>, pages: list<array{path: string, views: int}>, sources: list<array{name: string, sessions: int}>, devices: list<array{name: string, users: int}>, fetched_at: string} */
        return Cache::remember($key, 3600, fn (): array => $this->fetch($days));
    }

    /**
     * @return array{days: int, totals: array<string, array{0: int, 1: int}>, daily: list<array{date: string, users: int, views: int}>, pages: list<array{path: string, views: int}>, sources: list<array{name: string, sessions: int}>, devices: list<array{name: string, users: int}>, fetched_at: string}
     *
     * @throws AnalyticsException
     */
    private function fetch(int $days): array
    {
        $current = ['startDate' => ($days - 1).'daysAgo', 'endDate' => 'today'];
        $previous = ['startDate' => (2 * $days - 1).'daysAgo', 'endDate' => $days.'daysAgo'];
        $metric = fn (string $name): array => ['name' => $name];
        $byMetric = fn (string $name): array => [['metric' => ['metricName' => $name], 'desc' => true]];

        $reports = $this->post(':batchRunReports', ['requests' => [
            ['dateRanges' => [$current, $previous], 'metrics' => [$metric('activeUsers'), $metric('sessions'), $metric('screenPageViews')]],
            ['dateRanges' => [$current], 'dimensions' => [['name' => 'date']], 'metrics' => [$metric('activeUsers'), $metric('screenPageViews')], 'orderBys' => [['dimension' => ['dimensionName' => 'date']]]],
            ['dateRanges' => [$current], 'dimensions' => [['name' => 'pagePath']], 'metrics' => [$metric('screenPageViews')], 'orderBys' => $byMetric('screenPageViews'), 'limit' => 10],
            ['dateRanges' => [$current], 'dimensions' => [['name' => 'sessionDefaultChannelGroup']], 'metrics' => [$metric('sessions')], 'orderBys' => $byMetric('sessions'), 'limit' => 8],
            ['dateRanges' => [$current], 'dimensions' => [['name' => 'deviceCategory']], 'metrics' => [$metric('activeUsers')], 'orderBys' => $byMetric('activeUsers')],
        ]])['reports'] ?? [];

        $rows = fn (int $index): array => Value::rows(data_get($reports, [$index, 'rows']));
        $dimension = fn (array $row, int $at = 0): string => Value::string(data_get($row, ['dimensionValues', $at, 'value']));
        $value = fn (array $row, int $at = 0): int => Value::int(data_get($row, ['metricValues', $at, 'value']));

        // Two date ranges without other dimensions: GA adds "date_range_0/1".
        $totals = ['users' => [0, 0], 'sessions' => [0, 0], 'views' => [0, 0]];

        foreach ($rows(0) as $row) {
            $range = $dimension($row) === 'date_range_1' ? 1 : 0;
            $totals['users'][$range] = $value($row, 0);
            $totals['sessions'][$range] = $value($row, 1);
            $totals['views'][$range] = $value($row, 2);
        }

        // Every day of the period, also the ones without visits.
        $byDate = [];

        foreach ($rows(1) as $row) {
            $byDate[$dimension($row)] = ['users' => $value($row, 0), 'views' => $value($row, 1)];
        }

        $daily = [];

        for ($day = $days - 1; $day >= 0; $day--) {
            $date = Carbon::now()->subDays($day);
            $found = $byDate[$date->format('Ymd')] ?? ['users' => 0, 'views' => 0];
            $daily[] = ['date' => $date->format('Y-m-d'), ...$found];
        }

        return [
            'days' => $days,
            'totals' => $totals,
            'daily' => $daily,
            'pages' => array_map(fn (array $row): array => ['path' => $dimension($row), 'views' => $value($row)], $rows(2)),
            'sources' => array_map(fn (array $row): array => ['name' => $dimension($row), 'sessions' => $value($row)], $rows(3)),
            'devices' => array_map(fn (array $row): array => ['name' => $dimension($row), 'users' => $value($row)], $rows(4)),
            'fetched_at' => now()->toIso8601String(),
        ];
    }

    /** After a change of the settings nothing old may show. */
    public function forget(): void
    {
        foreach (self::PERIODS as $days) {
            Cache::forget('analytics:report:'.$this->propertyId().':'.$days);
        }

        $credentials = $this->credentials();

        if ($credentials !== null) {
            Cache::forget('analytics:token:'.md5($credentials['client_email']));
        }
    }

    /**
     * Whether the key and the property work: the smallest possible report.
     *
     * @throws AnalyticsException
     */
    public function check(): void
    {
        $this->post(':runReport', ['dateRanges' => [['startDate' => 'yesterday', 'endDate' => 'today']], 'metrics' => [['name' => 'activeUsers']]]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws AnalyticsException
     */
    private function post(string $method, array $body): array
    {
        if (! $this->configured()) {
            throw new AnalyticsException((string) __('core.analytics.not_configured'));
        }

        try {
            $response = Http::withToken($this->token())->acceptJson()->timeout(20)->post(self::API.$this->propertyId().$method, $body);
        } catch (ConnectionException) {
            throw new AnalyticsException((string) __('core.analytics.unreachable'));
        }

        if ($response->status() === 403) {
            throw new AnalyticsException((string) __('core.analytics.forbidden', ['email' => $this->credentials()['client_email'] ?? '']));
        }

        if ($response->failed()) {
            throw new AnalyticsException((string) __('core.analytics.failed', ['message' => Value::string($response->json('error.message') ?? $response->status())]));
        }

        return Value::map($response->json());
    }

    /** An access token for an hour, from a JWT signed with the service account's key. */
    private function token(): string
    {
        $credentials = $this->credentials() ?? throw new AnalyticsException((string) __('core.analytics.not_configured'));

        /** @var string */
        return Cache::remember('analytics:token:'.md5($credentials['client_email']), 3000, function () use ($credentials): string {
            $now = time();
            $encode = fn (array $part): string => rtrim(strtr(base64_encode((string) json_encode($part)), '+/', '-_'), '=');
            $unsigned = $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => $credentials['token_uri'],
                'iat' => $now,
                'exp' => $now + 3600,
            ]);
            $key = openssl_pkey_get_private($credentials['private_key']);

            if ($key === false || ! openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
                throw new AnalyticsException((string) __('core.analytics.bad_key'));
            }

            try {
                $response = Http::asForm()->timeout(15)->post($credentials['token_uri'], [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $unsigned.'.'.rtrim(strtr(base64_encode(Value::string($signature)), '+/', '-_'), '='),
                ]);
            } catch (ConnectionException) {
                throw new AnalyticsException((string) __('core.analytics.unreachable'));
            }

            $token = $response->json('access_token');

            if (! is_string($token)) {
                throw new AnalyticsException((string) __('core.analytics.bad_key'));
            }

            return $token;
        });
    }
}
