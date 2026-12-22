<?php

declare(strict_types=1);

namespace App\Shop\Payments;

use App\Shop\Orders\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** A provider of online payment. The card is always typed on its own page, never on ours. */
interface Gateway
{
    /** @return list<string> of the shop's currencies the ones it takes */
    public function currencies(): array;

    /** Everything is filled in that it needs. */
    public function isReady(): bool;

    /** No real money moves. */
    public function isTest(): bool;

    /**
     * @param  string  $back  where the customer returns
     * @param  string  $notify  where the provider tells what happened
     *
     * @throws PaymentException
     */
    public function start(Payment $payment, Order $order, string $back, string $notify): Started;

    /**
     * Asks the provider; what came in a notification or an address is never believed.
     *
     * @throws PaymentException
     */
    public function state(Payment $payment): State;

    /**
     * @return string|null the status the customer comes back with, when it is signed and may be ahead of state()
     */
    public function returned(Payment $payment, Request $request): ?string;

    /** @throws PaymentException */
    public function refund(Payment $payment, int $amount): void;

    /** @return array{string, string}|null the "ref" or the "provider_id" of the payment it is about; null when it did not come from the provider */
    public function notified(Request $request): ?array;

    /** What the provider wants to hear when its notification was taken. */
    public function accepted(Request $request): Response;
}
