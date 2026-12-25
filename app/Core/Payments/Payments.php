<?php

declare(strict_types=1);

namespace App\Core\Payments;

use App\Core\Models\User;
use App\Core\Money\Price;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Paying online (D-114, D-147): the orders of the shop, the sends of a form
 * and whatever a module registers. It is paid only when the provider itself
 * says so, asked from here, with the same reference, amount and currency;
 * hearing the same thing again changes nothing.
 */
final class Payments
{
    public const string NOTIFY_ROUTE = 'payments.notify';

    /** What is not paid by then is let go. */
    public const int KEPT_HOURS = 24;

    /** @var array<string, Closure(): PaymentSubject> */
    private array $subjects = [];

    public function __construct(private readonly Gateways $gateways) {}

    /** @param Closure(): PaymentSubject $subject made only when needed */
    public function register(string $type, Closure $subject): void
    {
        $this->subjects[$type] = $subject;
    }

    /** @throws PaymentException when its module is switched off */
    public function subject(string $type): PaymentSubject
    {
        return isset($this->subjects[$type]) ? $this->subjects[$type]() : throw new PaymentException($type);
    }

    /** May the customer start to pay (again)? */
    public function canPay(string $type, string $id): bool
    {
        $bill = $this->subject($type)->bill($id);

        return $bill !== null && $bill->amount > 0 && $this->gateways->takes($bill->gateway, $bill->currency)
            && ! in_array($this->last($type, $id)?->status, [Payment::PROCESSING, Payment::AUTHORIZED], true);
    }

    public function last(string $type, string $id): ?Payment
    {
        return $this->of($type, $id)->first();
    }

    /** @return Collection<int, Payment> the newest first */
    public function of(string $type, string $id): Collection
    {
        return Payment::query()->where('subject_type', $type)->where('subject_id', $id)->orderByDesc('id')->get();
    }

    /**
     * For the admin (components/payments/OnlinePayments.vue).
     *
     * @return list<array<string, mixed>>
     */
    public function listed(string $type, string $id): array
    {
        return array_values($this->of($type, $id)->map(fn (Payment $payment): array => [
            'id' => $payment->id,
            'gateway' => $payment->gateway,
            'status' => $payment->status,
            'is_test' => $payment->is_test,
            'transaction' => $payment->transaction_id ?? $payment->provider_id,
            'ref' => $payment->ref,
            'error' => $payment->error,
            'amount' => Price::format($payment->amount, $payment->currency),
            'refunded' => $payment->refunded === 0 ? null : Price::format($payment->refunded, $payment->currency),
            'remaining' => $payment->remaining() === 0 ? null : Price::decimal($payment->remaining()),
            'created_at' => $payment->created_at->toIso8601String(),
        ])->all());
    }

    /**
     * What it is about is deleted.
     *
     * @param  list<string>  $ids
     */
    public function forget(string $type, array $ids): void
    {
        Payment::query()->where('subject_type', $type)->whereIn('subject_id', $ids)->delete();
    }

    /**
     * @return string|null where the customer pays; null when there is nothing to pay (any more)
     *
     * @throws PaymentException
     */
    public function start(string $type, string $id): ?string
    {
        return $this->alone($type, $id, function () use ($type, $id): ?string {
            // The customer may have paid in another window.
            foreach ($this->of($type, $id)->where('status', Payment::STARTED) as $open) {
                $this->refresh($open);
            }

            $bill = $this->subject($type)->bill($id);
            $last = $this->last($type, $id);
            $gateway = $bill === null ? null : $this->gateways->get($bill->gateway);

            if ($bill === null || $gateway === null || ! $this->canPay($type, $id)) {
                return null;
            }

            // Back to the page that is still open, so there are never two to pay on.
            if ($last?->status === Payment::STARTED && $last->url !== null && $last->gateway === $bill->gateway && $last->is_test === $gateway->isTest() && $last->expires_at?->gt(now()->addMinutes(2)) === true) {
                return $last->url;
            }

            $payment = (new Payment)->forceFill([
                'subject_type' => $type,
                'subject_id' => $id,
                'gateway' => $bill->gateway,
                'ref' => "{$bill->number}-".Str::upper(Str::random(8)),
                'is_test' => $gateway->isTest(),
                'status' => Payment::STARTED,
                'amount' => $bill->amount,
                'currency' => $bill->currency,
            ]);
            $payment->save();

            try {
                $started = $gateway->start($payment, $bill, $this->subject($type)->backUrl($id), route(self::NOTIFY_ROUTE, $bill->gateway));
            } catch (PaymentException $problem) {
                $payment->forceFill(['status' => Payment::EXPIRED, 'error' => mb_substr($problem->getMessage(), 0, 200)])->save();

                throw $problem;
            }

            $payment->forceFill(['provider_id' => $started->providerId, 'url' => $started->url, 'expires_at' => $started->expiresAt])->save();

            return $started->url;
        });
    }

    /** The customer is back from the provider's page. */
    public function back(string $type, string $id, Request $request): void
    {
        // Asking the provider each time somebody reloads would be too much.
        RateLimiter::attempt("paid:{$type}:{$id}", 20, function () use ($type, $id, $request): void {
            $payment = $this->last($type, $id);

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

            // Signed, but only what the customer saw: it never makes anything paid.
            if ($told !== null && $told !== Payment::PAID) {
                Payment::query()->whereKey($payment->id)->whereIn('status', Payment::OPEN)->update(['status' => $told]);
            }
        }, 600);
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
            if (! RateLimiter::attempt("payment-notified:{$payment->id}", 20, fn (): bool => true, 600)) {
                throw new PaymentException((string) __('payments.errors.busy'));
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
        $this->alone($payment->subject_type, $payment->subject_id, function () use ($payment, $amount, $user): void {
            // A refund made on the provider's own page, or one whose answer got lost, counts too.
            $this->refresh($payment);
            $payment->refresh();

            if ($amount <= 0 || $amount > $payment->remaining()) {
                throw new PaymentException((string) __('payments.errors.refund_amount', ['amount' => Price::format($payment->remaining(), $payment->currency)]));
            }

            $this->gateway($payment)->refund($payment, $amount);
            $this->refunded($payment, $payment->refunded + $amount, $user);
        });
    }

    /** Every minute: what no notification came about. */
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
    }

    private function gateway(Payment $payment): Gateway
    {
        return $this->gateways->get($payment->gateway) ?? throw new PaymentException($payment->gateway);
    }

    private function settle(Payment $payment, State $state): void
    {
        $subject = $this->subject($payment->subject_type);
        $problem = DB::transaction(function () use ($payment, $state, $subject): ?string {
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

            return $subject->paid($payment);
        }, 3);

        if ($problem !== null) {
            $subject->problem($payment, $problem);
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

        // Nothing is left of it, and no other payment of the same thing has any.
        $isAll = Payment::query()->where('subject_type', $payment->subject_type)->where('subject_id', $payment->subject_id)->where('status', Payment::PAID)->whereColumn('refunded', '<', 'amount')->doesntExist();
        $this->subject($payment->subject_type)->refunded($payment, $new, $isAll, $user);
    }

    /**
     * Two clicks, or two people of the site: one after the other.
     *
     * @template T
     *
     * @param  callable(): T  $task
     * @return T
     *
     * @throws PaymentException
     */
    public function alone(string $type, string $id, callable $task): mixed
    {
        try {
            return Cache::lock("payment:{$type}:{$id}", 90)->block(15, $task(...));
        } catch (LockTimeoutException $error) {
            throw new PaymentException((string) __('payments.errors.busy'), previous: $error);
        }
    }
}
