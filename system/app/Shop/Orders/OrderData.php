<?php

declare(strict_types=1);

namespace App\Shop\Orders;

use App\Core\Leads\LeadSources;
use App\Core\Payments\Payments;
use App\Core\Privacy\EmailMatch;
use App\Core\Privacy\PersonalDataSource;
use App\Core\System\Value;
use App\Shop\Cart\Cart;
use App\Shop\Custom\CustomData;
use App\Shop\Shipping\Parcels;
use App\Shop\Withdrawals\Withdrawal;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The customers' data in the privacy tools (M15.4). What an invoice needs
 * has to be kept for eight years (Számviteli tv. 169. §), so a younger order
 * only loses the rest: the e-mail address, the phone, where it was sent, the notes.
 */
final readonly class OrderData implements PersonalDataSource
{
    public function __construct(private CustomData $custom) {}

    private const int KEPT_YEARS = 8;

    public function label(): string
    {
        return (string) __('shop.privacy_label', ['years' => self::KEPT_YEARS]);
    }

    public function find(string $email): array
    {
        if ($email === '') {
            return [];
        }

        $orders = EmailMatch::on(Order::query()->with('lines'), $email)->latest('created_at')->get()->map(fn (Order $order): array => [
            'id' => $order->id,
            'title' => (string) __('shop.privacy_order', ['number' => $order->number]),
            'date' => $order->created_at->format('Y-m-d H:i'),
            'fields' => array_filter([
                (string) __('shop_public.fields.name') => $order->name,
                (string) __('shop_public.fields.email') => $order->email,
                (string) __('shop_public.fields.phone') => (string) $order->phone,
                (string) __('shop_public.checkout.billing') => self::address($order->billing),
                (string) __('shop_public.checkout.shipping') => trim("{$order->shipping_name}, ".self::address($order->shipping ?? []), ', '),
                (string) __('shop_public.checkout.payment') => $order->payment_name,
                (string) __('shop_public.fields.note') => (string) $order->note,
                (string) __('shop.privacy_custom') => $order->lines->flatMap(fn (OrderLine $line): array => array_map(fn (array $given): string => "{$given['label']}: {$given['value']}", $line->custom ?? []))->implode("\n"),
                (string) __('shop.privacy_source') => app(LeadSources::class)->text('order', $order->id),
                (string) __('shop.privacy_items') => $order->lines->where('kind', 'item')->map(fn (OrderLine $line): string => trim("{$line->quantity} × {$line->name} {$line->variant}"))->implode("\n"),
                (string) __('shop_public.summary.total') => $order->price($order->total_gross, app()->getLocale()),
            ], fn (string $value): bool => $value !== ''),
            'files' => [],
        ]);
        $withdrawals = EmailMatch::on(Withdrawal::query(), $email)->latest('created_at')->get()->map(fn (Withdrawal $withdrawal): array => [
            'id' => $withdrawal->id,
            'title' => (string) __('shop.privacy_withdrawal', ['number' => $withdrawal->order_number]),
            'date' => $withdrawal->created_at->format('Y-m-d H:i'),
            'fields' => array_filter([
                (string) __('shop_public.fields.name') => $withdrawal->name,
                (string) __('shop_public.fields.email') => $withdrawal->email,
                (string) __('shop_public.withdrawal.what') => (string) $withdrawal->what,
            ], fn (string $value): bool => $value !== ''),
            'files' => [],
        ]);

        // What was typed at a checkout and not ordered yet: encrypted, so each has to be opened.
        $carts = [];

        Cart::query()->whereNotNull('checkout')->eachById(function (Cart $cart) use ($email, &$carts): void {
            $typed = $cart->checkout ?? [];

            if (mb_strtolower(Value::string($typed['email'] ?? '')) === $email) {
                $carts[] = [
                    'id' => (string) $cart->id,
                    'title' => (string) __('shop.privacy_cart'),
                    'date' => $cart->updated_at?->format('Y-m-d H:i') ?? '',
                    'fields' => array_filter(array_map(fn (mixed $value): string => is_scalar($value) ? (string) $value : '', array_intersect_key($typed, array_flip(['name', 'email', 'phone', 'company', 'tax_number', 'country', 'zip', 'city', 'address', 'note']))), fn (string $value): bool => $value !== ''),
                    'files' => [],
                ];
            }
        });

        return [...$orders->all(), ...$withdrawals->all(), ...$carts];
    }

    public function erase(string $email): int
    {
        if ($email === '') {
            return 0;
        }

        // What was typed at a checkout is encrypted: each has to be opened (they live for 30 days).
        Cart::query()->whereNotNull('checkout')->eachById(function (Cart $cart) use ($email): void {
            if (mb_strtolower(Value::string($cart->checkout['email'] ?? '')) === $email) {
                $cart->delete();
            }
        });

        return $this->reduce(EmailMatch::on(Order::query(), $email)) + Value::int(EmailMatch::on(Withdrawal::query(), $email)->delete());
    }

    /** The years the law asks an invoice's data for are over: such an order goes, whatever the site keeps. */
    public function expire(): int
    {
        return $this->reduce(Order::query()->where('created_at', '<', now()->subYears(self::KEPT_YEARS)));
    }

    public function purge(CarbonInterface $before): int
    {
        return $this->reduce(Order::query()->where('created_at', '<', $before)) + Value::int(Withdrawal::query()->where('created_at', '<', $before)->delete());
    }

    /** @param Builder<Order> $orders */
    private function reduce(Builder $orders): int
    {
        $count = 0;
        $limit = now()->subYears(self::KEPT_YEARS);

        $orders->where(fn (Builder $query) => $query->whereNull('anonymized_at')->orWhere('created_at', '<', $limit))->eachById(function (Order $order) use (&$count, $limit): void {
            // Cancelled and never paid: no invoice was made of it.
            // What the customer uploaded for it is no part of an invoice.
            $this->custom->forgetOrder($order->id);
            // The parcels, and their labels with the address.
            app(Parcels::class)->forget($order->id);
            // No letter about it any more; the reviews have their own rule (ReviewData).
            DB::table('shop_review_invitations')->where('order_id', $order->id)->delete();
            $order->lines()->whereNotNull('custom')->update(['custom' => null]);
            // Where the customer came from (the click id of an ad) goes too.
            app(LeadSources::class)->forget('order', [$order->id]);

            if ($order->created_at->lt($limit) || ($order->status === 'cancelled' && $order->payment_status === 'pending')) {
                app(Payments::class)->forget(OrderPayments::TYPE, [$order->id]);
                $order->delete();
            } else {
                $order->forceFill([
                    'email' => '', 'phone' => null, 'shipping' => null, 'point' => null, 'customer_id' => null, 'note' => null, 'staff_note' => null, 'tracking' => null,
                    // The customer's secret link ends here.
                    'token' => Str::random(40),
                    'anonymized_at' => now(),
                ])->save();
            }

            $count++;
        });

        return $count;
    }

    /** @param array<string, mixed> $address */
    private static function address(array $address): string
    {
        return implode(', ', array_filter(array_map(fn (string $key): string => is_string($address[$key] ?? null) ? $address[$key] : '', ['name', 'company', 'tax_number', 'country', 'zip', 'city', 'address'])));
    }
}
