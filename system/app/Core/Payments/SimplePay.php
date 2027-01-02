<?php

declare(strict_types=1);

namespace App\Core\Payments;

use App\Core\Money\Price;
use App\Core\System\Value;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/** OTP SimplePay, API v2. Every message is signed with the merchant's key, in both directions. */
final readonly class SimplePay implements Gateway
{
    private const array LANGUAGES = ['ar', 'bg', 'cs', 'de', 'en', 'es', 'fr', 'hr', 'hu', 'it', 'pl', 'ro', 'ru', 'sk', 'tr', 'zh'];

    private const array STATES = [
        'INIT' => Payment::STARTED, 'TIMEOUT' => Payment::EXPIRED, 'CANCELLED' => Payment::CANCELLED,
        'NOTAUTHORIZED' => Payment::FAILED, 'REVERSED' => Payment::FAILED, 'AUTHORIZED' => Payment::AUTHORIZED, 'FINISHED' => Payment::PAID,
    ];

    /** What the customer comes back with. */
    private const array EVENTS = ['SUCCESS' => Payment::AUTHORIZED, 'FAIL' => Payment::FAILED, 'CANCEL' => Payment::CANCELLED, 'TIMEOUT' => Payment::EXPIRED];

    public function __construct(private GatewaySettings $settings) {}

    /** A merchant account has one of them. */
    public function currencies(): array
    {
        return ['HUF', 'EUR', 'USD'];
    }

    public function isReady(): bool
    {
        foreach (GatewaySettings::FIELDS['simplepay'] as $field) {
            if ($this->settings->text('simplepay', $field) === '') {
                return false;
            }
        }

        return $this->settings->secret('simplepay_key') !== '';
    }

    public function isTest(): bool
    {
        return $this->settings->isTest('simplepay');
    }

    public function start(Payment $payment, Bill $bill, string $back, string $notify): Started
    {
        $expires = now()->addMinutes(30);
        $language = substr($bill->locale, 0, 2);
        $address = $bill->address;
        $answer = $this->call($payment, 'start', [
            'orderRef' => $payment->ref,
            'currency' => $payment->currency,
            'customerEmail' => $bill->email,
            'language' => strtoupper(in_array($language, self::LANGUAGES, true) ? $language : 'en'),
            'methods' => ['CARD'],
            'total' => Price::decimal($payment->amount),
            'timeout' => $expires->toIso8601String(),
            'url' => $back,
            // An account for two-step payments would only reserve the money.
            'twoStep' => false,
            'threeDSReqAuthMethod' => '01',
            // The bank decides by these whether the payment needs more checking.
            ...($address === null ? [] : ['invoice' => [
                'name' => $address['name'],
                'company' => $address['company'] ?? '',
                'country' => strtolower($address['country'] ?? 'HU'),
                'state' => $address['city'],
                'city' => $address['city'],
                'zip' => $address['zip'],
                'address' => $address['address'],
            ]]),
        ]);
        $id = $answer['transactionId'] ?? null;
        $url = $answer['paymentUrl'] ?? null;

        if (! is_int($id) || ! is_string($url) || preg_match('~^https://[a-z0-9-]+\.simplepay\.hu/~', $url) !== 1) {
            throw new PaymentException('SimplePay: transactionId');
        }

        return new Started((string) $id, $url, $expires);
    }

    public function state(Payment $payment): State
    {
        $answer = $this->call($payment, 'query', ['transactionIds' => [(string) $payment->provider_id], 'detailed' => true, 'refunds' => true]);
        $row = data_get($answer, 'transactions.0');

        if (! is_array($row)) {
            throw new PaymentException('SimplePay: transactions');
        }

        $refunded = 0;

        foreach ((array) ($row['refunds'] ?? []) as $refund) {
            if (is_array($refund) && ! in_array($refund['status'] ?? null, ['NOTAUTHORIZED', 'CANCELLED', 'TIMEOUT', 'REVERSED'], true)) {
                $refunded += $this->amount($refund['refundTotal'] ?? 0);
            }
        }

        return new State(
            self::STATES[Value::string($row['status'] ?? '')] ?? Payment::PROCESSING,
            is_string($row['orderRef'] ?? null) ? $row['orderRef'] : '',
            $this->amount($row['total'] ?? 0),
            is_string($row['currency'] ?? null) ? $row['currency'] : null,
            $refunded,
            $payment->provider_id,
        );
    }

    public function returned(Payment $payment, Request $request): ?string
    {
        $json = base64_decode((string) $request->string('r'), true);

        if ($json === false || ! $this->isSigned($json, (string) $request->string('s'))) {
            return null;
        }

        $back = json_decode($json, true);

        return is_array($back) && ($back['o'] ?? null) === $payment->ref && Value::string($back['t'] ?? '') === $payment->provider_id
            ? self::EVENTS[Value::string($back['e'] ?? '')] ?? null
            : null;
    }

    public function refund(Payment $payment, int $amount): void
    {
        $answer = $this->call($payment, 'refund', ['transactionId' => $payment->provider_id, 'currency' => $payment->currency, 'refundTotal' => Price::decimal($amount)]);

        if (! isset($answer['refundTransactionId'])) {
            throw new PaymentException('SimplePay: refundTransactionId');
        }
    }

    public function notified(Request $request): ?array
    {
        if (! $this->isSigned($request->getContent(), (string) $request->header('Signature'))) {
            return null;
        }

        $ref = $request->json('orderRef');

        return is_string($ref) && $request->json('merchant') === $this->settings->text('simplepay', 'merchant') ? ['ref', $ref] : null;
    }

    /** Its own message back with the time, signed: otherwise it is sent again for three days. */
    public function accepted(Request $request): Response
    {
        $body = json_encode([...(array) json_decode($request->getContent(), true), 'receiveDate' => now()->toIso8601String()], JSON_THROW_ON_ERROR);

        return response($body, 200, ['Content-Type' => 'application/json', 'Signature' => $this->sign($body)]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<mixed>
     */
    private function call(Payment $payment, string $what, array $data): array
    {
        $body = json_encode(['salt' => Str::random(32), 'merchant' => $this->settings->text('simplepay', 'merchant'), ...$data, 'sdkVersion' => 'CMS_1.0'], JSON_THROW_ON_ERROR);

        try {
            $response = Http::withHeaders(['Signature' => $this->sign($body), 'Accept-language' => 'EN'])->withBody($body, 'application/json')
                ->withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(12)
                ->post(($payment->is_test ? 'https://sandbox.simplepay.hu' : 'https://secure.simplepay.hu')."/payment/v2/{$what}");
            $answer = json_decode($response->body(), true);
        } catch (Throwable $error) {
            throw new PaymentException('SimplePay: '.class_basename($error), previous: $error);
        }

        if (! is_array($answer) || ($answer['errorCodes'] ?? []) !== []) {
            $codes = is_array($answer) ? implode(', ', array_filter((array) $answer['errorCodes'], is_scalar(...))) : "HTTP {$response->status()}";

            throw new PaymentException("SimplePay: {$codes}");
        }

        if (! $this->isSigned($response->body(), $response->header('Signature'))) {
            throw new PaymentException('SimplePay: Signature');
        }

        return $answer;
    }

    private function sign(string $body): string
    {
        return base64_encode(hash_hmac('sha384', $body, trim($this->settings->secret('simplepay_key')), true));
    }

    private function isSigned(string $body, string $signature): bool
    {
        // Without a key everybody could sign.
        return $this->settings->secret('simplepay_key') !== '' && hash_equals($this->sign($body), $signature);
    }

    private function amount(mixed $number): int
    {
        return is_numeric($number) ? (int) round((float) $number * Price::UNIT) : 0;
    }
}
