<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use App\Core\System\Value;
use App\Shop\Orders\Order;
use App\Shop\ShopSettings;

/**
 * Where the parcel of an order can be followed: a link typed by the shop, or
 * the carrier's own page with the number in it.
 */
final readonly class Tracking
{
    /** The pages of the carriers; {code} is the parcel's number. */
    public const array CARRIERS = [
        'gls' => 'https://gls-group.com/HU/hu/csomagkovetes/?match={code}',
        'foxpost' => 'https://foxpost.hu/csomagkovetes/?code={code}',
        'packeta' => 'https://tracking.packeta.com/hu/?id={code}',
        'mpl' => 'https://www.posta.hu/nyomkovetes/nyitooldal?searchvalue={code}',
        'dpd' => 'https://tracking.dpd.de/status/hu_HU/parcel/{code}',
        'sameday' => 'https://sameday.hu/#awb={code}',
        'dhl' => 'https://www.dhl.com/hu-hu/home/tracking.html?tracking-id={code}',
        'ups' => 'https://www.ups.com/track?tracknum={code}',
        'expressone' => 'https://tracking.expressone.hu/?plc_number={code}',
        'fedex' => 'https://www.fedex.com/fedextrack/?trknbr={code}',
    ];

    /** A carrier that is not in the list: the address is typed by the shop. */
    public const string OTHER = 'other';

    public function __construct(private ShopSettings $shop) {}

    /** @return list<array{code: string, url: string|null}> one for each parcel */
    public function of(Order $order): array
    {
        $parcels = [];

        foreach (preg_split('/[\s,;]+/u', (string) $order->tracking, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $code) {
            $parcels[] = ['code' => $code, 'url' => preg_match('#^https?://#i', $code) === 1 ? $code : null];
        }

        // Words among them ("holnap érkezik"): shown as it was typed.
        if (array_any($parcels, fn (array $parcel): bool => $parcel['url'] === null && preg_match('/^(?=.*\d)[A-Za-z0-9._\/-]{5,40}$/', $parcel['code']) !== 1)) {
            return [['code' => (string) $order->tracking, 'url' => null]];
        }

        $page = $this->page((string) $order->shipping_key);
        // One made at its carrier from the admin: whatever the method says.
        $made = Parcel::query()->where('order_id', $order->id)->pluck('carrier', 'number');

        return array_map(function (array $parcel) use ($page, $made): array {
            $page = self::CARRIERS[Value::string($made->get($parcel['code']))] ?? $page;

            return [...$parcel, 'url' => $parcel['url'] ?? ($page === null ? null : str_replace('{code}', rawurlencode($parcel['code']), $page))];
        }, $parcels);
    }

    private function page(string $key): ?string
    {
        $method = array_find($this->shop->shipping(), fn (array $method): bool => $method['key'] === $key);

        if ($method === null) {
            return null;
        }

        $carrier = in_array($method['kind'], PickupPoints::CARRIERS, true) ? $method['kind'] : $method['carrier'] ?? '';

        return $carrier === self::OTHER ? (($method['tracking_url'] ?? '') ?: null) : self::CARRIERS[$carrier] ?? null;
    }
}
