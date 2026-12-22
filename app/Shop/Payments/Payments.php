<?php

declare(strict_types=1);

namespace App\Shop\Payments;

use App\Content\PublicUrls;
use App\Core\Activity\ActivityLogger;
use App\Core\Language\AdminLanguage;
use App\Core\Models\User;
use App\Shop\Checkout\Methods;
use App\Shop\Mail\PaymentProblemMail;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderService;
use App\Shop\ShopSettings;
use App\Shop\Storefront\ShopPages;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Paying an order online (M15.5, D-114). An order is paid only when the
 * provider itself says so, asked from here, with the same reference, amount
 * and currency; hearing the same thing again changes nothing.
 */
final readonly class Payments
{
    public const string NOTIFY_ROUTE = 'shop.payments.notify';

    /** An order that is not paid online by then is cancelled, and its items go back to the stock. */
    public const int KEPT_HOURS = 24;

    public function __construct(private Gateways $gateways, private OrderService $orders, private ShopSettings $shop, private PublicUrls $urls, private ActivityLogger $log) {}

    /** May the customer start to pay (again)? */
    public function canPay(Order $order): bool
    {
        return Methods::isOnline($order->payment_key)
            && $order->payment_status === 'pending' && $order->status !== 'cancelled' && $order->anonymized_at === null
            && $this->gateways->takes($order->payment_key, $order->currency)
            && ! in_array($this->last($order)?->status, [Payment::PROCESSING, Payment::AUTHORIZED], true);
    }

    public function last(Order $order): ?Payment
    {
        return Payment::query()->where('order_id', $order->id)->orderByDesc('id')->first();
    }

    /**
     * @return string|null where the customer pays; null when there is nothing to pay (any more)
     *
     * @throws PaymentException
     */
    public function start(Order $order): ?string
    {
        return $this->alone($order, function () use ($order): ?string {
            // The customer may have paid in another window.
            foreach (Payment::query()->where('order_id', $order->id)->where('status', Payment::STARTED)->get() as $open) {
                $this->refresh($open);
            }

            $order->refresh();
            $last = $this->last($order);
            $gateway = $this->gateways->get($order->payment_key);

            if ($gateway === null || ! $this->canPay($order)) {
                return null;
            }

            // Back to the page that is still open, so there are never two to pay on.
            if ($last?->status === Payment::STARTED && $last->url !== null && $last->is_test === $gateway->isTest() && $last->expires_at?->gt(now()->addMinutes(2)) === true) {
                return $last->url;
            }

            $payment = (new Payment)->forceFill([
                'order_id' => $order->id,
                'gateway' => $order->payment_key,
                'ref' => "{$order->number}-".Str::upper(Str::random(8)),
                'is_test' => $gateway->isTest(),
                'status' => Payment::STARTED,
                'amount' => $order->total_gross,
                'currency' => $order->currency,
            ]);
            $payment->save();

            try {
                $started = $gateway->start($payment, $order, $this->backUrl($order), route(self::NOTIFY_ROUTE, $order->payment_key));
            } catch (PaymentException $problem) {
                $payment->forceFill(['status' => Payment::EXPIRED, 'error' => mb_substr($problem->getMessage(), 0, 200)])->save();

                throw $problem;
            }

            $payment->forceFill(['provider_id' => $started->providerId, 'url' => $started->url, 'expires_at' => $started->expiresAt])->save();

            return $started->url;
        });
    }

    /** The customer is back from the provider's page. */
    public function back(Order $order, Request $request): void
    {
        $payment = $this->last($order);

        if ($payment === null || ! $payment->isOpen()) {
            return;
        }

        try {
            $this->refresh($payment);
        } catch (PaymentException) {
            // Its notification, or the cron, will tell.
        }

        $payment->refresh();
        $told = $payment->isOpen() ? $this->gateway($payment)->returned($payment, $request) : null;

        // Signed, but only what the customer saw: it never makes an order paid.
        if ($told !== null && $told !== Payment::PAID) {
            Payment::query()->whereKey($payment->id)->whereIn('status', Payment::OPEN)->update(['status' => $told]);
        }
    }

    /**
     * What a provider sent. Only which payment it is about counts.
     *
     * @return bool false when it did not come from the provider
     *
     * @throws PaymentException when the provider cannot be asked: it has to send it again
     */
    public function notified(Gateway $gateway, string $key, Request $request): bool
    {
        $about = $gateway->notified($request);

        if ($about === null) {
            return false;
        }

        $payment = Payment::query()->where('gateway', $key)->where($about[0], $about[1])->first();

        if ($payment !== null) {
            // Every one of them asks the provider: nobody may have that done without end.
            if (! RateLimiter::attempt("shop-notified:{$payment->id}", 20, fn (): bool => true, 600)) {
                throw new PaymentException((string) __('shop.errors.payment_busy'));
            }

            $this->refresh($payment);
        }

        return true;
    }

    /** @throws PaymentException */
    public function refresh(Payment $payment): void
    {
        if ($payment->provider_id === null) {
            return;
        }

        $payment->forceFill(['checked_at' => now()])->save();
        $this->settle($payment, $this->gateway($payment)->state($payment));
    }

    /**
     * Gives the money back, or a part of it.
     *
     * @throws PaymentException
     */
    public function refund(Payment $payment, int $amount, User $user): void
    {
        $this->alone($payment->order, function () use ($payment, $amount, $user): void {
            // A refund made on the provider's own page, or one whose answer got lost, counts too.
            $this->refresh($payment);
            $payment->refresh();

            if ($amount <= 0 || $amount > $payment->remaining()) {
                throw new PaymentException((string) __('shop.errors.refund_amount', ['amount' => $payment->order->price($payment->remaining(), app()->getLocale())]));
            }

            $this->gateway($payment)->refund($payment, $amount);
            $this->refunded($payment, $payment->refunded + $amount, $user);
        });
    }

    /** Every minute: what no notification came about, and the orders nobody paid. */
    public function sweep(): void
    {
        $open = Payment::query()->whereIn('status', Payment::OPEN)
            ->whereBetween('created_at', [now()->subDays(14), now()->subMinutes(10)])
            // The providers do not like to be asked all the time.
            ->where(fn (Builder $query) => $query->whereNull('checked_at')->orWhere('checked_at', '<', now()->subMinutes(30)))
            ->orderBy('checked_at')->limit(3)->get();

        foreach ($open as $payment) {
            try {
                $this->refresh($payment);
            } catch (PaymentException $problem) {
                // Its page is long closed, and nobody can tell more (the key was changed).
                if ($payment->status === Payment::STARTED && $payment->created_at->lt(now()->subHours(self::KEPT_HOURS))) {
                    $payment->forceFill(['status' => Payment::EXPIRED, 'error' => mb_substr($problem->getMessage(), 0, 200)])->save();
                }
            }
        }

        $unpaid = Order::query()->whereIn('payment_key', Methods::ONLINE)->where('status', 'new')->where('payment_status', 'pending')->whereNull('anonymized_at')
            ->where('created_at', '<', now()->subHours(self::KEPT_HOURS))
            ->whereNotExists(fn ($query) => $query->from('shop_payments')->whereColumn('shop_payments.order_id', 'shop_orders.id')->whereIn('shop_payments.status', [...Payment::OPEN, Payment::PAID]))
            ->orderBy('created_at')->limit(20)->get();

        foreach ($unpaid as $order) {
            try {
                $this->alone($order, function () use ($order): void {
                    // Not when the customer is paying at this very moment.
                    if ($this->last($order)?->isOpen() !== true && $order->refresh()->payment_status === 'pending') {
                        $this->orders->expire($order);
                    }
                });
            } catch (PaymentException) {
                // In a minute again.
            }
        }
    }

    private function gateway(Payment $payment): Gateway
    {
        return $this->gateways->get($payment->gateway) ?? throw new PaymentException($payment->gateway);
    }

    private function settle(Payment $payment, State $state): void
    {
        $problem = DB::transaction(function () use ($payment, $state): ?string {
            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $payment->setRawAttributes(Payment::query()->lockForUpdate()->findOrFail($payment->id)->getAttributes(), sync: true);

            // Paid stays paid: from there only the refunds move.
            if ($payment->status === Payment::PAID || $state->status === $payment->status) {
                return null;
            }

            // What the customer came back with is newer than that.
            if ($state->status === Payment::STARTED && ! $payment->isOpen()) {
                return null;
            }

            $matches = $state->ref === $payment->ref && $state->amount === $payment->amount && ($state->currency ?? $payment->currency) === $payment->currency;

            if ($state->status === Payment::PAID && ! $matches) {
                $isNew = $payment->error !== 'mismatch';
                $payment->forceFill(['status' => Payment::PROCESSING, 'error' => 'mismatch'])->save();

                return $isNew ? 'mismatch' : null;
            }

            $payment->forceFill(['status' => $state->status, 'transaction_id' => $state->transactionId ?? $payment->transaction_id, 'error' => $state->error])->save();

            if ($state->status !== Payment::PAID) {
                return null;
            }

            $payment->forceFill(['transaction_id' => $state->transactionId ?? $payment->provider_id])->save();

            // The money came, but not as it should have: a person has to look at it.
            if ($order->payment_status !== 'pending') {
                return 'twice';
            }

            $this->orders->paid($order);

            return $order->status === 'cancelled' ? 'cancelled' : null;
        }, 3);

        if ($problem !== null) {
            $this->orders->note($payment->order, 'payment_problem', $problem, null);

            if ($this->shop->notify() !== '') {
                Mail::to($this->shop->notify())->locale(app(AdminLanguage::class)->ofAddress($this->shop->notify()))->queue(new PaymentProblemMail($payment->order_id, $problem));
            }
        }

        // Given back on the provider's own page.
        if ($payment->status === Payment::PAID && $state->refunded > $payment->refunded) {
            $this->refunded($payment, $state->refunded, null);
        }
    }

    /** @param int $total of all the refunds until now */
    private function refunded(Payment $payment, int $total, ?User $user): void
    {
        $new = DB::transaction(function () use ($payment, $total): int {
            $payment->setRawAttributes(Payment::query()->lockForUpdate()->findOrFail($payment->id)->getAttributes(), sync: true);
            $new = min($total, $payment->amount) - $payment->refunded;

            if ($new > 0) {
                $payment->forceFill(['refunded' => $payment->refunded + $new])->save();
            }

            return $new;
        });

        // The notification of the same refund was faster.
        if ($new <= 0) {
            return;
        }

        $order = $payment->order()->firstOrFail();
        $amount = $order->price($new);
        $this->orders->note($order, 'refund', $amount, $user);
        $this->log->log('order.refund', $order, ['name' => $order->number, 'amount' => $amount], $user);
        $this->orders->tell($order, 'refunded', $user, $amount);

        // Nothing is left of it, and no other payment of the order has any.
        if (Payment::query()->where('order_id', $order->id)->where('status', Payment::PAID)->whereColumn('refunded', '<', 'amount')->doesntExist()) {
            $this->orders->setPaymentStatus($order, 'refunded', $user);
        }
    }

    private function backUrl(Order $order): string
    {
        return url($this->urls->to('/'.ShopPages::ORDER."/{$order->token}/".ShopPages::PAY, $order->locale));
    }

    /**
     * Two clicks, or two people of the shop: one after the other.
     *
     * @template T
     *
     * @param  callable(): T  $task
     * @return T
     *
     * @throws PaymentException
     */
    private function alone(Order $order, callable $task): mixed
    {
        try {
            return Cache::lock("shop-payment:{$order->id}", 90)->block(15, $task(...));
        } catch (LockTimeoutException $error) {
            throw new PaymentException((string) __('shop.errors.payment_busy'), previous: $error);
        }
    }
}
