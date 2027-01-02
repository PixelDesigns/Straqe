<?php

declare(strict_types=1);

namespace App\Shop\Orders;

use App\Content\PublicUrls;
use App\Core\Activity\ActivityLogger;
use App\Core\Http\SiteUrl;
use App\Core\Language\AdminLanguage;
use App\Core\Models\User;
use App\Core\Payments\Bill;
use App\Core\Payments\Payment;
use App\Core\Payments\PaymentException;
use App\Core\Payments\Payments;
use App\Core\Payments\PaymentSubject;
use App\Shop\Checkout\Methods;
use App\Shop\Mail\PaymentProblemMail;
use App\Shop\ShopSettings;
use App\Shop\Storefront\ShopPages;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Mail;

/** Paying an order online (M15.5). */
final readonly class OrderPayments implements PaymentSubject
{
    public const string TYPE = 'order';

    public function __construct(private Payments $payments, private OrderService $orders, private ShopSettings $shop, private PublicUrls $urls, private ActivityLogger $log) {}

    public function capability(): string
    {
        return 'shop.orders';
    }

    public function bill(string $id): ?Bill
    {
        $order = Order::query()->with('lines')->find($id);

        if ($order === null || ! Methods::isOnline($order->payment_key) || $order->payment_status !== 'pending' || $order->status === 'cancelled' || $order->anonymized_at !== null) {
            return null;
        }

        $billing = $order->billing;

        return new Bill(
            $order->number,
            $order->payment_key,
            $order->total_gross,
            $order->currency,
            (string) __('shop_public.order.title', ['number' => $order->number], $order->locale),
            $order->email,
            $order->name,
            $order->locale,
            ['name' => $billing['name'], 'company' => $billing['company'] ?? '', 'country' => $billing['country'] ?? 'HU', 'city' => $billing['city'], 'zip' => $billing['zip'], 'address' => $billing['address']],
            // A discount is no item of a provider's: then the order is one.
            $order->lines->contains(fn (OrderLine $line): bool => $line->sign() < 0) ? [] : array_values($order->lines->map(fn (OrderLine $line): array => [
                'name' => $line->name,
                'description' => trim("{$line->name} {$line->variant}"),
                'quantity' => $line->quantity,
                'unit' => $line->unit_gross,
                'total' => $line->line_gross,
            ])->all()),
        );
    }

    public function backUrl(string $id): string
    {
        $order = Order::query()->findOrFail($id);

        return SiteUrl::to($this->urls->to('/'.ShopPages::ORDER."/{$order->token}/".ShopPages::PAY, $order->locale));
    }

    public function paid(Payment $payment): ?string
    {
        $order = Order::query()->lockForUpdate()->findOrFail($payment->subject_id);

        // The money came, but not as it should have: a person has to look at it.
        if ($order->payment_status !== 'pending') {
            return 'twice';
        }

        $this->orders->paid($order);

        return $order->status === 'cancelled' ? 'cancelled' : null;
    }

    public function problem(Payment $payment, string $problem): void
    {
        $order = Order::query()->findOrFail($payment->subject_id);
        $this->orders->note($order, 'payment_problem', $problem, null);

        if ($this->shop->notify() !== '') {
            Mail::to($this->shop->notify())->locale(app(AdminLanguage::class)->ofAddress($this->shop->notify()))->queue(new PaymentProblemMail($order->id, $problem));
        }
    }

    public function refunded(Payment $payment, int $amount, bool $isAll, ?User $user): void
    {
        $order = Order::query()->findOrFail($payment->subject_id);
        $amount = $order->price($amount);
        $this->orders->note($order, 'refund', $amount, $user);
        $this->log->log('order.refund', $order, ['name' => $order->number, 'amount' => $amount], $user);
        $this->orders->tell($order, 'refunded', $user, $amount);

        if ($isAll) {
            $this->orders->setPaymentStatus($order, 'refunded', $user);
        }
    }

    /** Every minute: an order that is not paid online by then is cancelled, and its items go back to the stock. */
    public function sweep(): void
    {
        $unpaid = Order::query()->whereIn('payment_key', Methods::ONLINE)->where('status', 'new')->where('payment_status', 'pending')->whereNull('anonymized_at')
            ->where('created_at', '<', now()->subHours(Payments::KEPT_HOURS))
            ->whereNotExists(fn (QueryBuilder $query) => $query->from('payments')->where('payments.subject_type', self::TYPE)->whereColumn('payments.subject_id', 'shop_orders.id')->whereIn('payments.status', [...Payment::OPEN, Payment::PAID]))
            ->orderBy('created_at')->limit(20)->get();

        foreach ($unpaid as $order) {
            try {
                $this->payments->alone(self::TYPE, $order->id, function () use ($order): void {
                    // Not when the customer is paying at this very moment.
                    if ($this->payments->last(self::TYPE, $order->id)?->isOpen() !== true && $order->refresh()->payment_status === 'pending') {
                        $this->orders->expire($order);
                    }
                });
            } catch (PaymentException) {
                // In a minute again.
            }
        }
    }
}
