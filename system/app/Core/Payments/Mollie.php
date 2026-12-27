<?php

declare(strict_types=1);

namespace App\Core\Payments;

use App\Core\Money\Price;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response as Answer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Mollie's checkout page (D-159), with the methods switched on in the Mollie
 * account. Its notification is only the id of the payment: the state always
 * comes from the API.
 */
final readonly class Mollie implements Gateway
{
    /** Of its page; any other language follows the browser. */
    private const array LOCALES = [
        'cs' => 'cs_CZ', 'da' => 'da_DK', 'de' => 'de_DE', 'el' => 'el_GR', 'en' => 'en_GB', 'es' => 'es_ES', 'fi' => 'fi_FI', 'fr' => 'fr_FR', 'hu' => 'hu_HU', 'it' => 'it_IT', 'lt' => 'lt_LT',
        'lv' => 'lv_LV', 'nl' => 'nl_NL', 'pl' => 'pl_PL', 'pt' => 'pt_PT', 'sk' => 'sk_SK', 'sl' => 'sl_SI', 'sv' => 'sv_SE', 'tr' => 'tr_TR',
    ];

    public function __construct(private GatewaySettings $settings) {}

    public function currencies(): array
    {
        return ['EUR', 'USD', 'HUF', 'CZK', 'DKK', 'PLN', 'RON', 'SEK'];
    }

    public function isReady(): bool
    {
        return $this->settings->secret('mollie_key') !== '';
    }

    /** The key itself tells it. */
    public function isTest(): bool
    {
        return ! str_starts_with($this->settings->secret('mollie_key'), 'live_');
    }

    public function start(Payment $payment, Bill $bill, string $back, string $notify): Started
    {
        $language = self::LOCALES[substr($bill->locale, 0, 2)] ?? null;
        $answer = $this->call(fn (PendingRequest $http): Answer => $http->withHeaders(['Idempotency-Key' => $payment->ref])->post('payments', [
            'amount' => $this->money($payment->amount, $payment->currency),
            'description' => mb_substr($bill->title, 0, 255),
            'redirectUrl' => $back,
            // It refuses an address that it cannot reach; then the return and the cron ask it.
            ...($this->isPublic($notify) ? ['webhookUrl' => $notify] : []),
            ...($language === null ? [] : ['locale' => $language]),
            'metadata' => ['reference' => $payment->ref],
        ]));
        $id = $answer['id'] ?? null;
        $url = $answer['_links']['checkout']['href'] ?? null;

        if (! is_string($id) || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new PaymentException('Mollie: url');
        }

        $expires = $answer['expiresAt'] ?? null;

        return new Started($id, $url, is_string($expires) && strtotime($expires) !== false ? CarbonImmutable::parse($expires) : now()->addMinutes(15));
    }

    public function state(Payment $payment): State
    {
        $answer = $this->call(fn (PendingRequest $http): Answer => $http->get($this->path($payment)));

        return new State(
            match ($answer['status'] ?? null) {
                'open' => Payment::STARTED,
                'authorized' => Payment::AUTHORIZED,
                'paid' => Payment::PAID,
                'canceled' => Payment::CANCELLED,
                'expired' => Payment::EXPIRED,
                'failed' => Payment::FAILED,
                default => Payment::PROCESSING,
            },
            is_string($ref = $answer['metadata']['reference'] ?? null) ? $ref : '',
            $this->amount($answer['amount'] ?? null),
            is_string($currency = $answer['amount']['currency'] ?? null) ? $currency : '',
            $this->amount($answer['amountRefunded'] ?? null),
            $payment->provider_id,
        );
    }

    public function returned(Payment $payment, Request $request): ?string
    {
        return null;
    }

    public function refund(Payment $payment, int $amount): void
    {
        $answer = $this->call(fn (PendingRequest $http): Answer => $http
            // Asked again after a lost answer it gives the same refund, not a second one.
            ->withHeaders(['Idempotency-Key' => "{$payment->ref}-refund-{$payment->refunded}-{$amount}"])
            ->post($this->path($payment).'/refunds', ['amount' => $this->money($amount, $payment->currency), 'description' => $payment->ref]));

        if (! in_array($answer['status'] ?? null, ['queued', 'pending', 'processing', 'refunded'], true)) {
            throw new PaymentException('Mollie: refund');
        }
    }

    public function notified(Request $request): ?array
    {
        $id = $request->input('id');

        return is_string($id) && preg_match('/^tr_[A-Za-z0-9]{1,60}$/', $id) === 1 ? ['provider_id', $id] : null;
    }

    /** It wants exactly a "200". */
    public function accepted(Request $request): Response
    {
        return response('');
    }

    private function path(Payment $payment): string
    {
        return 'payments/'.rawurlencode((string) $payment->provider_id);
    }

    /** Not a computer at home, or a test site with a made-up name. */
    private function isPublic(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        return str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_IP) === false && preg_match('/\.(localhost|local|test|invalid|internal)$/i', $host) !== 1;
    }

    /**
     * @param  Closure(PendingRequest): Answer  $send
     * @return array<mixed>
     */
    private function call(Closure $send): array
    {
        try {
            $response = $send(Http::baseUrl('https://api.mollie.com/v2/')->withToken($this->settings->secret('mollie_key'))
                ->withOptions(['allow_redirects' => false])->asJson()->acceptJson()->connectTimeout(5)->timeout(12));
            $answer = $response->json();
        } catch (Throwable $error) {
            throw new PaymentException('Mollie: '.class_basename($error), previous: $error);
        }

        if (! is_array($answer) || ! $response->successful()) {
            $detail = is_array($answer) ? $answer['detail'] ?? null : null;

            throw new PaymentException('Mollie: '.(is_string($detail) ? mb_substr($detail, 0, 150) : "HTTP {$response->status()}"));
        }

        return $answer;
    }

    /** @return array{currency: string, value: string} always with two decimals, in forints too */
    private function money(int $amount, string $currency): array
    {
        $cents = intdiv($amount, intdiv(Price::UNIT, 100));

        return ['currency' => $currency, 'value' => intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT)];
    }

    private function amount(mixed $money): int
    {
        $value = is_array($money) ? $money['value'] ?? null : null;

        return is_string($value) ? Price::parse($value) ?? 0 : 0;
    }
}
