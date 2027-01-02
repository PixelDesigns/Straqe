<?php

declare(strict_types=1);

namespace App\Shop\Orders;

use App\Content\Events\PublicContentChanged;
use App\Core\Activity\ActivityLogger;
use App\Core\Language\AdminLanguage;
use App\Core\Models\User;
use App\Core\System\Value;
use App\Shop\Cart\Cart;
use App\Shop\Cart\CartService;
use App\Shop\Cart\Line;
use App\Shop\Checkout\Methods;
use App\Shop\Checkout\Quote;
use App\Shop\Coupons\Coupon;
use App\Shop\Coupons\Coupons;
use App\Shop\Coupons\Discount;
use App\Shop\Custom\CustomData;
use App\Shop\Mail\NewOrderMail;
use App\Shop\Mail\OrderMail;
use App\Shop\Models\Variant;
use App\Shop\Shipping\PickupPoints;
use App\Shop\ShopSettings;
use App\Shop\Tax\Taxation;
use App\Shop\Tax\Taxes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Places the orders and leads them through their states; the stock moves with them. */
final readonly class OrderService
{
    public function __construct(private CustomData $custom, private Coupons $coupons, private CartService $carts, private Methods $methods, private ShopSettings $shop, private ActivityLogger $log, private Taxes $taxes) {}

    /** What the cart costs with the chosen methods; null when one of them cannot be chosen (any more). */
    public function quote(Cart $cart): ?Quote
    {
        $typed = $cart->checkout ?? [];
        $tax = $this->taxes->of($typed);
        $basket = $this->carts->basket($cart, $tax);
        $applied = $this->coupons->forCart($cart->coupon_code, $basket, is_string($typed['email'] ?? null) ? $typed['email'] : null);
        $discount = $applied instanceof Discount ? $applied : null;
        $shipping = $this->methods->shipping($basket, $tax, $this->taxes->destination($typed), $discount)[Value::string($typed['shipping_method'] ?? '')] ?? null;
        $payment = $this->methods->payments($basket, $tax)[Value::string($typed['payment_method'] ?? '')] ?? null;

        // A pickup point has to be chosen, of the carrier of the method.
        $point = $shipping !== null && in_array($shipping->kind, PickupPoints::CARRIERS, true) && data_get($typed, 'point.carrier') !== $shipping->kind;

        return $basket->lines === [] || $payment === null || $point || ($basket->needsShipping && $shipping === null) ? null : new Quote($basket, $shipping, $payment, $tax, $discount, is_string($applied) ? $applied : null);
    }

    /**
     * The cart becomes an order. Sending the same cart twice gives the same
     * order; the last piece of something goes to one customer only.
     *
     * @param  int  $seen  the total the customer agreed to
     *
     * @throws OrderException when it is not what the customer saw
     */
    /** @param string|null $customerId of the account it is ordered from */
    public function place(Cart $cart, int $seen, ?string $customerId = null): Order
    {
        $order = DB::transaction(function () use ($cart, $seen, $customerId): Order {
            $cart = Cart::query()->lockForUpdate()->findOrFail($cart->id);

            if ($cart->order_id !== null) {
                return Order::query()->findOrFail($cart->order_id);
            }

            // Its last use goes to one customer only.
            if ($cart->coupon_code !== null) {
                Coupon::query()->where('code', $cart->coupon_code)->lockForUpdate()->first();
            }

            // Always in the same order, so two customers cannot wait for each other.
            $ids = $cart->items()->lockForUpdate()->pluck('variant_id')->sort()->values();
            Variant::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            $quote = $this->quote($cart);

            if ($quote === null || $quote->basket->notes !== [] || $quote->couponProblem !== null || $quote->gross() !== $seen) {
                throw new OrderException((string) __('shop_public.checkout.changed'));
            }

            $order = $this->write($cart, $quote, $customerId);
            event(new OrderPlaced($order));
            $cart->items()->delete();
            $cart->forceFill(['order_id' => $order->id, 'checkout' => null])->save();

            return $order;
        }, 3);

        if ($order->wasRecentlyCreated) {
            Mail::to($order->email)->locale($order->locale)->queue(new OrderMail($order->id, 'placed'));

            // Paid online it is told when the money is there.
            if (! Methods::isOnline($order->payment_key)) {
                $this->tellShop($order);
            }
        }

        return $order;
    }

    /** @throws OrderException when a cancelled one cannot have its items back */
    public function setStatus(Order $order, string $status, ?User $user, bool $notify): void
    {
        if ($order->status === $status) {
            return;
        }

        DB::transaction(function () use ($order, $status, $user): void {
            $order->setRawAttributes(Order::query()->lockForUpdate()->findOrFail($order->id)->getAttributes(), sync: true);
            $holds = $status !== 'cancelled';

            if ($order->holds_stock !== $holds) {
                $this->move($order, $holds ? -1 : 1);

                // A cancelled order gives its coupon back.
                if ($order->coupon_id !== null) {
                    $this->coupons->count($order->coupon_id, $holds ? 1 : -1);
                }
            }

            $order->forceFill(['status' => $status, 'holds_stock' => $holds])->save();
            $this->note($order, 'status', $status, $user);
            $this->log->log('order.status', $order, ['name' => $order->number, 'status' => (string) __("shop.order_status.{$status}")], $user);
        });
        event(new OrderChanged($order, 'status'));

        if ($notify) {
            $this->tell($order, $status, $user);
        }
    }

    public function setPaymentStatus(Order $order, string $status, ?User $user): void
    {
        if ($order->payment_status !== $status) {
            $order->forceFill(['payment_status' => $status])->save();
            $this->note($order, 'payment', $status, $user);
            $this->log->log('order.payment', $order, ['name' => $order->number, 'status' => (string) __("shop.payment_status.{$status}")], $user);
            event(new OrderChanged($order, 'payment'));
        }
    }

    /** The money of an online payment is there. */
    public function paid(Order $order): void
    {
        $this->setPaymentStatus($order, 'paid', null);
        $this->tell($order, 'paid', null);
        $this->tellShop($order);
    }

    /** Nobody paid it online in time. */
    public function expire(Order $order): void
    {
        $this->setStatus($order, 'cancelled', null, notify: false);
        $this->tell($order, 'expired', null);
    }

    public function setDetails(Order $order, ?string $tracking, ?string $note, User $user): void
    {
        if ($order->tracking !== $tracking && $tracking !== null) {
            $this->note($order, 'tracking', $tracking, $user);
        }

        $order->forceFill(['tracking' => $tracking, 'staff_note' => $note])->save();
    }

    /** The number of a parcel made at its carrier, beside those that are there. */
    public function addTracking(Order $order, string $number, ?User $user): void
    {
        $order->refresh();
        $order->forceFill(['tracking' => mb_substr(trim("{$order->tracking}, {$number}", ', '), 0, 200)])->save();
        $this->note($order, 'tracking', $number, $user);
    }

    /** @param string $amount of a refund */
    public function tell(Order $order, string $what, ?User $user, string $amount = ''): void
    {
        // After an erasure there is nobody to write to.
        if ($order->email === '') {
            return;
        }

        Mail::to($order->email)->locale($order->locale)->queue(new OrderMail($order->id, $what, $amount));
        $this->note($order, 'mail', $what, $user);
    }

    private function tellShop(Order $order): void
    {
        if ($this->shop->notify() !== '') {
            Mail::to($this->shop->notify())->locale(app(AdminLanguage::class)->ofAddress($this->shop->notify()))->queue(new NewOrderMail($order->id));
        }
    }

    private function write(Cart $cart, Quote $quote, ?string $customerId): Order
    {
        /** @var array<string, mixed> $typed */
        $typed = $cart->checkout ?? [];
        $text = fn (string $key): ?string => is_string($typed[$key] ?? null) && $typed[$key] !== '' ? $typed[$key] : null;
        $billing = ['name' => $text('name'), 'company' => $text('company'), 'tax_number' => $text('tax_number'), 'country' => $text('country') ?? $this->shop->country(), 'zip' => $text('zip'), 'city' => $text('city'), 'address' => $text('address')];
        $other = ($typed['other_address'] ?? false) === true;

        $order = (new Order)->forceFill([
            'number' => $this->number(),
            'customer_id' => $customerId,
            'token' => Str::random(40),
            'locale' => $cart->locale,
            'currency' => $this->shop->currency(),
            'email' => $text('email'),
            'name' => $text('name'),
            'phone' => $text('phone'),
            'billing' => $billing,
            'shipping' => $quote->shipping?->kind === 'delivery' ? [
                'name' => ($other ? $text('shipping_name') : null) ?? $text('name'),
                ...($other ? ['country' => $text('shipping_country') ?? $this->shop->country(), 'zip' => $text('shipping_zip'), 'city' => $text('shipping_city'), 'address' => $text('shipping_address')] : ['country' => $billing['country'], 'zip' => $billing['zip'], 'city' => $billing['city'], 'address' => $billing['address']]),
            ] : null,
            'point' => $quote->shipping !== null && in_array($quote->shipping->kind, PickupPoints::CARRIERS, true) ? $typed['point'] : null,
            'note' => $text('note'),
            'shipping_key' => $quote->shipping?->key,
            'shipping_name' => $quote->shipping?->name,
            'payment_key' => $quote->payment->key,
            'payment_name' => $quote->payment->name,
            'coupon_id' => $quote->discount?->coupon->id,
            'coupon_code' => $quote->discount?->coupon->code,
            'total_net' => $quote->net(),
            'total_gross' => $quote->gross(),
            'tax' => [
                'mode' => $quote->taxMode(),
                'country' => $quote->basket->needsShipping ? $quote->tax->country : $billing['country'],
                ...($quote->taxMode() === Taxation::REVERSE && is_array($typed['vat_check'] ?? null) ? ['vat_number' => $typed['vat_check']['number'], 'name' => $typed['vat_check']['name'], 'checked_at' => $typed['vat_check']['at']] : []),
            ],
            'status' => 'new',
            'payment_status' => 'pending',
            'holds_stock' => true,
            // The checkout asked for the consent before (ShopPages::send).
            'waiver_at' => $quote->basket->hasDownloads() ? now() : null,
        ]);
        $order->save();

        DB::table('shop_order_lines')->insert(array_map(fn (Line $line): array => [
            'order_id' => $order->id, 'kind' => $line->kind, 'variant_id' => $line->variantId, 'name' => $line->name, 'variant' => mb_substr($line->variant, 0, 200), 'sku' => $line->sku,
            'quantity' => $line->quantity, 'unit_net' => $line->unitNet, 'unit_gross' => $line->unitGross, 'vat_rate' => $line->rate, 'vat_name' => $line->vat, 'line_net' => $line->net, 'line_gross' => $line->gross, 'no_withdrawal' => $line->noWithdrawal,
            'product_kind' => $line->productKind, 'custom' => $line->custom === [] ? null : json_encode($line->custom, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ], $quote->lines()));
        $this->move($order, -1);

        if ($quote->discount !== null) {
            $this->coupons->count($quote->discount->coupon->id, 1);
        }

        $this->custom->claim(array_values(array_filter(array_merge(...array_map(fn (Line $line): array => array_column($line->custom, 'upload'), $quote->lines())))), $order->id);
        $this->note($order, 'placed', '', null);

        return $order;
    }

    /** Out of the stock (-1) or back into it (1). */
    private function move(Order $order, int $direction): void
    {
        $lines = $order->lines()->whereNotNull('variant_id')->get()->sortBy('variant_id');
        $variants = Variant::query()->with('product:id,track_stock')->whereKey($lines->pluck('variant_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $shows = false;

        foreach ($lines as $line) {
            $variant = $variants->get((string) $line->variant_id);

            // Back goes what was taken, whatever the product says of its stock since.
            $counts = $direction > 0 && $line->stock_taken !== null ? $line->stock_taken : $variant?->product->track_stock === true;
            $line->forceFill(['stock_taken' => $direction < 0 && $counts])->save();

            if ($variant === null || ! $counts) {
                continue;
            }

            $stock = $variant->stock + $direction * $line->quantity;

            if ($stock < 0) {
                throw new OrderException((string) __('shop_public.checkout.no_stock', ['name' => trim("{$line->name} {$line->variant}")]));
            }

            // "Már csak 2 db", "Elfogyott": the stored pages tell it.
            $shows = $shows || min($stock, $variant->stock) <= $this->shop->lowStock();
            $variant->forceFill(['stock' => $stock])->save();
        }

        if ($shows) {
            event(new PublicContentChanged);
        }
    }

    /** "2026-00012"; counted in a row of its own, so two orders cannot get the same. */
    private function number(): string
    {
        $year = now()->year;
        $name = "order-{$year}";
        DB::table('shop_counters')->insertOrIgnore(['name' => $name, 'value' => 0]);
        $value = Value::int(DB::table('shop_counters')->where('name', $name)->lockForUpdate()->value('value')) + 1;
        DB::table('shop_counters')->where('name', $name)->update(['value' => $value]);

        return $year.'-'.str_pad((string) $value, 5, '0', STR_PAD_LEFT);
    }

    public function note(Order $order, string $type, string $value, ?User $user): void
    {
        (new OrderEvent)->forceFill(['order_id' => $order->id, 'user_id' => $user?->id, 'type' => $type, 'value' => mb_substr($value, 0, 200)])->save();
    }
}
