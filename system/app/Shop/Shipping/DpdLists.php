<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Shop\Jobs\DownloadPoints;
use Generator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * DPD publishes the points of a country in one file. Of six countries that is
 * 11 to 46 MB (D-158): those come only when somebody asks for them, in the
 * background, and stay until they are removed. They come from the repository of
 * Straqe on GitHub, where the needed part of each is laid out every night
 * (scripts/github/pickup-points.php, D-162), under 1 MB on the way. When that
 * cannot be had or has grown old, DPD itself is asked: its file is read point
 * by point, so its size does not matter for the memory.
 */
final readonly class DpdLists
{
    /** Too large to be fetched while a customer waits. */
    public const array LARGE = ['CZ', 'DE', 'ES', 'FR', 'IT', 'PL'];

    private const string SETTING = 'shop.dpd_lists';

    private const string URL = 'https://pickup.dpd.cz/api/get-all?country=%d';

    /** An older list from GitHub is not trusted any more: the nightly work there must have stopped. */
    private const int DAYS = 7;

    /** Three times the largest one. */
    private const int MAX_BYTES = 10 * 1024 * 1024;

    /** As DPD numbers them (ISO 3166-1). */
    private const array NUMBERS = [
        'AT' => 40, 'BE' => 56, 'BG' => 100, 'CZ' => 203, 'DE' => 276, 'EE' => 233, 'ES' => 724, 'FR' => 250, 'GR' => 300, 'HR' => 191, 'HU' => 348,
        'IT' => 380, 'LT' => 440, 'LU' => 442, 'LV' => 428, 'NL' => 528, 'PL' => 616, 'PT' => 620, 'RO' => 642, 'SI' => 705, 'SK' => 703,
    ];

    /** What stands between two points. No text can hold it: a quote in one is escaped. */
    private const string BETWEEN = '},{"id":"';

    public function __construct(private Settings $settings) {}

    public static function define(Settings $settings): void
    {
        $settings->define(self::SETTING, []);
    }

    /** @return list<string> the large countries somebody asked for */
    public function wanted(): array
    {
        return array_values(array_intersect(self::LARGE, Value::strings($this->settings->get(self::SETTING))));
    }

    public function add(string $country): void
    {
        $this->settings->set([self::SETTING => array_values(array_unique([...$this->wanted(), $country]))]);
        $this->queue($country);
    }

    public function remove(string $country): void
    {
        $this->settings->set([self::SETTING => array_values(array_diff($this->wanted(), [$country]))]);
        Cache::forget($this->problemKey($country));
    }

    public function queue(string $country): void
    {
        Cache::forget($this->problemKey($country));
        DownloadPoints::dispatch($country);
    }

    /** Why the last download did not succeed. */
    public function problem(string $country): ?string
    {
        $problem = Cache::get($this->problemKey($country));

        return is_string($problem) ? $problem : null;
    }

    public function failed(string $country, string $problem): void
    {
        Cache::put($this->problemKey($country), Str::limit($problem, 200), now()->addDays(30));
    }

    /**
     * @param  string  $folder  where the file may lie while it is read
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: float|null, 5: float|null}> name, zip, city, address, and where it is, by id
     *
     * @throws PickupPointException
     */
    public function points(string $country, string $folder): array
    {
        return (in_array($country, self::LARGE, true) ? $this->prepared($country) : null) ?? $this->fromDpd($country, $folder);
    }

    /**
     * The list laid out on GitHub.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: float|null, 5: float|null}>|null null when it is no use
     */
    private function prepared(string $country): ?array
    {
        try {
            $response = Http::connectTimeout(5)->timeout(30)->withOptions(['allow_redirects' => false])->withHeaders(['Accept-Encoding' => 'gzip'])
                ->get(sprintf(config()->string('cms.pickup_lists_url'), strtolower($country)));
            $list = $response->successful() && strlen($response->body()) <= self::MAX_BYTES ? $response->json() : null;
        } catch (Throwable) {
            return null;
        }

        if (! is_array($list) || ($list['country'] ?? null) !== $country || ! is_array($list['points'] ?? null) || count($list['points']) !== ($list['count'] ?? null)
            || (int) strtotime(is_string($list['made'] ?? null) ? $list['made'] : '') < time() - self::DAYS * 86400) {
            return null;
        }

        $points = [];

        foreach ($list['points'] as $id => $point) {
            if (! is_array($point) || count($point) !== 6 || array_any(array_slice($point, 0, 4), fn (mixed $text): bool => ! is_string($text)) || array_any(array_slice($point, 4), fn (mixed $place): bool => $place !== null && ! is_int($place) && ! is_float($place))) {
                return null;
            }

            $points[(string) $id] = [Value::string($point[0]), Value::string($point[1]), Value::string($point[2]), Value::string($point[3]), $point[4] === null ? null : Value::float($point[4]), $point[5] === null ? null : Value::float($point[5])];
        }

        return $points === [] ? null : $points;
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: float|null, 5: float|null}>
     *
     * @throws PickupPointException
     */
    private function fromDpd(string $country, string $folder): array
    {
        File::ensureDirectoryExists($folder);
        $file = $folder.'/dpd-'.strtolower($country).'-'.bin2hex(random_bytes(4)).'.part';

        try {
            $response = Http::connectTimeout(5)->timeout(in_array($country, self::LARGE, true) ? 45 : 25)
                ->withOptions(['allow_redirects' => false, 'sink' => $file])->get(sprintf(self::URL, self::NUMBERS[$country] ?? 0));

            if (! $response->successful()) {
                throw new PickupPointException("dpd: HTTP {$response->status()}");
            }

            $points = [];

            foreach ($this->rows($file) as $row) {
                if (is_string($row['id'] ?? null) && ($row['pickup_allowed'] ?? 0) === 1) {
                    $points[$row['id']] = [
                        $this->text($row, 'company'), $this->text($row, 'postcode'), $this->calm($this->text($row, 'city')), trim($this->calm($this->text($row, 'street')).' '.$this->text($row, 'house_number')),
                        is_numeric($row['latitude'] ?? null) ? (float) $row['latitude'] : null, is_numeric($row['longitude'] ?? null) ? (float) $row['longitude'] : null,
                    ];
                }
            }

            return $points;
        } catch (PickupPointException $error) {
            throw $error;
        } catch (Throwable $error) {
            throw new PickupPointException('dpd: '.class_basename($error), previous: $error);
        } finally {
            File::delete($file);
        }
    }

    /**
     * One point at a time: {"status":"ok","count":2,"data":{"items":[{"id":"…"},{"id":"…"}]}}
     *
     * @return Generator<int, array<mixed>>
     *
     * @throws PickupPointException when it is not whole
     */
    private function rows(string $file): Generator
    {
        $handle = fopen($file, 'r');
        $expected = $read = 0;

        try {
            while ($handle !== false && ($part = stream_get_line($handle, 1 << 20, self::BETWEEN)) !== false) {
                if ($read === 0) {
                    $start = strpos($part, '[{"id":"');
                    $expected = preg_match('/"count":(\d+)/', $part, $match) === 1 ? (int) $match[1] : 0;
                    $part = $start === false ? '' : substr($part, $start + 8);
                }

                $row = json_decode('{"id":"'.preg_replace('/\}\s*\]\s*\}\s*\}\s*$/', '', $part).'}', true);
                $read++;

                if (is_array($row)) {
                    yield $row;
                }
            }
        } finally {
            if ($handle !== false) {
                fclose($handle);
            }
        }

        // Cut off on the way, or it does not look like this any more.
        if ($read !== $expected) {
            throw new PickupPointException("dpd: {$read}/{$expected}");
        }
    }

    /** @param array<mixed> $row */
    private function text(array $row, string $key): string
    {
        return is_scalar($row[$key] ?? null) ? trim((string) $row[$key]) : '';
    }

    /** "FEHÉRGYARMAT" is not shouted at the customer. */
    private function calm(string $text): string
    {
        return $text === mb_strtoupper($text) ? mb_convert_case($text, MB_CASE_TITLE) : $text;
    }

    private function problemKey(string $country): string
    {
        return "shop.dpd-list.{$country}.problem";
    }
}
