<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use App\Shop\Orders\Order;
use App\Shop\Orders\OrderLine;
use App\Shop\Pricing\Price;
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
                    mb_substr($order->name, 0, 150), $this->phone($order), $order->email, (string) ($order->point['id'] ?? ''), '', '', '',
                    $this->cod($order, 1), 'M', '', '', '', '', '', $order->number,
                ])->values()->all(),
            ],
            'packeta' => [
                ['version 8'],
                ['', 'Order number', 'Name', 'Surname', 'Company', 'Email', 'Phone', 'COD', 'Currency', 'Value', 'Weight', 'Pick-up point or carrier', 'Sender indication'],
                ...$orders->map(function (Order $order) use ($sender): array {
                    [$first, $last] = $this->names($order);

                    return ['', $order->number, $first, $last, mb_substr((string) ($order->billing['company'] ?? ''), 0, 32), $order->email, $this->phone($order),
                        // A forint only in fives.
                        $this->cod($order, $order->currency === 'HUF' ? 5 : 0), $order->currency, Price::decimal($order->total_gross), $this->kilograms($order), (string) ($order->point['id'] ?? ''), $sender];
                })->values()->all(),
            ],
            default => [
                ['Rendelésszám', 'Név', 'Telefon', 'E-mail', 'Csomagpont azonosító', 'Csomagpont neve', 'Irányítószám', 'Település', 'Cím', 'Ország', 'Utánvét összeg', 'Pénznem', 'Súly (kg)'],
                ...$orders->map(fn (Order $order): array => [
                    $order->number, $order->name, $this->phone($order), $order->email, (string) ($order->point['id'] ?? ''), (string) ($order->point['name'] ?? ''),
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
            fputcsv($out, $row, $separator, '"', '');
        }

        rewind($out);

        return (string) stream_get_contents($out);
    }

    /** "+36301234567": without spaces, as the carriers check it. */
    private function phone(Order $order): string
    {
        $phone = (string) preg_replace('/[^\d+]/', '', (string) $order->phone);

        return str_starts_with($phone, '06') ? '+36'.substr($phone, 2) : $phone;
    }

    /** What the courier collects; nothing when it is paid already. */
    private function cod(Order $order, int $step): string
    {
        if ($order->payment_key !== 'cod' || $order->payment_status !== 'pending') {
            return '0';
        }

        $amount = $order->total_gross;

        if ($step > 1) {
            $unit = $step * Price::UNIT;
            $amount = intdiv($amount + intdiv($unit, 2), $unit) * $unit;
        }

        return Price::decimal($amount);
    }

    private function kilograms(Order $order): string
    {
        $grams = $order->lines->sum(fn (OrderLine $line): int => ($line->variantModel->weight ?? 0) * $line->quantity);

        return rtrim(rtrim(number_format(($grams ?: self::DEFAULT_GRAMS) / 1000, 3, '.', ''), '0'), '.');
    }

    /** @return array{string, string} first name, family name: "Kiss Anna" is Anna Kiss in Hungary */
    private function names(Order $order): array
    {
        $parts = preg_split('/\s+/u', trim($order->name)) ?: [];

        if (count($parts) < 2) {
            return [$order->name, $order->name];
        }

        $family = ($order->billing['country'] ?? 'HU') === 'HU' ? array_shift($parts) : array_pop($parts);

        return [mb_substr(implode(' ', $parts), 0, 32), mb_substr((string) $family, 0, 32)];
    }
}
