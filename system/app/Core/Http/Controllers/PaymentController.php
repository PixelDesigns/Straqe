<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Models\User;
use App\Core\Money\Price;
use App\Core\Payments\Gateways;
use App\Core\Payments\Payment;
use App\Core\Payments\PaymentException;
use App\Core\Payments\Payments;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The notifications of the providers, and the online payments of an order, a form … in the admin. */
final readonly class PaymentController
{
    public function __construct(private Payments $payments) {}

    /** Public, without a session. Anything but 200 makes the provider send it again later. */
    public function notify(Request $request, string $gateway, Gateways $gateways): Response
    {
        $provider = $gateways->get($gateway);

        try {
            return $provider !== null && $provider->isReady() && $this->payments->notified($provider, $gateway, $request)
                ? $provider->accepted($request)
                : response('', 400);
        } catch (PaymentException) {
            return response('', 503);
        }
    }

    public function check(Payment $payment, Gate $gate): RedirectResponse
    {
        $this->authorize($payment, $gate);

        return $this->try(fn () => $this->payments->refresh($payment), __('payments.checked'));
    }

    public function refund(Request $request, Payment $payment, Gate $gate): RedirectResponse
    {
        $this->authorize($payment, $gate);
        $request->validate(['amount' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/']], ['regex' => __('payments.errors.price')]);
        $amount = Price::parse($request->string('amount')->toString()) ?? 0;
        // "12.345" euros cannot be paid back.
        $step = 10 ** (4 - Price::CURRENCIES[$payment->currency]);
        /** @var User $user */
        $user = $request->user();

        return $this->try(function () use ($payment, $amount, $step, $user): void {
            if ($amount % $step !== 0) {
                throw new PaymentException((string) __('payments.errors.refund_digits'));
            }

            $this->payments->refund($payment, $amount, $user);
        }, __('payments.refund_sent'));
    }

    /** Whoever looks after what was paid. */
    private function authorize(Payment $payment, Gate $gate): void
    {
        $gate->authorize($this->payments->subject($payment->subject_type)->capability());
    }

    private function try(callable $task, string $done): RedirectResponse
    {
        try {
            $task();
        } catch (PaymentException $problem) {
            throw ValidationException::withMessages(['amount' => $problem->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $done]);

        return back();
    }
}
