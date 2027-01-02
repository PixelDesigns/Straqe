<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

use App\Core\Money\Price;
use App\Core\System\Value;
use App\Shop\Orders\Order;
use App\Shop\Tax\Taxation;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Billingo, API v3: a partner first, then the invoice, then it is sent to the customer. */
final readonly class Billingo implements Invoicer
{
    private const array LANGUAGES = ['de', 'en', 'fr', 'hr', 'hu', 'it', 'ro', 'sk'];

    /** The rates Billingo knows. */
    private const array RATES = ['0', '1', '2', '3', '4', '5', '5,5', '6', '7', '7,7', '8', '9', '9,5', '10', '11', '12', '13', '14', '15', '16', '17', '18', '19', '20', '21', '22', '23', '24', '25', '26', '27'];

    /** Without a rate (D-115; the accountant of the shop has to agree). */
    private const array CODES = [
        Taxation::EXEMPT => ['goods' => 'AAM', 'service' => 'AAM'],
        Taxation::REVERSE => ['goods' => 'EU', 'service' => 'FAD'],
        Taxation::EXPORT => ['goods' => 'EUK', 'service' => 'ÁTHK'],
    ];

    public function __construct(private InvoicingSettings $settings) {}

    public function isReady(): bool
    {
        return $this->settings->secret('billingo_key') !== '' && (int) $this->settings->text('block') > 0;
    }

    public function issue(Invoice $invoice, Order $order, array $lines, bool $isPaid): Issued
    {
        $billing = $order->billing;
        $country = $billing['country'] ?? 'HU';
        $taxNumber = ($order->tax['vat_number'] ?? null) ?: (($billing['tax_number'] ?? null) ?: null);
        $items = array_map(fn (InvoiceLine $line): array => [
            'name' => mb_substr($line->name, 0, 250),
            // Only for the JSON; nothing is counted with it.
            'unit_price' => (float) Price::decimal($line->unitGross),
            'unit_price_type' => 'gross',
            'quantity' => $line->quantity,
            'unit' => 'db',
            'vat' => $this->vat($line),
        ], $lines);
        $partner = $this->call(fn (PendingRequest $http): Response => $http->post('partners', [
            'name' => ($billing['company'] ?? null) ?: $billing['name'],
            'address' => ['country_code' => $country, 'post_code' => $billing['zip'], 'city' => $billing['city'], 'address' => $billing['address']],
            'emails' => $order->email === '' ? [] : [$order->email],
            'phone' => (string) $order->phone,
            'taxcode' => (string) $taxNumber,
            'tax_type' => $taxNumber === null ? 'NO_TAX_NUMBER' : ($country === 'HU' ? 'HAS_TAX_NUMBER' : 'FOREIGN'),
        ]));
        $today = $this->settings->today();
        $language = substr($order->locale, 0, 2);
        $document = $this->call(fn (PendingRequest $http): Response => $http->post('documents', [
            'vendor_id' => $invoice->ref,
            'partner_id' => $partner['id'] ?? 0,
            'block_id' => (int) $this->settings->text('block'),
            'type' => 'invoice',
            'fulfillment_date' => $today,
            'due_date' => $today,
            'payment_method' => $this->method($order->payment_key),
            'language' => in_array($language, self::LANGUAGES, true) ? $language : 'en',
            'currency' => $order->currency,
            ...($order->currency === 'HUF' ? [] : ['conversion_rate' => $this->rate($order->currency)]),
            'electronic' => $this->settings->isElectronic(),
            'paid' => $isPaid,
            'items' => $items,
            'comment' => (string) __('shop.invoice_comment', ['number' => $order->number], 'hu'),
            'settings' => ['order_number' => $order->number],
        ]));
        $issued = $this->issued($document);

        if ($order->email !== '') {
            try {
                $this->call(fn (PendingRequest $http): Response => $http->post("documents/{$issued->providerId}/send", ['emails' => [$order->email]]));
            } catch (InvoiceException $error) {
                // The invoice is there: only the letter did not go.
                report($error);
            }
        }

        return $issued;
    }

    public function find(Invoice $invoice): ?Issued
    {
        try {
            return $this->issued($this->call(fn (PendingRequest $http): Response => $http->get('documents/vendor/'.rawurlencode($invoice->ref))));
        } catch (InvoiceException $error) {
            if ($error->providerCode === '404') {
                return null;
            }

            throw $error;
        }
    }

    public function cancel(Invoice $original, Invoice $storno, Order $order): Issued
    {
        return $this->issued($this->call(fn (PendingRequest $http): Response => $http->post("documents/{$original->provider_id}/cancel", array_filter([
            'cancellation_recipients' => $order->email,
        ]))));
    }

    public function pay(Invoice $invoice, Order $order): void
    {
        // The whole history of it: a repeated try is not a second payment.
        $this->call(fn (PendingRequest $http): Response => $http->put("documents/{$invoice->provider_id}/payments", [[
            'date' => $this->settings->today(),
            'price' => (float) Price::decimal($order->total_gross),
            'payment_method' => $this->method($order->payment_key),
            ...($order->currency === 'HUF' ? [] : ['conversion_rate' => $this->rate($order->currency)]),
        ]]));
    }

    public function pdf(Invoice $invoice): string
    {
        try {
            $response = $this->http()->accept('application/pdf')->get("documents/{$invoice->provider_id}/download");
        } catch (Throwable $error) {
            throw new InvoiceException('Billingo: '.class_basename($error), isUncertain: true, previous: $error);
        }

        if ($response->status() !== 200 || ! str_starts_with($response->body(), '%PDF')) {
            throw new InvoiceException("Billingo: PDF (HTTP {$response->status()})", providerCode: (string) $response->status());
        }

        return $response->body();
    }

    /** @return list<array{id: int, name: string}> the invoice pads of the account */
    public function blocks(): array
    {
        $answer = $this->call(fn (PendingRequest $http): Response => $http->timeout(8)->get('document-blocks', ['type' => 'invoice', 'per_page' => 100]));
        $blocks = [];

        foreach (Value::rows($answer['data'] ?? null) as $block) {
            if (is_int($block['id'] ?? null)) {
                $prefix = Value::string($block['prefix'] ?? '');
                $blocks[] = ['id' => $block['id'], 'name' => trim(Value::string($block['name'] ?? '').' '.($prefix === '' ? '' : "({$prefix})"))];
            }
        }

        return $blocks;
    }

    private function vat(InvoiceLine $line): string
    {
        $code = self::CODES[$line->treatment][$line->kind] ?? null;

        if ($code !== null) {
            return $code;
        }

        $percent = $line->percent(',');

        return in_array($percent, self::RATES, true) ? "{$percent}%" : throw new InvoiceException((string) __('shop.errors.invoice_rate', ['rate' => "{$percent}%"]));
    }

    private function method(string $payment): string
    {
        return match ($payment) {
            'cod' => 'cash_on_delivery',
            'transfer' => 'wire_transfer',
            'barion' => 'barion',
            default => 'online_bankcard',
        };
    }

    /** Of the national bank, for the VAT in forints. */
    private function rate(string $currency): float
    {
        $rate = $this->call(fn (PendingRequest $http): Response => $http->get('currencies', ['from' => $currency, 'to' => 'HUF', 'date' => $this->settings->today()]))['conversation_rate'] ?? null;

        return is_numeric($rate) && (float) $rate > 0 ? (float) $rate : throw new InvoiceException('Billingo: conversation_rate');
    }

    /** @param array<mixed> $document */
    private function issued(array $document): Issued
    {
        $id = $document['id'] ?? null;
        $number = $document['invoice_number'] ?? null;

        if (! is_int($id) || ! is_string($number) || $number === '') {
            throw new InvoiceException('Billingo: invoice_number');
        }

        return new Issued($number, (string) $id);
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl('https://api.billingo.hu/v3/')->withHeaders(['X-API-KEY' => $this->settings->secret('billingo_key')])
            ->withOptions(['allow_redirects' => false])->acceptJson()->connectTimeout(5)->timeout(30);
    }

    /**
     * @param  Closure(PendingRequest): Response  $send
     * @return array<mixed>
     */
    private function call(Closure $send): array
    {
        try {
            $response = $send($this->http());
        } catch (Throwable $error) {
            throw new InvoiceException('Billingo: '.class_basename($error), isUncertain: true, previous: $error);
        }

        $answer = $response->json();

        if ($response->successful() && is_array($answer)) {
            return $answer;
        }

        $message = data_get($answer, 'error.message') ?? data_get($answer, 'message');
        $field = data_get($answer, 'errors.0.message');

        throw new InvoiceException(
            mb_substr('Billingo: '.implode(' ', array_filter([is_string($message) ? $message : "HTTP {$response->status()}", is_string($field) ? $field : null])), 0, 300),
            isUncertain: $response->serverError(),
            providerCode: (string) $response->status(),
        );
    }
}
