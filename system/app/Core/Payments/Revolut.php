<?php

declare(strict_types=1);

namespace App\Core\Payments;

use App\Core\Money\Price;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response as Answer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Revolut's Hosted Checkout Page (D-154). Its notification only says "ask me": the state always comes from the API. */
final readonly class Revolut implements Gateway, Subscribes
{
    /** The answers look the way this version of the API has them. */
    private const string VERSION = '2026-10-06';

    private const array EVENTS = ['ORDER_COMPLETED', 'ORDER_AUTHORISED', 'ORDER_CANCELLED', 'ORDER_FAILED'];

    public function __construct(private GatewaySettings $settings) {}

    public function currencies(): array
    {
        return ['HUF', 'EUR', 'CZK', 'DKK', 'PLN', 'RON', 'SEK', 'USD'];
    }

    public function isReady(): bool
    {
        return $this->settings->secret('revolut_key') !== '';
    }

    public function isTest(): bool
    {
        return $this->settings->isTest('revolut');
    }

    public function start(Payment $payment, Bill $bill, string $back, string $notify): Started
    {
        $expires = now()->addMinutes(30);
        $answer = $this->call($payment->is_test, fn (PendingRequest $http): Answer => $http->post('orders', [
            'amount' => $this->cents($payment->amount),
            'currency' => $payment->currency,
            'description' => $bill->title,
            'capture_mode' => 'automatic',
            'expire_pending_after' => 'PT30M',
            'redirect_url' => $back,
            'merchant_order_data' => ['reference' => $payment->ref],
            'line_items' => $this->items($bill),
            ...($bill->email === '' ? [] : ['customer' => ['email' => $bill->email]]),
        ]));
        $id = $answer['id'] ?? null;
        $url = $answer['checkout_url'] ?? null;

        if (! is_string($id) || preg_match('/^[0-9a-f-]{32,36}$/i', $id) !== 1 || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new PaymentException('Revolut: checkout_url');
        }

        return new Started($id, $url, $expires);
    }

    public function state(Payment $payment): State
    {
        $answer = $this->call($payment->is_test, fn (PendingRequest $http): Answer => $http->get('orders/'.rawurlencode((string) $payment->provider_id)));

        return new State(
            match ($answer['state'] ?? null) {
                'pending' => Payment::STARTED,
                'authorised' => Payment::AUTHORIZED,
                'completed' => Payment::PAID,
                'cancelled' => Payment::CANCELLED,
                // Without a try it only ran out of time.
                'failed' => ($answer['payments'] ?? []) === [] ? Payment::EXPIRED : Payment::FAILED,
                default => Payment::PROCESSING,
            },
            is_string($ref = $answer['merchant_order_data']['reference'] ?? null) ? $ref : '',
            $this->amount($answer['amount'] ?? null),
            is_string($answer['currency'] ?? null) ? $answer['currency'] : '',
            $this->amount($answer['refunded_amount'] ?? null),
            $payment->provider_id,
        );
    }

    public function returned(Payment $payment, Request $request): ?string
    {
        return null;
    }

    public function refund(Payment $payment, int $amount): void
    {
        $answer = $this->call($payment->is_test, fn (PendingRequest $http): Answer => $http
            // Asked again after a lost answer it gives the same refund, not a second one.
            ->withHeaders(['Idempotency-Key' => "{$payment->ref}-refund-{$payment->refunded}-{$amount}"])
            ->post('orders/'.rawurlencode((string) $payment->provider_id).'/refund', ['amount' => $this->cents($amount), 'currency' => $payment->currency]));

        // A declined one may come with a "200 OK".
        if (! in_array($answer['state'] ?? null, ['pending', 'processing', 'authorised', 'completed'], true)) {
            $reason = $answer['payments'][0]['decline_reason'] ?? null;

            throw new PaymentException('Revolut: '.(is_string($reason) ? $reason : 'refund'));
        }
    }

    public function notified(Request $request): ?array
    {
        $id = $request->json('order_id');

        return is_string($id) && $id !== '' ? ['provider_id', $id] : null;
    }

    public function accepted(Request $request): Response
    {
        return response()->noContent();
    }

    public function subscribe(string $url): void
    {
        $known = $this->call($this->isTest(), fn (PendingRequest $http): Answer => $http->get('webhooks'));
        $list = is_array($known['webhooks'] ?? null) ? $known['webhooks'] : $known;

        if (! array_any($list, fn (mixed $row): bool => is_array($row) && ($row['url'] ?? null) === $url)) {
            $this->call($this->isTest(), fn (PendingRequest $http): Answer => $http->post('webhooks', ['url' => $url, 'events' => self::EVENTS]));
        }
    }

    /** @return list<array<string, mixed>> what is bought; one line when the lines do not give the amount to the cent */
    private function items(Bill $bill): array
    {
        $fits = $bill->items !== [] && array_sum(array_column($bill->items, 'total')) === $bill->amount && min(array_column($bill->items, 'unit')) >= 0;

        return array_map(fn (array $item): array => [
            'name' => mb_substr($item['name'], 0, 250),
            // Without lines it is a form or a booking.
            'type' => $bill->items === [] ? 'service' : 'physical',
            'quantity' => ['value' => $item['quantity']],
            'unit_price_amount' => $this->cents($item['unit']),
            'total_amount' => $this->cents($item['total']),
        ], $fits ? $bill->items : [['name' => $bill->title, 'description' => '', 'quantity' => 1, 'unit' => $bill->amount, 'total' => $bill->amount]]);
    }

    /**
     * @param  Closure(PendingRequest): Answer  $send
     * @return array<mixed>
     */
    private function call(bool $isTest, Closure $send): array
    {
        try {
            $response = $send(Http::baseUrl($isTest ? 'https://sandbox-merchant.revolut.com/api/' : 'https://merchant.revolut.com/api/')
                ->withToken($this->settings->secret('revolut_key'))->withHeaders(['Revolut-Api-Version' => self::VERSION])
                ->withOptions(['allow_redirects' => false])->asJson()->acceptJson()->connectTimeout(5)->timeout(12));
            $answer = $response->json();
        } catch (Throwable $error) {
            throw new PaymentException('Revolut: '.class_basename($error), previous: $error);
        }

        if (! is_array($answer) || ! $response->successful()) {
            $code = is_array($answer) ? $answer['code'] ?? null : null;

            throw new PaymentException('Revolut: '.(is_string($code) ? $code : "HTTP {$response->status()}"));
        }

        return $answer;
    }

    /** Hundredths, of the forint too (ISO 4217). */
    private function cents(int $amount): int
    {
        return intdiv($amount, intdiv(Price::UNIT, 100));
    }

    private function amount(mixed $cents): int
    {
        return is_int($cents) ? $cents * intdiv(Price::UNIT, 100) : 0;
    }
}
