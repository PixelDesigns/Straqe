<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Shop\Shipping\Couriers\ExpressOne;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

/**
 * The pickup points of the carriers (M15.7, D-155). For Foxpost, GLS and
 * Packeta the customer picks one on the carrier's own map, for the others in
 * our own search, which this server answers. Either way the server checks it:
 * Foxpost, GLS, the Hungarian Post, DPD and Express One list every point (kept
 * here for a day), Packeta answers a question about one, DHL and UPS what is near.
 */
final readonly class PickupPoints
{
    public const array CARRIERS = ['foxpost', 'gls', 'packeta', 'mpl', 'dpd', 'dhl', 'ups', 'expressone'];

    public const array NAMES = ['foxpost' => 'Foxpost', 'gls' => 'GLS', 'packeta' => 'Packeta', 'mpl' => 'Magyar Posta (MPL)', 'dpd' => 'DPD', 'dhl' => 'DHL', 'ups' => 'UPS', 'expressone' => 'Express One'];

    /** Chosen in our own search: nothing is loaded from the carrier into the customer's browser. */
    public const array SEARCHED = ['mpl', 'dpd', 'dhl', 'ups', 'expressone'];

    /** They take no money at a point (DPD says so of each of its points, DHL Express never does). */
    public const array WITHOUT_COD = ['dpd', 'dhl'];

    /** Where each delivers to pickup points. */
    public const array COUNTRIES = [
        'foxpost' => ['HU'],
        'gls' => ['AT', 'BE', 'BG', 'CZ', 'DE', 'DK', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IT', 'LU', 'NL', 'PL', 'PT', 'RO', 'SI', 'SK'],
        'packeta' => ['AT', 'BG', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IT', 'LT', 'LU', 'LV', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'],
        'mpl' => ['HU'],
        // The larger ones only on request: DpdLists.
        'dpd' => ['AT', 'BE', 'BG', 'EE', 'GR', 'HR', 'HU', 'LT', 'LU', 'LV', 'NL', 'PT', 'RO', 'SI', 'SK'],
        // Within the EU: anywhere else a parcel needs customs papers.
        'dhl' => self::EU,
        'ups' => self::EU,
        'expressone' => ['HU'],
    ];

    private const array EU = ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'];

    private const string MPL = 'https://httpmegosztas.posta.hu/PartnerExtra/Out/PostInfo2.xml';

    private const string ID = '/^[A-Za-z0-9_-]{1,40}$/';

    /** The networks Express One delivers to; anything else in its list is not for customers. */
    private const array EXPRESS_ONE = ['alzabox', 'exobox', 'omv', 'packeta'];

    /** So many are shown for a search. */
    private const int SHOWN = 25;

    private const string FOXPOST = 'https://cdn.foxpost.hu/foxplus.json';

    private const string GLS = 'https://map.gls-hungary.com/data/deliveryPoints/%s.json';

    private const string PACKETA = 'https://widget.packeta.com/v6/pps/api/widget/v1/validate';

    private const int KEPT_HOURS = 24;

    public function __construct(private Settings $settings, private LivePoints $live, private DpdLists $dpd, private ExpressOne $expressOne) {}

    public static function define(Settings $settings): void
    {
        // The Packeta API key is public by nature (the map in the browser needs it); its password is never asked for.
        $settings->define('shop.packeta', ['key' => '', 'sender' => '']);
        DpdLists::define($settings);
    }

    /** @return array{key: string, sender: string} */
    public function packeta(): array
    {
        $saved = (array) $this->settings->get('shop.packeta');

        return ['key' => is_string($saved['key'] ?? null) ? $saved['key'] : '', 'sender' => is_string($saved['sender'] ?? null) ? $saved['sender'] : ''];
    }

    /** @return list<string> where a customer can choose from its points now */
    public function countries(string $carrier): array
    {
        return [
            ...self::COUNTRIES[$carrier] ?? [],
            ...($carrier === 'dpd' ? array_values(array_filter($this->dpd->wanted(), fn (string $country): bool => is_file($this->file('dpd', $country)))) : []),
        ];
    }

    /**
     * The large lists of DPD, for the admin.
     *
     * @return list<array{code: string, state: string, date: string|null, problem: string|null}>
     */
    public function large(): array
    {
        return array_map(function (string $country): array {
            $file = $this->file('dpd', $country);
            $isWanted = in_array($country, $this->dpd->wanted(), true);
            $problem = $isWanted ? $this->dpd->problem($country) : null;

            return [
                'code' => $country,
                'state' => match (true) {
                    ! $isWanted => 'off',
                    is_file($file) => 'ready',
                    $problem !== null => 'failed',
                    default => 'waiting',
                },
                'date' => $isWanted && is_file($file) ? date(DATE_ATOM, (int) filemtime($file)) : null,
                'problem' => $problem,
            ];
        }, DpdLists::LARGE);
    }

    public function removeLarge(string $country): void
    {
        $this->dpd->remove($country);
        File::delete($this->file('dpd', $country));
    }

    /** Can a customer choose from its points now? */
    public function isReady(string $carrier): bool
    {
        return match ($carrier) {
            'packeta' => preg_match('/^[a-z0-9]{16}$/i', $this->packeta()['key']) === 1,
            'dhl', 'ups' => $this->live->isReady($carrier),
            // Only for those with a contract.
            'expressone' => $this->expressOne->isReady(),
            default => true,
        };
    }

    /**
     * The point as the carrier has it; null when there is no such point, or
     * it may not be chosen (full, out of order).
     *
     * @throws PickupPointException when the carrier cannot be asked
     */
    public function find(string $carrier, string $id, string $country): ?PickupPoint
    {
        if (! in_array($country, $this->countries($carrier), true) || preg_match(self::ID, $id) !== 1) {
            return null;
        }

        if ($carrier === 'packeta') {
            return $this->packetaPoint($id, $country);
        }

        if ($carrier === 'dhl' || $carrier === 'ups') {
            return $this->live->find($carrier, $id, $country);
        }

        $point = $this->list($carrier, $country)[$id] ?? null;

        return $point === null ? null : $this->point($carrier, $id, $point, $country);
    }

    /**
     * What our own search shows for a postcode, a town or a part of an address.
     *
     * @return list<PickupPoint> the nearest first
     *
     * @throws PickupPointException when the carrier cannot be asked
     */
    public function search(string $carrier, string $country, string $text): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (mb_strlen($text) < 2 || mb_strlen($text) > 60 || ! in_array($carrier, self::SEARCHED, true) || ! in_array($country, $this->countries($carrier), true) || ! $this->isReady($carrier)) {
            return [];
        }

        if ($carrier === 'dhl' || $carrier === 'ups') {
            return $this->live->near($carrier, $country, $text);
        }

        $all = $this->list($carrier, $country);
        $found = preg_match('/^[\d\s-]{2,10}$/', $text) === 1 ? $this->around($all, (string) preg_replace('/\D/', '', $text)) : $this->named($all, $text);

        $points = [];

        foreach (array_slice($found, 0, self::SHOWN) as $id) {
            if (isset($all[$id])) {
                $points[] = $this->point($carrier, (string) $id, $all[$id], $country);
            }
        }

        return $points;
    }

    /** @param array{0: string, 1: string, 2: string, 3: string, 4?: float|null, 5?: float|null, 6?: string|null} $point */
    private function point(string $carrier, string $id, array $point, string $country): PickupPoint
    {
        return new PickupPoint($carrier, $id, $point[0], $point[1], $point[2], $point[3], $country);
    }

    /**
     * The points nearest to a postcode: its middle is taken from the points in
     * it, or in the postcodes that begin like it.
     *
     * @param  array<string, array{0: string, 1: string, 2: string, 3: string, 4?: float|null, 5?: float|null, 6?: string|null}>  $all
     * @return list<string|int>
     */
    private function around(array $all, string $zip): array
    {
        for ($length = strlen($zip); $length >= 2; $length--) {
            $start = substr($zip, 0, $length);
            $near = array_filter($all, fn (array $point): bool => str_starts_with((string) preg_replace('/\D/', '', $point[6] ?? $point[1]), $start));

            if ($near === []) {
                continue;
            }

            $placed = array_filter($near, fn (array $point): bool => isset($point[4], $point[5]));

            if ($placed === []) {
                return array_keys($near);
            }

            $lat = array_sum(array_column($placed, 4)) / count($placed);
            $lng = array_sum(array_column($placed, 5)) / count($placed);
            // Flat is good enough for "which is nearer".
            $away = array_map(fn (array $point): float => isset($point[4], $point[5]) ? ($point[4] - $lat) ** 2 + (($point[5] - $lng) * cos(deg2rad($lat))) ** 2 : INF, $all);
            asort($away);

            return array_keys($away);
        }

        return [];
    }

    /**
     * Every word is in its town, address or name; those in a town of that name first.
     *
     * @param  array<string, array{0: string, 1: string, 2: string, 3: string, 4?: float|null, 5?: float|null, 6?: string|null}>  $all
     * @return list<string|int>
     */
    private function named(array $all, string $text): array
    {
        $words = explode(' ', $plain = mb_strtolower(Str::ascii($text)));
        $rank = [];

        foreach ($all as $id => $point) {
            $city = mb_strtolower(Str::ascii($point[2]));
            $where = $city.' '.$point[1].' '.mb_strtolower(Str::ascii($point[3].' '.$point[0]));

            if (array_all($words, fn (string $word): bool => str_contains($where, $word))) {
                $rank[$id] = ($city === $plain ? 0 : (str_starts_with($city, $words[0]) ? 1 : 2)).$point[1].$where;
            }
        }

        asort($rank);

        return array_keys($rank);
    }

    /** Every night, so a checkout does not have to wait for it. */
    public function refreshAll(): void
    {
        array_map($this->dpd->queue(...), $this->dpd->wanted());
        // Of a download that was stopped half-way.
        File::delete(array_filter(glob($this->folder().'/*.part') ?: [], fn (string $file): bool => filemtime($file) < time() - 3600));

        foreach (glob($this->folder().'/*.json') ?: [] as $file) {
            [$carrier, $country] = explode('-', strtoupper(basename($file, '.json')), 2);
            $carrier = strtolower($carrier);

            if (filemtime($file) < time() - 3600 && ! $this->isLarge($carrier, $country)) {
                try {
                    $this->refresh($carrier, $country);
                } catch (PickupPointException) {
                    // The old list stays until the next night.
                }
            }
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4?: float|null, 5?: float|null, 6?: string|null}> name, zip, city, address, and where it is, by id
     *
     * @throws PickupPointException
     */
    private function list(string $carrier, string $country): array
    {
        $file = $this->file($carrier, $country);

        if (! $this->isLarge($carrier, $country) && (! is_file($file) || filemtime($file) < time() - self::KEPT_HOURS * 3600)) {
            try {
                $this->refresh($carrier, $country);
            } catch (PickupPointException $error) {
                // An older list is better than none.
                if (! is_file($file)) {
                    throw $error;
                }
            }
        }

        /** @var array<string, array{0: string, 1: string, 2: string, 3: string, 4?: float|null, 5?: float|null, 6?: string|null}> written by download() */
        return (array) json_decode((string) file_get_contents($file), true);
    }

    private function isLarge(string $carrier, string $country): bool
    {
        return $carrier === 'dpd' && in_array($country, DpdLists::LARGE, true);
    }

    /**
     * Fetches a list again.
     *
     * @throws PickupPointException
     */
    public function refresh(string $carrier, string $country): void
    {
        $points = match ($carrier) {
            'dpd' => $this->dpd->points($country, $this->folder()),
            'expressone' => $this->shops(),
            default => $this->download($carrier, $country),
        };

        if ($points === []) {
            throw new PickupPointException("{$carrier}: empty");
        }

        File::ensureDirectoryExists($this->folder());
        $file = $this->file($carrier, $country);
        // Written beside it, then moved: a checkout never reads half of it.
        file_put_contents("{$file}.tmp", (string) json_encode($points, JSON_UNESCAPED_UNICODE), LOCK_EX);
        rename("{$file}.tmp", $file);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4?: float|null, 5?: float|null, 6?: string|null}>
     *
     * @throws PickupPointException
     */
    private function download(string $carrier, string $country): array
    {
        try {
            $response = Http::connectTimeout(5)->timeout(25)->withOptions(['allow_redirects' => false])
                ->get(match ($carrier) {
                    'foxpost' => self::FOXPOST,
                    'mpl' => self::MPL,
                    default => sprintf(self::GLS, strtolower($country)),
                });
            $data = match (true) {
                ! $response->successful() => null,
                $carrier === 'mpl' => $this->posts($response->body()),
                default => $response->json(),
            };
        } catch (Throwable $error) {
            throw new PickupPointException("{$carrier}: ".class_basename($error), previous: $error);
        }

        if (! is_array($data)) {
            throw new PickupPointException("{$carrier}: HTTP {$response->status()}");
        }

        $points = [];

        foreach (Value::rows($carrier === 'gls' ? $data['items'] ?? null : $data) as $row) {
            if ($carrier === 'foxpost' && is_string($row['operator_id'] ?? null)) {
                $points[$row['operator_id']] = [Value::string($row['name'] ?? ''), Value::string($row['zip'] ?? ''), Value::string($row['city'] ?? ''), Value::string($row['street'] ?? '')];
            } elseif ($carrier === 'gls' && is_string($row['id'] ?? null) && ($row['lockerSaturation'] ?? null) !== 'outOfOrder') {
                $contact = (array) ($row['contact'] ?? []);
                $points[$row['id']] = [Value::string($row['name'] ?? ''), Value::string($contact['postalCode'] ?? ''), Value::string($contact['city'] ?? ''), Value::string($contact['address'] ?? '')];
            } elseif ($carrier === 'mpl' && is_string($row['id'] ?? null)) {
                $points[$row['id']] = [Value::string($row['name']), Value::string($row['zip']), Value::string($row['city']), Value::string($row['address']), is_float($row['lat']) ? $row['lat'] : null, is_float($row['lng']) ? $row['lng'] : null, Value::text($row['area'])];
            }
        }

        return $points;
    }

    /**
     * The points of Express One: AlzaBoxes, Packeta's points, OMV stations and lockers of its own.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: float|null, 5: float|null}>
     *
     * @throws PickupPointException
     */
    private function shops(): array
    {
        try {
            $rows = $this->expressOne->points();
        } catch (CourierException $error) {
            throw new PickupPointException($error->getMessage(), previous: $error);
        }

        $points = [];

        foreach ($rows as $row) {
            $text = fn (string $key): string => is_array($row) && is_scalar($row[$key] ?? null) ? trim((string) $row[$key]) : '';
            $place = fn (string $key): ?float => is_numeric($text($key)) ? (float) $text($key) : null;

            if (preg_match(self::ID, $text('code')) === 1 && in_array($text('provider'), self::EXPRESS_ONE, true)) {
                $points[$text('code')] = [trim(str_replace('()', '', $text('name'))), $text('zip_code'), $text('city'), $text('street'), $place('latitude'), $place('longitude')];
            }
        }

        return $points;
    }

    /**
     * The Post's parcel lockers (CS), PostaPont places (PP) and post offices
     * (PM). The kind is kept in the id: a parcel has to be sent by it.
     *
     * @return list<array{id: string, name: string, zip: string, city: string, address: string, lat: float|null, lng: float|null, area: string|null}>|null
     */
    private function posts(string $xml): ?array
    {
        $document = @simplexml_load_string($xml, options: LIBXML_NONET | LIBXML_COMPACT);

        if ($document === false) {
            return null;
        }

        $points = [];
        // "46,490643"
        $place = fn (SimpleXMLElement $value): ?float => is_numeric($number = str_replace(',', '.', (string) $value)) ? (float) $number : null;

        foreach ($document->post as $post) {
            $kind = (string) $post->ServicePointType;
            $id = (string) $post->ID;

            if (in_array($kind, ['CS', 'PP', 'PM'], true) && ctype_digit($id)) {
                $points[] = [
                    'id' => "{$kind}-{$id}", 'name' => (string) $post->name, 'zip' => (string) $post['zipCode'], 'city' => (string) $post->city,
                    'address' => trim((string) preg_replace('/\s+/u', ' ', "{$post->street->name} {$post->street->type} {$post->street->houseNumber}")),
                    'area' => $this->district((string) $post->name),
                    'lat' => $place($post->gpsData->WGSLat), 'lng' => $place($post->gpsData->WGSLon),
                ];
            }
        }

        return $points;
    }

    /**
     * The lockers in Budapest have a postcode of their own ("1836"): the real
     * one begins with the district, which is in the name ("- XIII. Béke tér").
     */
    private function district(string $name): ?string
    {
        if (preg_match('/ - (X{0,2}(?:IX|IV|V?I{0,3}))\. /', $name, $match) !== 1 || $match[1] === '') {
            return null;
        }

        $number = 0;

        foreach (['X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1] as $sign => $value) {
            $number += match ($sign) {
                'IX', 'IV' => str_ends_with($match[1], $sign) ? $value : 0,
                'X' => $value * substr_count((string) preg_replace('/IX$/', '', $match[1]), 'X'),
                default => $value * substr_count((string) preg_replace('/I[XV]$/', '', $match[1]), $sign),
            };
        }

        return sprintf('1%02d', $number);
    }

    /** @throws PickupPointException */
    private function packetaPoint(string $id, string $country): ?PickupPoint
    {
        if (! $this->isReady('packeta') || preg_match('/^\d{1,10}$/', $id) !== 1) {
            return null;
        }

        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(10)->withOptions(['allow_redirects' => false])->post(self::PACKETA, [
                'apiKey' => $this->packeta()['key'],
                'options' => ['country' => strtolower($country)],
                'point' => ['id' => $id],
            ]);
        } catch (Throwable $error) {
            throw new PickupPointException('packeta: '.class_basename($error), previous: $error);
        }

        if ($response->serverError()) {
            throw new PickupPointException("packeta: HTTP {$response->status()}");
        }

        if ($response->json('isValid') !== true) {
            return null;
        }

        $text = fn (string $key): string => is_string($value = $response->json($key)) ? mb_substr(trim($value), 0, 150) : '';

        return new PickupPoint('packeta', $id, $text('point.name'), $text('point.address.zip'), $text('point.address.city'), $text('point.address.street'), $country);
    }

    private function folder(): string
    {
        return storage_path('app/private/shop-points');
    }

    private function file(string $carrier, string $country): string
    {
        return $this->folder().'/'.$carrier.'-'.strtolower($country).'.json';
    }
}
