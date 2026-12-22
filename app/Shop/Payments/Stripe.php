<?php

declare(strict_types=1);

namespace App\Shop\Payments;

use App\Shop\Orders\Order;
use App\Shop\Pricing\Price;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response as Answer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Stripe Checkout: its own page, with the payment methods switched on in the Stripe account. */
final readonly class Stripe implements Gateway
{
    /** The answers look the way this version of the API has them. */
    private const string VERSION = '2026-12-16.endive';

    /** Of the notifications; an older one may be a copy. */
    private const int TOLERANCE_SECONDS = 300;

    /** Of its own page; any other language follows the browser. */
    private const array LOCALES = ['bg', 'cs', 'da', 'de', 'el', 'en', 'es', 'et', 'fi', 'fr', 'hr', 'hu', 'it', 'ja', 'lt', 'lv', 'nl', 'pl', 'pt', 'ro', 'ru', 'sk', 'sl', 'sv', 'tr', 'zh'];

    public function __construct(private GatewaySettings $settings) {}

    public function currencies(): array
    {
        return array_keys(Price::CURRENCIES);
    }

    public function isReady(): bool
    {
        return $this->settings->secret('stripe_key') !== '';
    }

    /** The key itself tells it. */
    public function isTest(): bool
    {
        return preg_match('/^[sr]k_live_/', $this->settings->secret('stripe_key')) !== 1;
    }

    public function start(Payment $payment, Order $order, string $back, string $notify): Started
    {
        // Half an hour is the least it takes; a minute more, for the clocks.
        $expires = now()->addMinutes(31);
        $language = substr($order->locale, 0, 2);
        $name = (string) __('shop_public.order.title', ['number' => $order->number], $order->locale);
        $answer = $this->call(fn (PendingRequest $http): Answer => $http->withHeaders(['Idempotency-Key' => $payment->ref])->post('checkout/sessions', [
            'mode' => 'payment',
            'client_reference_id' => $payment->ref,
            'customer_email' => $order->email,
            'locale' => in_array($language, self::LOCALES, true) ? $language : 'auto',
            'success_url' => $back,
            'cancel_url' => $back,
            'expires_at' => $expires->getTimestamp(),
            // Paid in what the order is in.
            'adaptive_pricing' => ['enabled' => 'false'],
            // One line, so the total is to the cent what the order has.
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => strtolower($payment->currency), 'unit_amount' => $this->cents($payment->amount), 'product_data' => ['name' => $name]]]],
            'payment_intent_data' => ['description' => $name, 'metadata' => ['payment' => $payment->ref]],
        ]));
        $id = $answer['id'] ?? null;
        $url = $answer['url'] ?? null;

        if (! is_string($id) || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new PaymentException('Stripe: url');
        }

        return new Started($id, $url, $expires);
    }

    public function state(Payment $payment): State
    {
        $answer = $this->session($payment);
        $intent = is_array($answer['payment_intent'] ?? null) ? $answer['payment_intent'] : [];
        $charge = is_array($intent['latest_charge'] ?? null) ? $intent['latest_charge'] : [];

        return new State(
            match (true) {
                ($answer['status'] ?? null) === 'open' => Payment::STARTED,
                ($answer['status'] ?? null) === 'expired' => Payment::EXPIRED,
                ($answer['payment_status'] ?? null) === 'paid' => Payment::PAID,
                // A bank transfer that did not come through.
                in_array($intent['status'] ?? null, ['requires_payment_method', 'canceled'], true) => Payment::FAILED,
                default => Payment::PROCESSING,
            },
            is_string($answer['client_reference_id'] ?? null) ? $answer['client_reference_id'] : '',
            $this->amount($answer['amount_total'] ?? null),
            strtoupper(is_string($answer['currency'] ?? null) ? $answer['currency'] : ''),
            $this->amount($charge['amount_refunded'] ?? null),
            is_string($intent['id'] ?? null) ? $intent['id'] : null,
        );
    }

    public function returned(Payment $payment, Request $request): ?string
    {
        return null;
    }

    public function refund(Payment $payment, int $amount): void
    {
        $intent = $this->session($payment)['payment_intent']['id'] ?? null;

        if (! is_string($intent)) {
            throw new PaymentException('Stripe: payment_intent');
        }

        $answer = $this->call(fn (PendingRequest $http): Answer => $http
            // Asked again after a lost answer it gives the same refund, not a second one.
            ->withHeaders(['Idempotency-Key' => "{$payment->ref}-refund-{$payment->refunded}-{$amount}"])
            ->post('refunds', ['payment_intent' => $intent, 'amount' => $this->cents($amount)]));

        if (in_array($answer['status'] ?? null, ['failed', 'canceled', null], true)) {
            throw new PaymentException('Stripe: '.(is_string($answer['failure_reason'] ?? null) ? $answer['failure_reason'] : 'refund'));
        }
    }

    public function notified(Request $request): ?array
    {
        if (! $this->isSigned($request->getContent(), (string) $request->header('Stripe-Signature'))) {
            return null;
        }

        $ref = $request->json('data.object.client_reference_id') ?? $request->json('data.object.metadata.payment');

        // Another event of the same account: signed, but nothing of ours.
        return ['ref', is_string($ref) ? $ref : ''];
    }

    public function accepted(Request $request): Response
    {
        return response('');
    }

    private function isSigned(string $body, string $header): bool
    {
        $secret = $this->settings->secret('stripe_webhook');
        $time = preg_match('/(?:^|,)t=(\d{1,12})(?:,|$)/', $header, $match) === 1 ? $match[1] : '';

        if ($secret === '' || $time === '' || abs(now()->getTimestamp() - (int) $time) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$time}.{$body}", $secret);
        preg_match_all('/(?:^|,)v1=([0-9a-f]{64})(?=,|$)/', $header, $signatures);

        // Two while the secret is being changed.
        return array_any($signatures[1], fn (string $signature): bool => hash_equals($expected, $signature));
    }

    /** @return array<mixed> */
    private function session(Payment $payment): array
    {
        return $this->call(fn (PendingRequest $http): Answer => $http->get('checkout/sessions/'.rawurlencode((string) $payment->provider_id), ['expand' => ['payment_intent.latest_charge']]));
    }

    /**
     * @param  Closure(PendingRequest): Answer  $send
     * @return array<mixed>
     */
    private function call(Closure $send): array
    {
        try {
            $response = $send(Http::baseUrl('https://api.stripe.com/v1/')->withToken($this->settings->secret('stripe_key'))->withHeaders(['Stripe-Version' => self::VERSION])
                ->withOptions(['allow_redirects' => false])->asForm()->acceptJson()->connectTimeout(5)->timeout(12));
            $answer = $response->json();
        } catch (Throwable $error) {
            throw new PaymentException('Stripe: '.class_basename($error), previous: $error);
        }

        if (! is_array($answer) || ! $response->successful()) {
            $code = is_array($answer) ? $answer['error']['code'] ?? $answer['error']['type'] ?? null : null;

            throw new PaymentException('Stripe: '.(is_string($code) ? $code : "HTTP {$response->status()}"));
        }

        return $answer;
    }

    /** Of every currency of the shop Stripe counts the hundredths, of the forint too. */
    private function cents(int $amount): int
    {
        return intdiv($amount, 100);
    }

    private function amount(mixed $cents): int
    {
        return is_int($cents) ? $cents * 100 : 0;
    }
}
