<?php

declare(strict_types=1);

namespace App\Shop\Orders;

use App\Core\Money\Price;
use App\Core\System\Value;
use App\Shop\Checkout\Methods;
use Carbon\CarbonImmutable;

/**
 * What the measuring codes are told of an order (D-146): the goods, net of
 * VAT and shipping, as Google asks for it. Nothing of the customer.
 */
final readonly class PurchaseEvent
{
    /** An order opened again much later is not a purchase of today. */
    private const int HOURS = 48;

    /** @return array<string, mixed>|null null when it is not (or no longer) news */
    public static function of(Order $order): ?array
    {
        $isDone = Methods::isOnline($order->payment_key) ? $order->payment_status === 'paid' : $order->status !== 'cancelled' && $order->payment_status !== 'refunded';

        if (! $isDone || $order->anonymized_at !== null || CarbonImmutable::parse($order->created_at)->lt(now()->subHours(self::HOURS))) {
            return null;
        }

        $items = $order->lines->where('kind', 'item');
        $goods = $order->lines->whereIn('kind', ['item', 'discount'])->sum(fn (OrderLine $line): int => $line->sign() * $line->line_net);

        return [
            'name' => 'purchase',
            'id' => $order->number,
            'value' => self::number((int) $goods),
            'currency' => $order->currency,
            'tax' => self::number($order->total_gross - $order->total_net),
            'shipping' => self::number(Value::int($order->lines->where('kind', 'shipping')->sum('line_net'))),
            'coupon' => $order->coupon_code,
            'items' => array_values($items->map(fn (OrderLine $line): array => [
                'id' => $line->sku ?? $line->variant_id ?? (string) $line->id,
                'name' => $line->name,
                'variant' => $line->variant,
                'price' => self::number($line->unit_net),
                'quantity' => $line->quantity,
            ])->all()),
        ];
    }

    /** As the codes want it: a plain number. Only shown, never counted with. */
    private static function number(int $amount): float
    {
        return round((float) Price::decimal($amount), 2);
    }
}
