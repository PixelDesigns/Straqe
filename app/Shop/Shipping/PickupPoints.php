<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use App\Core\Settings\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The pickup points of Foxpost, GLS and Packeta (M15.7). The customer picks
 * one on the carrier's own map; the server checks it: Foxpost and GLS publish
 * every point (kept here for a day), Packeta answers a question about one.
 */
final readonly class PickupPoints
{
    public const array CARRIERS = ['foxpost', 'gls', 'packeta'];

    /** Where each delivers to pickup points. */
    public const array COUNTRIES = [
        'foxpost' => ['HU'],
        'gls' => ['AT', 'BE', 'BG', 'CZ', 'DE', 'DK', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IT', 'LU', 'NL', 'PL', 'PT', 'RO', 'SI', 'SK'],
        'packeta' => ['AT', 'BG', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IT', 'LT', 'LU', 'LV', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'],
    ];

    private const string FOXPOST = 'https://cdn.foxpost.hu/foxplus.json';

    private const string GLS = 'https://map.gls-hungary.com/data/deliveryPoints/%s.json';

    private const string PACKETA = 'https://widget.packeta.com/v6/pps/api/widget/v1/validate';

    private const int KEPT_HOURS = 24;

    public function __construct(private Settings $settings) {}

    public static function define(Settings $settings): void
    {
        // The Packeta API key is public by nature (the map in the browser needs it); its password is never asked for.
        $settings->define('shop.packeta', ['key' => '', 'sender' => '']);
    }

    /** @return array{key: string, sender: string} */
    public function packeta(): array
    {
        $saved = (array) $this->settings->get('shop.packeta');

        return ['key' => is_string($saved['key'] ?? null) ? $saved['key'] : '', 'sender' => is_string($saved['sender'] ?? null) ? $saved['sender'] : ''];
    }

    /** Can a customer choose from its points now? */
    public function isReady(string $carrier): bool
    {
        return $carrier !== 'packeta' || preg_match('/^[a-z0-9]{16}$/i', $this->packeta()['key']) === 1;
    }

    /**
     * The point as the carrier has it; null when there is no such point, or
     * it may not be chosen (full, out of order).
     *
     * @throws PickupPointException when the carrier cannot be asked
     */
    public function find(string $carrier, string $id, string $country): ?PickupPoint
    {
        if (! in_array($country, self::COUNTRIES[$carrier] ?? [], true) || preg_match('/^[A-Za-z0-9-]{1,40}$/', $id) !== 1) {
            return null;
        }

        if ($carrier === 'packeta') {
            return $this->packetaPoint($id, $country);
        }

        $point = $this->list($carrier, $country)[$id] ?? null;

        return $point === null ? null : new PickupPoint($carrier, $id, $point[0], $point[1], $point[2], $point[3], $country);
    }

    /** Every night, so a checkout does not have to wait for it. */
    public function refreshAll(): void
    {
        foreach (glob($this->folder().'/*.json') ?: [] as $file) {
            if (filemtime($file) < time() - 3600) {
                [$carrier, $country] = explode('-', basename($file, '.json'), 2);

                try {
                    $this->download($carrier, strtoupper($country));
                } catch (PickupPointException) {
                    // The old list stays until the next night.
                }
            }
        }
    }

    /**
     * @return array<string, array{string, string, string, string}> name, zip, city, address by id
     *
     * @throws PickupPointException
     */
    private function list(string $carrier, string $country): array
    {
        $file = $this->file($carrier, $country);

        if (! is_file($file) || filemtime($file) < time() - self::KEPT_HOURS * 3600) {
            try {
                $this->download($carrier, $country);
            } catch (PickupPointException $error) {
                // An older list is better than none.
                if (! is_file($file)) {
                    throw $error;
                }
            }
        }

        /** @var array<string, array{string, string, string, string}> written by download() */
        return (array) json_decode((string) file_get_contents($file), true);
    }

    /** @throws PickupPointException */
    private function download(string $carrier, string $country): void
    {
        try {
            $response = Http::connectTimeout(5)->timeout(25)->withOptions(['allow_redirects' => false])
                ->get($carrier === 'foxpost' ? self::FOXPOST : sprintf(self::GLS, strtolower($country)));
            $data = $response->successful() ? $response->json() : null;
        } catch (Throwable $error) {
            throw new PickupPointException("{$carrier}: ".class_basename($error), previous: $error);
        }

        if (! is_array($data)) {
            throw new PickupPointException("{$carrier}: HTTP {$response->status()}");
        }

        $points = [];

        foreach ((array) ($carrier === 'foxpost' ? $data : ($data['items'] ?? [])) as $row) {
            if (! is_array($row)) {
                continue;
            }

            if ($carrier === 'foxpost' && is_string($row['operator_id'] ?? null)) {
                $points[$row['operator_id']] = [(string) ($row['name'] ?? ''), (string) ($row['zip'] ?? ''), (string) ($row['city'] ?? ''), (string) ($row['street'] ?? '')];
            } elseif ($carrier === 'gls' && is_string($row['id'] ?? null) && ($row['lockerSaturation'] ?? null) !== 'outOfOrder') {
                $contact = (array) ($row['contact'] ?? []);
                $points[$row['id']] = [(string) ($row['name'] ?? ''), (string) ($contact['postalCode'] ?? ''), (string) ($contact['city'] ?? ''), (string) ($contact['address'] ?? '')];
            }
        }

        if ($points === []) {
            throw new PickupPointException("{$carrier}: empty");
        }

        File::ensureDirectoryExists($this->folder());
        $file = $this->file($carrier, $country);
        // Written beside it, then moved: a checkout never reads half of it.
        file_put_contents("{$file}.tmp", (string) json_encode($points, JSON_UNESCAPED_UNICODE), LOCK_EX);
        rename("{$file}.tmp", $file);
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
