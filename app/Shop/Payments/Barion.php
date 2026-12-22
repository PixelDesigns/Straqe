<?php

declare(strict_types=1);

namespace App\Shop\Payments;

use App\Shop\Orders\Order;
use App\Shop\Orders\OrderLine;
use App\Shop\Pricing\Price;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response as Answer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Barion Smart Gateway. Its notification only says "ask me": the state always comes from the API. */
final readonly class Barion implements Gateway
{
    private const array LOCALES = ['hu' => 'hu-HU', 'en' => 'en-US', 'de' => 'de-DE', 'sl' => 'sl-SI', 'sk' => 'sk-SK', 'fr' => 'fr-FR', 'cs' => 'cs-CZ', 'el' => 'el-GR', 'es' => 'es-ES', 'hr' => 'hr-HR', 'ro' => 'ro-RO', 'pl' => 'pl-PL', 'it' => 'it-IT', 'bg' => 'bg-BG'];

    private const array STATES = [
        'Prepared' => Payment::STARTED, 'Started' => Payment::STARTED,
        'Canceled' => Payment::CANCELLED, 'Failed' => Payment::FAILED, 'Expired' => Payment::EXPIRED, 'Succeeded' => Payment::PAID,
    ];

    public function __construct(private GatewaySettings $settings) {}

    public function currencies(): array
    {
        return ['HUF', 'EUR', 'USD', 'CZK', 'RON', 'PLN'];
    }

    public function isReady(): bool
    {
        return $this->settings->text('barion', 'payee') !== '' && $this->settings->secret('barion_key') !== '';
    }

    public function isTest(): bool
    {
        return $this->settings->isTest('barion');
    }

    public function start(Payment $payment, Order $order, string $back, string $notify): Started
    {
        $expires = now()->addMinutes(30);
        $answer = $this->call($payment, fn (PendingRequest $http): Answer => $http->post('/v2/Payment/Start', [
            'PaymentType' => 'Immediate',
            'PaymentWindow' => '00:30:00',
            'FundingSources' => ['All'],
            'PaymentRequestId' => $payment->ref,
            'OrderNumber' => $order->number,
            'PayerHint' => $order->email,
            'CardHolderNameHint' => mb_substr($order->name, 0, 45),
            'Locale' => self::LOCALES[substr($order->locale, 0, 2)] ?? 'en-US',
            'Currency' => $payment->currency,
            'RedirectUrl' => $back,
            'CallbackUrl' => $notify,
            'Transactions' => [[
                'POSTransactionId' => $payment->ref,
                'Payee' => $this->settings->text('barion', 'payee'),
                'Total' => $this->number($payment->amount),
                // A discount is no item of Barion's: then the order is one.
                'Items' => $order->lines->contains(fn (OrderLine $line): bool => $line->sign() < 0) ? [[
                    'Name' => (string) __('shop_public.pay.order', ['number' => $order->number]),
                    'Description' => (string) __('shop_public.pay.order', ['number' => $order->number]),
                    'Quantity' => 1,
                    'Unit' => 'db',
                    'UnitPrice' => $this->number($order->total_gross),
                    'ItemTotal' => $this->number($order->total_gross),
                ]] : $order->lines->map(fn (OrderLine $line): array => [
                    'Name' => mb_substr($line->name, 0, 250),
                    'Description' => mb_substr(trim("{$line->name} {$line->variant}"), 0, 500),
                    'Quantity' => $line->quantity,
                    'Unit' => 'db',
                    'UnitPrice' => $this->number($line->unit_gross),
                    'ItemTotal' => $this->number($line->line_gross),
                ])->values()->all(),
            ]],
        ]));
        $id = $answer['PaymentId'] ?? null;

        if (! is_string($id) || preg_match('/^[0-9a-f-]{32,36}$/i', $id) !== 1) {
            throw new PaymentException('Barion: PaymentId');
        }

        return new Started($id, ($payment->is_test ? 'https://secure.test.barion.com/Pay?id=' : 'https://secure.barion.com/Pay?id=').$id, $expires);
    }

    public function state(Payment $payment): State
    {
        $answer = $this->details($payment);
        $transactions = $this->transactions($answer);
        $own = $this->own($payment, $transactions);
        // Barion's "Total" goes down with the refunds: the transaction keeps what was paid.
        $refunds = array_filter($transactions, fn (array $row): bool => $own !== null && ($row['RelatedId'] ?? null) === $own['TransactionId']
            && str_starts_with((string) ($row['TransactionType'] ?? ''), 'Refund') && ($row['Status'] ?? null) === 'Succeeded');

        return new State(
            self::STATES[$answer['Status'] ?? ''] ?? Payment::PROCESSING,
            is_string($answer['PaymentRequestId'] ?? null) ? $answer['PaymentRequestId'] : '',
            $this->amount($own['Total'] ?? $answer['Total'] ?? 0),
            is_string($answer['Currency'] ?? null) ? $answer['Currency'] : '',
            array_sum(array_map(fn (array $row): int => $this->amount($row['Total'] ?? 0), $refunds)),
            $payment->provider_id,
        );
    }

    public function returned(Payment $payment, Request $request): ?string
    {
        return null;
    }

    public function refund(Payment $payment, int $amount): void
    {
        $own = $this->own($payment, $this->transactions($this->details($payment)));

        if ($own === null) {
            throw new PaymentException('Barion: TransactionId');
        }

        $answer = $this->call($payment, fn (PendingRequest $http): Answer => $http->post('/v2/Payment/Refund', [
            'PaymentId' => $payment->provider_id,
            'TransactionsToRefund' => [['TransactionId' => $own['TransactionId'], 'POSTransactionId' => $payment->ref, 'AmountToRefund' => $this->number($amount)]],
        ]));
        $done = $answer['RefundedTransactions'][0]['Status'] ?? null;

        if ($done !== 'Succeeded') {
            throw new PaymentException('Barion: '.(is_string($done) ? $done : 'Refund'));
        }
    }

    public function notified(Request $request): ?array
    {
        $id = $request->input('paymentId', $request->input('PaymentId'));

        return is_string($id) && $id !== '' ? ['provider_id', $id] : null;
    }

    public function accepted(Request $request): Response
    {
        return response('');
    }

    /** @return array<mixed> */
    private function details(Payment $payment): array
    {
        return $this->call($payment, fn (PendingRequest $http): Answer => $http->get("/v4/Payment/{$payment->provider_id}/PaymentState"));
    }

    /**
     * @param  Closure(PendingRequest): Answer  $send
     * @return array<mixed>
     */
    private function call(Payment $payment, Closure $send): array
    {
        try {
            $response = $send(Http::baseUrl($payment->is_test ? 'https://api.test.barion.com' : 'https://api.barion.com')
                ->withHeaders(['x-pos-key' => $this->settings->secret('barion_key')])
                ->withOptions(['allow_redirects' => false])->acceptJson()->connectTimeout(5)->timeout(12));
            $answer = $response->json();
        } catch (Throwable $error) {
            throw new PaymentException('Barion: '.class_basename($error), previous: $error);
        }

        $problem = is_array($answer) ? ($answer['Errors'][0] ?? null) : null;

        if (! is_array($answer) || $problem !== null || ! $response->successful()) {
            throw new PaymentException('Barion: '.(is_array($problem) && is_string($problem['ErrorCode'] ?? null) ? $problem['ErrorCode'] : "HTTP {$response->status()}"));
        }

        return $answer;
    }

    /**
     * @param  array<mixed>  $answer
     * @return list<array<string, mixed>>
     */
    private function transactions(array $answer): array
    {
        return array_values(array_filter((array) ($answer['Transactions'] ?? []), is_array(...)));
    }

    /**
     * The payment itself, not its refunds and fees.
     *
     * @param  list<array<string, mixed>>  $transactions
     * @return array<string, mixed>|null
     */
    private function own(Payment $payment, array $transactions): ?array
    {
        return array_find($transactions, fn (array $row): bool => ($row['POSTransactionId'] ?? null) === $payment->ref && ($row['RelatedId'] ?? null) === null);
    }

    /** Only for the JSON: 12.5; nothing is counted with it. */
    private function number(int $amount): float|int
    {
        return $amount % Price::UNIT === 0 ? intdiv($amount, Price::UNIT) : (float) Price::decimal($amount);
    }

    private function amount(mixed $number): int
    {
        return is_numeric($number) ? (int) round(abs((float) $number) * Price::UNIT) : 0;
    }
}
