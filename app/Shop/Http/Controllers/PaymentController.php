<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Core\Models\User;
use App\Shop\Payments\Gateways;
use App\Shop\Payments\Payment;
use App\Shop\Payments\PaymentException;
use App\Shop\Payments\Payments;
use App\Shop\Pricing\Price;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The notifications of the providers, and the online payments of an order in the admin. */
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

    public function check(Payment $payment): RedirectResponse
    {
        return $this->try(fn () => $this->payments->refresh($payment), __('shop.payment_checked'));
    }

    public function refund(Request $request, Payment $payment): RedirectResponse
    {
        $request->validate(['amount' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/']], ['regex' => __('shop.errors.price')]);
        $amount = Price::parse($request->string('amount')->toString()) ?? 0;
        // "12.345" euros cannot be paid back.
        $step = 10 ** (4 - Price::CURRENCIES[$payment->currency]);
        /** @var User $user */
        $user = $request->user();

        return $this->try(function () use ($payment, $amount, $step, $user): void {
            if ($amount % $step !== 0) {
                throw new PaymentException((string) __('shop.errors.refund_digits'));
            }

            $this->payments->refund($payment, $amount, $user);
        }, __('shop.refund_sent'));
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
