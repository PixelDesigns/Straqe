<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use App\Core\Money\Price;
use App\Core\System\Csv;
use App\Shop\Orders\Order;
use App\Shop\Shipping\Couriers\Consignment;
use Illuminate\Database\Eloquent\Collection;

/**
 * The parcels of the orders, in the file each carrier takes for many
 * parcels at once (M15.7): Foxpost's bulk template, Packeta's CSV
 * (version 8), and for GLS one MyGLS can be taught once to read.
 */
final readonly class PackageExport
{
    /** When a variant has no weight. */
    private const int DEFAULT_GRAMS = 1000;

    /**
     * @param  Collection<int, Order>  $orders  of the carrier
     * @return list<list<string>> the rows, the head first
     */
    public function rows(string $carrier, Collection $orders, string $sender = ''): array
    {
        $orders->loadMissing('lines.variantModel');

        return match ($carrier) {
            'foxpost' => [
                ['Címzett neve', 'Címzett telefonszáma', 'Címzett email címe', 'Átvételi automata', 'Település', 'Irányítószám', 'Utca, házszám', 'Utánvét összeg', 'Csomag méret', 'Futár információk', 'Saját adatok', 'Címkenyomtatás', 'Törékeny', 'Egyedi vonalkód', 'Referencia kód'],
                ...$orders->map(fn (Order $order): array => [
                    mb_substr($order->name, 0, 150), Consignment::phone($order), $order->email, (string) ($order->point['id'] ?? ''), '', '', '',
                    $this->cod($order, 1), 'M', '', '', '', '', '', $order->number,
                ])->values()->all(),
            ],
            'packeta' => [
                ['version 8'],
                ['', 'Order number', 'Name', 'Surname', 'Company', 'Email', 'Phone', 'COD', 'Currency', 'Value', 'Weight', 'Pick-up point or carrier', 'Sender indication'],
                ...$orders->map(function (Order $order) use ($sender): array {
                    [$first, $last] = Consignment::names($order->name, (string) ($order->billing['country'] ?? 'HU'));

                    return ['', $order->number, $first, $last, mb_substr((string) ($order->billing['company'] ?? ''), 0, 32), $order->email, Consignment::phone($order),
                        // A forint only in fives.
                        $this->cod($order, $order->currency === 'HUF' ? 5 : 0), $order->currency, Price::decimal($order->total_gross), $this->kilograms($order), (string) ($order->point['id'] ?? ''), $sender];
                })->values()->all(),
            ],
            default => [
                ['Rendelésszám', 'Név', 'Telefon', 'E-mail', 'Csomagpont azonosító', 'Csomagpont neve', 'Irányítószám', 'Település', 'Cím', 'Ország', 'Utánvét összeg', 'Pénznem', 'Súly (kg)'],
                ...$orders->map(fn (Order $order): array => [
                    $order->number, $order->name, Consignment::phone($order), $order->email, (string) ($order->point['id'] ?? ''), (string) ($order->point['name'] ?? ''),
                    (string) ($order->point['zip'] ?? ''), (string) ($order->point['city'] ?? ''), (string) ($order->point['address'] ?? ''), (string) ($order->point['country'] ?? ''),
                    $this->cod($order, 1), $order->currency, $this->kilograms($order),
                ])->values()->all(),
            ],
        };
    }

    /** @param list<list<string>> $rows */
    public static function csv(array $rows, string $separator = ';'): string
    {
        $out = fopen('php://temp', 'r+');
        assert($out !== false);

        foreach ($rows as $row) {
            fputcsv($out, array_map(Csv::safe(...), $row), $separator, '"', '');
        }

        rewind($out);

        return (string) stream_get_contents($out);
    }

    /** What the courier collects, to so many whole units. */
    private function cod(Order $order, int $step): string
    {
        return Price::decimal(Consignment::rounded(Consignment::due($order), $step > 1 ? $step : 0));
    }

    private function kilograms(Order $order): string
    {
        return rtrim(rtrim(number_format((Consignment::weight($order) ?: self::DEFAULT_GRAMS) / 1000, 3, '.', ''), '0'), '.');
    }
}
