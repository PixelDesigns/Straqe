<?php

declare(strict_types=1);

namespace App\Shop\Coupons;

use App\Core\Http\ClientIp;
use App\Core\Money\Price;
use App\Core\System\Value;
use App\Shop\Cart\Basket;
use App\Shop\Cart\Line;
use App\Shop\Orders\Order;
use App\Shop\ShopSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/** The coupons of the shop: whether one can be used, and what it takes off. */
final readonly class Coupons
{
    /** Wrong codes a visitor may try in an hour. */
    public const int TRIES = 20;

    public function __construct(private ShopSettings $shop) {}

    /** A code typed in the cart: the coupon, or why it cannot be used. */
    public function check(Request $request, string $code, Basket $basket): Coupon|string
    {
        $key = 'shop-coupon:'.ClientIp::key($request);

        if (RateLimiter::tooManyAttempts($key, self::TRIES)) {
            return (string) __('shop_public.coupon.too_many');
        }

        $coupon = Coupon::query()->where('code', Coupon::normalize($code))->first();

        if ($coupon === null || ! $coupon->enabled) {
            RateLimiter::hit($key, 3600);

            return (string) __('shop_public.coupon.unknown');
        }

        $applied = $this->apply($coupon, $basket, null);

        return $applied instanceof Discount ? $coupon : $applied;
    }

    /**
     * What the coupon of a cart takes off now; null without one.
     *
     * @param  string|null  $email  of the customer, once it is typed: some coupons go once to an address
     */
    public function forCart(?string $code, Basket $basket, ?string $email): Discount|string|null
    {
        if ($code === null) {
            return null;
        }

        $coupon = Coupon::query()->where('code', $code)->first();

        return $coupon === null || ! $coupon->enabled ? (string) __('shop_public.coupon.unknown') : $this->apply($coupon, $basket, $email);
    }

    public function apply(Coupon $coupon, Basket $basket, ?string $email): Discount|string
    {
        $now = now();

        if (($coupon->starts_at !== null && $coupon->starts_at->gt($now)) || ($coupon->ends_at !== null && $coupon->ends_at->lte($now))) {
            return (string) __('shop_public.coupon.expired');
        }

        if ($coupon->max_uses !== null && $coupon->used >= $coupon->max_uses) {
            return (string) __('shop_public.coupon.used_up');
        }

        if ($coupon->min_total !== null && $basket->gross() < $coupon->min_total) {
            return (string) __('shop_public.coupon.min', ['price' => Price::format($coupon->min_total, $this->shop->currency())]);
        }

        if ($coupon->once_per_email && $email !== null && Order::query()->where('coupon_id', $coupon->id)->where('email', $email)->where('status', '!=', 'cancelled')->exists()) {
            return (string) __('shop_public.coupon.once');
        }

        $eligible = $this->eligible($coupon, $basket);

        if ($eligible === [] && $coupon->not_on_sale && array_any($basket->lines, fn (Line $line): bool => $line->onSale)) {
            return (string) __('shop_public.coupon.on_sale');
        }

        if ($coupon->kind === 'shipping') {
            return $basket->needsShipping && $eligible !== [] ? new Discount($coupon, [], true) : (string) __('shop_public.coupon.nothing');
        }

        $base = array_sum(array_map(fn (Line $line): int => $line->gross, $eligible));
        $amount = min($base, $coupon->kind === 'percent' ? $this->round(intdiv($base * (int) $coupon->percent * 2 + 100, 200)) : (int) $coupon->amount);

        if ($amount <= 0) {
            return (string) __('shop_public.coupon.nothing');
        }

        return new Discount($coupon, $this->share($coupon, $eligible, $amount), false);
    }

    /** One use more (an order) or less (its cancelling). */
    public function count(string $couponId, int $by): void
    {
        $query = Coupon::query()->whereKey($couponId);
        $by > 0 ? $query->increment('used', $by) : $query->where('used', '>=', -$by)->decrement('used', -$by);
    }

    /**
     * The goods it is for: all, or those in its categories and below them; not those on sale, when it says so.
     *
     * @return list<Line>
     */
    private function eligible(Coupon $coupon, Basket $basket): array
    {
        $items = array_values(array_filter($basket->lines, fn (Line $line): bool => $line->kind === 'item' && ! ($coupon->not_on_sale && $line->onSale)));

        if (($coupon->categories ?? []) === []) {
            return $items;
        }

        $terms = DB::table('terms')->where('taxonomy', 'product_category')->get(['id', 'parent_id', 'translation_group']);
        $groups = $terms->pluck('translation_group', 'id')->all();
        $parents = $terms->pluck('parent_id', 'id')->all();
        $wanted = array_flip($coupon->categories ?? []);
        $fits = function (string $termId) use ($groups, $parents, $wanted): bool {
            // Up the tree, with a stop for a broken one.
            for ($id = $termId, $steps = 0; $id !== null && $steps < 20; $id = Value::text($parents[$id] ?? null), $steps++) {
                if (isset($wanted[Value::string($groups[$id] ?? '')])) {
                    return true;
                }
            }

            return false;
        };
        $entries = array_values(array_filter(array_map(fn (Line $line): ?string => $line->entry, $items)));
        $inside = DB::table('entry_term')->whereIn('entry_id', $entries)->get(['entry_id', 'term_id'])
            ->filter(fn (object $row): bool => $fits(Value::string($row->term_id)))->pluck('entry_id')->unique()->all();

        return array_values(array_filter($items, fn (Line $line): bool => in_array($line->entry, $inside, true)));
    }

    /**
     * The amount by VAT rate, as the goods are: the VAT goes down with the price.
     *
     * @param  list<Line>  $eligible
     * @return list<Line>
     */
    private function share(Coupon $coupon, array $eligible, int $amount): array
    {
        $groups = [];

        foreach ($eligible as $line) {
            $key = "{$line->rate}|{$line->vat}";
            $groups[$key] ??= ['rate' => $line->rate, 'vat' => $line->vat, 'gross' => 0];
            $groups[$key]['gross'] += $line->gross;
        }

        uasort($groups, fn (array $a, array $b): int => $a['gross'] <=> $b['gross']);
        $total = array_sum(array_column($groups, 'gross'));
        $left = $amount;
        $lines = [];
        $name = (string) __('shop_public.coupon.line', ['code' => $coupon->code]);

        foreach (array_values($groups) as $index => $group) {
            // The biggest last gets what rounding left over.
            $part = $index === count($groups) - 1 ? $left : min($left, $this->round(intdiv($amount * $group['gross'] * 2 + $total, 2 * $total)));
            $left -= $part;

            if ($part > 0) {
                $lines[] = new Line('discount', $name, 1, Price::net($part, $group['rate']), $part, $group['rate'], $group['vat']);
            }
        }

        return $lines;
    }

    /** To what the currency can pay: whole forints, cents. */
    private function round(int $amount): int
    {
        $step = 10 ** (4 - Price::CURRENCIES[$this->shop->currency()]);

        return intdiv(2 * $amount + $step, 2 * $step) * $step;
    }
}
