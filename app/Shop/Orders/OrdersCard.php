<?php

declare(strict_types=1);

namespace App\Shop\Orders;

use App\Core\Dashboard\DashboardCard;
use App\Core\Settings\Settings;
use App\Shop\Models\Variant;
use App\Shop\Pricing\Price;
use App\Shop\ShopSettings;
use App\Shop\Withdrawals\Withdrawal;

/** Today's orders on the dashboard, and what waits for the shop. */
final readonly class OrdersCard
{
    public function __construct(private ShopSettings $shop, private Settings $settings) {}

    public function card(): DashboardCard
    {
        // The day of the shop, not of the server.
        $today = Order::query()->where('created_at', '>=', now($this->settings->string('site.timezone'))->startOfDay()->utc())->where('status', '!=', 'cancelled');
        $waiting = Order::query()->whereIn('status', ['new', 'processing'])->count();
        $low = Variant::query()->where('enabled', true)->where('stock', '<=', $this->shop->lowStock())->whereHas('product', fn ($product) => $product->where('track_stock', true))->count();
        $withdrawals = Withdrawal::query()->where('status', 'new')->count();
        $value = (int) (clone $today)->where('currency', $this->shop->currency())->sum('total_gross');

        return new DashboardCard(
            (string) __('shop.card.title'), 'package', (string) $today->count(), (string) __('shop.card.note', ['value' => Price::format($value, $this->shop->currency())]), route('shop.orders.index', absolute: false),
            [
                ['label' => (string) __('shop.card.waiting'), 'value' => (string) $waiting, 'url' => route('shop.orders.index', absolute: false)],
                ...($withdrawals === 0 ? [] : [['label' => (string) __('shop.card.withdrawals'), 'value' => (string) $withdrawals, 'url' => route('shop.withdrawals.index', absolute: false)]]),
                ...($low === 0 ? [] : [['label' => (string) __('shop.card.low_stock'), 'value' => (string) $low]]),
            ],
        );
    }
}
