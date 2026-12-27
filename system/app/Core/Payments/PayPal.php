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

/**
 * PayPal's Orders API (D-154). The customer only approves the payment on its
 * page; the money moves when it is captured from here, which state() does.
 * Its notification only says "ask me".
 */
final class PayPal implements Gateway, Subscribes
{
    private const array EVENTS = ['CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.PENDING', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.REFUNDED'];

    /** Of its pages; another language follows the customer's account. */
    private const array LOCALES = ['cs' => 'cs-CZ', 'da' => 'da-DK', 'de' => 'de-DE', 'el' => 'el-GR', 'en' => 'en-GB', 'es' => 'es-ES', 'fr' => 'fr-FR', 'hu' => 'hu-HU', 'it' => 'it-IT', 'nl' => 'nl-NL', 'pl' => 'pl-PL', 'pt' => 'pt-PT', 'sk' => 'sk-SK', 'sv' => 'sv-SE'];

    /** For the calls of one request; it is never stored. */
    private ?string $token = null;

    public function __construct(private readonly GatewaySettings $settings) {}

    public function currencies(): array
    {
        return ['HUF', 'EUR', 'CZK', 'DKK', 'PLN', 'SEK', 'USD'];
    }

    public function isReady(): bool
    {
        return $this->settings->text('paypal', 'client') !== '' && $this->settings->secret('paypal_key') !== '';
    }

    public function isTest(): bool
    {
        return $this->settings->isTest('paypal');
    }

    public function start(Payment $payment, Bill $bill, string $back, string $notify): Started
    {
        // PayPal keeps an order that is not approved for three hours.
        $expires = now()->addHours(3);
        $language = self::LOCALES[substr($bill->locale, 0, 2)] ?? null;
        $answer = $this->call($payment->is_test, fn (PendingRequest $http): Answer => $http->withHeaders(['PayPal-Request-Id' => $payment->ref])->post('v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'custom_id' => $payment->ref,
                'invoice_id' => $payment->ref,
                'description' => mb_substr($bill->title, 0, 127),
                'amount' => $this->money($payment->amount, $payment->currency),
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'return_url' => $back,
                'cancel_url' => $back,
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
                // Nothing that takes days to arrive.
                'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED',
                ...($language === null ? [] : ['locale' => $language]),
            ]]],
        ]));
        $id = $answer['id'] ?? null;
        $link = array_find((array) ($answer['links'] ?? []), fn (mixed $link): bool => is_array($link) && in_array($link['rel'] ?? null, ['payer-action', 'approve'], true));
        $url = $link['href'] ?? null;

        if (! is_string($id) || preg_match('/^[A-Z0-9]{8,40}$/', $id) !== 1 || ! is_string($url) || preg_match('#^https://www\.(sandbox\.)?paypal\.com/#', $url) !== 1) {
            throw new PaymentException('PayPal: payer-action');
        }

        return new Started($id, $url, $expires);
    }

    public function state(Payment $payment): State
    {
        $order = $this->order($payment);

        if ($order === null) {
            return new State(Payment::EXPIRED, $payment->ref, $payment->amount, $payment->currency);
        }

        $error = null;

        // One that is over here (paid another way) is not captured any more: PayPal lets it go.
        if (($order['status'] ?? null) === 'APPROVED' && $payment->isOpen()) {
            $error = $this->capture($payment);
            $order = $this->order($payment) ?? $order;
        }

        $unit = $order['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? null;
        $paid = is_array($capture) ? $capture : [];
        $refunds = array_filter((array) ($unit['payments']['refunds'] ?? []), fn (mixed $refund): bool => is_array($refund) && in_array($refund['status'] ?? null, ['COMPLETED', 'PENDING'], true));

        return new State(
            match (true) {
                in_array($paid['status'] ?? null, ['COMPLETED', 'PARTIALLY_REFUNDED', 'REFUNDED'], true) => Payment::PAID,
                in_array($paid['status'] ?? null, ['DECLINED', 'FAILED'], true), $error !== null => Payment::FAILED,
                $paid !== [] => Payment::PROCESSING,
                ($order['status'] ?? null) === 'VOIDED' => Payment::CANCELLED,
                default => Payment::STARTED,
            },
            is_string($ref = $paid['custom_id'] ?? $unit['custom_id'] ?? null) ? $ref : '',
            $this->amount($paid['amount']['value'] ?? $unit['amount']['value'] ?? null),
            is_string($currency = $paid['amount']['currency_code'] ?? $unit['amount']['currency_code'] ?? null) ? $currency : '',
            array_sum(array_map(fn (array $refund): int => $this->amount($refund['amount']['value'] ?? null), $refunds)),
            is_string($paid['id'] ?? null) ? $paid['id'] : null,
            $error,
        );
    }

    public function returned(Payment $payment, Request $request): ?string
    {
        return null;
    }

    public function refund(Payment $payment, int $amount): void
    {
        $capture = $this->order($payment)['purchase_units'][0]['payments']['captures'][0]['id'] ?? null;

        if (! is_string($capture)) {
            throw new PaymentException('PayPal: capture');
        }

        $answer = $this->call($payment->is_test, fn (PendingRequest $http): Answer => $http
            // Asked again after a lost answer it gives the same refund, not a second one.
            ->withHeaders(['PayPal-Request-Id' => "{$payment->ref}-refund-{$payment->refunded}-{$amount}"])
            ->post('v2/payments/captures/'.rawurlencode($capture).'/refund', ['amount' => $this->money($amount, $payment->currency)]));

        if (! in_array($answer['status'] ?? null, ['COMPLETED', 'PENDING'], true)) {
            throw new PaymentException('PayPal: '.(is_string($answer['status'] ?? null) ? $answer['status'] : 'refund'));
        }
    }

    public function notified(Request $request): ?array
    {
        $isOrder = str_starts_with((string) $request->json('event_type'), 'CHECKOUT.ORDER.');
        $id = $isOrder ? $request->json('resource.id') : $request->json('resource.supplementary_data.related_ids.order_id');
        $ref = $request->json('resource.custom_id');

        return match (true) {
            is_string($id) && $id !== '' => ['provider_id', $id],
            is_string($ref) && $ref !== '' => ['ref', $ref],
            default => null,
        };
    }

    public function accepted(Request $request): Response
    {
        return response('');
    }

    public function subscribe(string $url): void
    {
        $known = (array) ($this->call($this->isTest(), fn (PendingRequest $http): Answer => $http->get('v1/notifications/webhooks'))['webhooks'] ?? []);

        if (! array_any($known, fn (mixed $row): bool => is_array($row) && ($row['url'] ?? null) === $url)) {
            $this->call($this->isTest(), fn (PendingRequest $http): Answer => $http->post('v1/notifications/webhooks', ['url' => $url, 'event_types' => array_map(fn (string $name): array => ['name' => $name], self::EVENTS)]));
        }
    }

    /** @return array<mixed>|null null when PayPal has let it go */
    private function order(Payment $payment): ?array
    {
        try {
            return $this->call($payment->is_test, fn (PendingRequest $http): Answer => $http->get('v2/checkout/orders/'.rawurlencode((string) $payment->provider_id)));
        } catch (PaymentException $problem) {
            if ($problem->getMessage() === 'PayPal: RESOURCE_NOT_FOUND') {
                return null;
            }

            throw $problem;
        }
    }

    /** @return string|null why the customer has to try again; what happened otherwise is in the order */
    private function capture(Payment $payment): ?string
    {
        try {
            $this->call($payment->is_test, fn (PendingRequest $http): Answer => $http->withHeaders(['PayPal-Request-Id' => "{$payment->ref}-capture"])
                ->withBody('{}')->post('v2/checkout/orders/'.rawurlencode((string) $payment->provider_id).'/capture'));
        } catch (PaymentException $problem) {
            return match ($problem->getMessage()) {
                // The notification of the same approval was faster.
                'PayPal: ORDER_ALREADY_CAPTURED' => null,
                'PayPal: INSTRUMENT_DECLINED', 'PayPal: PAYER_CANNOT_PAY', 'PayPal: TRANSACTION_REFUSED' => $problem->getMessage(),
                default => throw $problem,
            };
        }

        return null;
    }

    private function token(bool $isTest): string
    {
        if ($this->token !== null) {
            return $this->token;
        }

        $token = $this->send(fn (): Answer => $this->http($isTest)->asForm()
            ->withBasicAuth($this->settings->text('paypal', 'client'), $this->settings->secret('paypal_key'))
            ->post('v1/oauth2/token', ['grant_type' => 'client_credentials']))['access_token'] ?? null;

        return $this->token = is_string($token) ? $token : throw new PaymentException('PayPal: access_token');
    }

    /**
     * @param  Closure(PendingRequest): Answer  $send
     * @return array<mixed>
     */
    private function call(bool $isTest, Closure $send): array
    {
        $token = $this->token($isTest);

        return $this->send(fn (): Answer => $send($this->http($isTest)->asJson()->withToken($token)));
    }

    private function http(bool $isTest): PendingRequest
    {
        return Http::baseUrl($isTest ? 'https://api-m.sandbox.paypal.com/' : 'https://api-m.paypal.com/')
            ->withOptions(['allow_redirects' => false])->acceptJson()->connectTimeout(5)->timeout(12);
    }

    /**
     * @param  Closure(): Answer  $send
     * @return array<mixed>
     */
    private function send(Closure $send): array
    {
        try {
            $response = $send();
            $answer = $response->json();
        } catch (Throwable $error) {
            throw new PaymentException('PayPal: '.class_basename($error), previous: $error);
        }

        if (! is_array($answer) || ! $response->successful()) {
            $code = is_array($answer) ? $answer['details'][0]['issue'] ?? $answer['name'] ?? $answer['error'] ?? null : null;

            // "The order is not there" has its own word in the details of some answers.
            throw new PaymentException('PayPal: '.($response->status() === 404 ? 'RESOURCE_NOT_FOUND' : (is_string($code) ? $code : "HTTP {$response->status()}")));
        }

        return $answer;
    }

    /** @return array{currency_code: string, value: string} */
    private function money(int $amount, string $currency): array
    {
        // PayPal has no fillér: a part of a forint would be another amount.
        if ($currency === 'HUF' && $amount % Price::UNIT !== 0) {
            throw new PaymentException('PayPal: HUF');
        }

        return ['currency_code' => $currency, 'value' => $currency === 'HUF' ? (string) intdiv($amount, Price::UNIT) : sprintf('%d.%02d', intdiv($amount, Price::UNIT), intdiv($amount % Price::UNIT, 100))];
    }

    private function amount(mixed $value): int
    {
        return is_string($value) ? Price::parse($value) ?? 0 : 0;
    }
}
