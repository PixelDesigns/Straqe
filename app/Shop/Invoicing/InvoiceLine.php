<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

use App\Shop\Orders\Order;
use App\Shop\Orders\OrderLine;
use App\Shop\Pricing\Price;
use App\Shop\Tax\Taxation;

/**
 * A line of the order as an invoice needs it: from the gross the customer
 * paid, so that the invoice comes to the same total to the fillér. Every
 * amount is in ten-thousandths and can be paid in the currency.
 */
final readonly class InvoiceLine
{
    /** Goods leave the shop; a service does not. */
    public const string GOODS = 'goods';

    public const string SERVICE = 'service';

    /**
     * @param  string  $treatment  one of Taxation's modes
     * @param  int  $rate  in hundredths of a percent
     */
    public function __construct(
        public string $name,
        public ?string $sku,
        public int $quantity,
        public int $unitNet,
        public int $net,
        public int $vat,
        public int $gross,
        public int $unitGross,
        public int $rate,
        public string $treatment,
        public string $kind,
    ) {}

    /** @return list<self> */
    public static function of(Order $order): array
    {
        $order->loadMissing('lines');
        $step = 10 ** (4 - Price::CURRENCIES[$order->currency]);
        $goods = $order->lines->contains(fn (OrderLine $line): bool => $line->kind === 'item' && $line->product_kind === 'physical');

        // A free shipping or fee is no line of an invoice.
        return array_values($order->lines->reject(fn (OrderLine $line): bool => $line->kind !== 'item' && $line->line_gross === 0)->map(function (OrderLine $line) use ($step, $goods): self {
            $vat = intdiv(2 * $line->line_gross * $line->vat_rate + (Price::UNIT + $line->vat_rate) * $step, 2 * (Price::UNIT + $line->vat_rate) * $step) * $step;
            $net = $line->line_gross - $vat;
            // What came with the goods (shipping, the fee) is taxed like them.
            $kind = $line->kind === 'item' ? ($line->product_kind === 'physical' ? self::GOODS : self::SERVICE) : ($goods ? self::GOODS : self::SERVICE);
            // A coupon's discount is a line below zero.
            $sign = $line->sign();

            return new self(
                trim($line->name.($line->variant === '' ? '' : " ({$line->variant})")),
                $line->sku,
                $line->quantity,
                $sign * intdiv(2 * $net + $line->quantity, 2 * $line->quantity),
                $sign * $net,
                $sign * $vat,
                $sign * $line->line_gross,
                $sign * $line->unit_gross,
                $line->vat_rate,
                self::treatment($line->vat_name),
                $kind,
            );
        })->all());
    }

    /** The order kept the name of the rate: "27%", "19% (DE)", "0% (EU)", "0% (EX)", "AAM". */
    private static function treatment(string $name): string
    {
        return match (true) {
            $name === 'AAM' => Taxation::EXEMPT,
            str_ends_with($name, '(EU)') => Taxation::REVERSE,
            str_ends_with($name, '(EX)') => Taxation::EXPORT,
            preg_match('/\([A-Z]{2}\)$/', $name) === 1 => Taxation::DESTINATION,
            default => Taxation::HOME,
        };
    }

    /** "27", "5.5". */
    public function percent(string $point = '.'): string
    {
        return str_replace('.', $point, rtrim(rtrim(sprintf('%d.%02d', intdiv($this->rate, 100), $this->rate % 100), '0'), '.'));
    }
}
