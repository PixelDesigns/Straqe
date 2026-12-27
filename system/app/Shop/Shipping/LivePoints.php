<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The points of DHL and UPS: they publish no list, they answer what is near a
 * place. An answer is kept for a few hours: the point a customer chose is
 * checked against it, and the daily limit of the free DHL key lasts longer.
 */
final readonly class LivePoints
{
    private const int KEPT_SECONDS = 4 * 3600;

    private const int MOST = 25;

    public function __construct(private CourierSettings $settings, private UpsClient $ups) {}

    public function isReady(string $carrier): bool
    {
        return $carrier === 'ups' ? $this->ups->isReady() : $this->settings->secret('dhl_key') !== '';
    }

    /** One that was in an answer lately. */
    public function find(string $carrier, string $id, string $country): ?PickupPoint
    {
        $kept = Cache::get("shop-point:{$carrier}:{$country}:{$id}");

        return is_array($kept) ? PickupPoint::from($kept) : null;
    }

    /**
     * @param  string  $place  a postcode or a town
     * @return list<PickupPoint> the nearest first
     *
     * @throws PickupPointException
     */
    public function near(string $carrier, string $country, string $place): array
    {
        $key = "shop-points:{$carrier}:{$country}:".hash('xxh128', mb_strtolower($place));
        $kept = Cache::get($key);

        if (! is_array($kept)) {
            $isZip = preg_match('/\d/', $place) === 1;

            try {
                $kept = array_map(fn (PickupPoint $point): array => $point->toArray(), $carrier === 'ups' ? $this->ofUps($country, $place, $isZip) : $this->ofDhl($country, $place, $isZip));
            } catch (Throwable $error) {
                throw $error instanceof PickupPointException ? $error : new PickupPointException($carrier.': '.($error instanceof CourierException ? $error->getMessage() : class_basename($error)), previous: $error);
            }

            Cache::put($key, $kept, self::KEPT_SECONDS);

            foreach ($kept as $point) {
                Cache::put("shop-point:{$carrier}:{$country}:{$point['id']}", $point, self::KEPT_SECONDS);
            }
        }

        return array_values(array_filter(array_map(fn (mixed $point): ?PickupPoint => is_array($point) ? PickupPoint::from($point) : null, $kept)));
    }

    /** @return list<PickupPoint> */
    private function ofDhl(string $country, string $place, bool $isZip): array
    {
        $response = Http::acceptJson()->withHeaders(['DHL-API-Key' => $this->settings->secret('dhl_key')])->withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(12)
            ->get('https://api.dhl.com/location-finder/v1/find-by-address', [
                'countryCode' => $country, $isZip ? 'postalCode' : 'addressLocality' => $place,
                // The parcels go by DHL Express.
                'serviceType' => 'express:pick-up', 'radius' => 50_000, 'limit' => self::MOST,
            ]);

        // It says "not found" for a place it does not know.
        if ($response->status() === 404) {
            return [];
        }

        if (! $response->successful() || ! is_array($response->json('locations'))) {
            throw new PickupPointException("dhl: HTTP {$response->status()}");
        }

        $points = [];

        foreach ($response->json('locations') as $row) {
            $id = array_find((array) ($row['location']['ids'] ?? []), fn (mixed $id): bool => is_array($id) && ($id['provider'] ?? null) === 'express')['locationId'] ?? null;
            $address = (array) ($row['place']['address'] ?? []);

            if (is_string($id) && preg_match('/^[A-Za-z0-9-]{1,40}$/', $id) === 1) {
                $points[] = $this->point('dhl', $id, $row['name'] ?? null, $address['postalCode'] ?? null, $address['addressLocality'] ?? null, $address['streetAddress'] ?? null, $country);
            }
        }

        return $points;
    }

    /** @return list<PickupPoint> */
    private function ofUps(string $country, string $place, bool $isZip): array
    {
        $answer = $this->ups->post('locations/v3/search/availabilities/64?Locale=en_US', ['LocatorRequest' => [
            'Request' => ['RequestAction' => 'Locator'],
            'OriginAddress' => ['AddressKeyFormat' => [$isZip ? 'PostcodePrimaryLow' : 'PoliticalDivision2' => $place, 'CountryCode' => $country], 'MaximumListSize' => '1'],
            'Translate' => ['Locale' => 'en_US'],
            'UnitOfMeasurement' => ['Code' => 'KM'],
            'LocationSearchCriteria' => ['AccessPointSearch' => ['AccessPointStatus' => '01'], 'MaximumListSize' => (string) self::MOST, 'SearchRadius' => '50'],
        ]]);
        $points = [];

        foreach (UpsClient::many($answer['LocatorResponse']['SearchResults']['DropLocation'] ?? null) as $row) {
            $id = $row['AccessPointInformation']['PublicAccessPointID'] ?? null;
            $address = (array) ($row['AddressKeyFormat'] ?? []);

            if (is_string($id) && preg_match('/^[A-Za-z0-9]{1,15}$/', $id) === 1) {
                $street = $address['AddressLine'] ?? null;
                $points[] = $this->point('ups', $id, $address['ConsigneeName'] ?? null, $address['PostcodePrimaryLow'] ?? null, $address['PoliticalDivision2'] ?? null, is_array($street) ? ($street[0] ?? null) : $street, $country);
            }
        }

        return $points;
    }

    private function point(string $carrier, string $id, mixed $name, mixed $zip, mixed $city, mixed $address, string $country): PickupPoint
    {
        $text = fn (mixed $value): string => is_string($value) ? mb_substr(trim($value), 0, 150) : '';

        return new PickupPoint($carrier, $id, $text($name), $text($zip), $text($city), $text($address), $country);
    }
}
