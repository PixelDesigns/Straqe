<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

use App\Core\Money\Price;
use App\Core\System\Value;
use App\Shop\Orders\Order;
use App\Shop\Tax\Countries;
use App\Shop\Tax\Taxation;
use DOMDocument;
use DOMElement;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;
use Throwable;

/**
 * Számlázz.hu, through its Számla Agent: one XML per request, the fields in
 * the order of its XSD. It e-mails the invoice to the customer itself.
 */
final readonly class Szamlazz implements Invoicer
{
    private const string URL = 'https://www.szamlazz.hu/szamla/';

    /** The languages of its invoices. */
    private const array LANGUAGES = ['de', 'en', 'it', 'hu', 'fr', 'ro', 'sk', 'hr'];

    /** "Missing data": no invoice with that reference. */
    private const string NOT_FOUND = '7';

    /** Without a rate (D-115; the accountant of the shop has to agree). */
    private const array CODES = [
        Taxation::EXEMPT => ['goods' => 'AAM', 'service' => 'AAM'],
        Taxation::REVERSE => ['goods' => 'KBAET', 'service' => 'EUFAD37'],
        Taxation::EXPORT => ['goods' => 'EAM', 'service' => 'HO'],
    ];

    public function __construct(private InvoicingSettings $settings) {}

    public function isReady(): bool
    {
        return $this->settings->secret('szamlazz_key') !== '';
    }

    public function issue(Invoice $invoice, Order $order, array $lines, bool $isPaid): Issued
    {
        $today = $this->settings->today();
        $language = substr($order->locale, 0, 2);
        $billing = $order->billing;
        $foreign = array_any($lines, fn (InvoiceLine $line): bool => $line->treatment === Taxation::DESTINATION);
        [$taxNumber, $euNumber] = $this->taxNumbers($order);

        $xml = $this->document('xmlszamla', [
            'beallitasok' => [
                'szamlaagentkulcs' => $this->settings->secret('szamlazz_key'),
                'eszamla' => $this->settings->isElectronic(),
                'szamlaLetoltes' => false,
                'valaszVerzio' => 2,
                'szamlaKulsoAzon' => $invoice->ref,
            ],
            'fejlec' => [
                'keltDatum' => $today,
                'teljesitesDatum' => $today,
                'fizetesiHataridoDatum' => $today,
                'fizmod' => $this->method($order->payment_key),
                'penznem' => $order->currency,
                'szamlaNyelve' => in_array($language, self::LANGUAGES, true) ? $language : 'en',
                'megjegyzes' => (string) __('shop.invoice_comment', ['number' => $order->number], 'hu'),
                // The rate of the national bank of the day, filled in by Számlázz.hu.
                ...($order->currency === 'HUF' ? [] : ['arfolyamBank' => 'MNB']),
                'rendelesSzam' => $order->number,
                'szamlaszamElotag' => $this->settings->text('prefix') ?: null,
                'fizetve' => $isPaid,
                // VAT of another member state (one-stop shop): nothing to report to NAV.
                'eusAfa' => $foreign ?: null,
            ],
            'elado' => [],
            'vevo' => [
                'nev' => ($billing['company'] ?? null) ?: $billing['name'],
                'orszag' => Countries::name($billing['country'] ?? 'HU', 'hu'),
                'irsz' => $billing['zip'],
                'telepules' => $billing['city'],
                'cim' => $billing['address'],
                'email' => $order->email ?: null,
                'sendEmail' => $order->email !== '',
                'adoszam' => $taxNumber,
                'adoszamEU' => $euNumber,
                'telefonszam' => $order->phone,
            ],
            'tetelek' => array_map(fn (InvoiceLine $line): array => ['tetel' => [
                'megnevezes' => mb_substr($line->name, 0, 250),
                'azonosito' => $line->sku,
                'mennyiseg' => $line->quantity,
                'mennyisegiEgyseg' => 'db',
                'nettoEgysegar' => Price::decimal($line->unitNet),
                'afakulcs' => self::CODES[$line->treatment][$line->kind] ?? $line->percent(),
                'nettoErtek' => Price::decimal($line->net),
                'afaErtek' => Price::decimal($line->vat),
                'bruttoErtek' => Price::decimal($line->gross),
            ]], $lines),
        ]);

        $answer = $this->send('action-xmlagentxmlfile', $xml);

        return new Issued((string) $answer->szamlaszam);
    }

    public function find(Invoice $invoice): ?Issued
    {
        try {
            $answer = $this->send('action-szamla_agent_xml', $this->document('xmlszamlaxml', [
                'szamlaagentkulcs' => $this->settings->secret('szamlazz_key'),
                'szamlaKulsoAzon' => $invoice->ref,
            ]));
        } catch (InvoiceException $error) {
            if ($error->providerCode === self::NOT_FOUND) {
                return null;
            }

            throw $error;
        }

        $number = (string) ($answer->alap->szamlaszam ?? '');

        return $number === '' ? null : new Issued($number);
    }

    public function cancel(Invoice $original, Invoice $storno, Order $order): Issued
    {
        $today = $this->settings->today();
        $answer = $this->send('action-szamla_agent_st', $this->document('xmlszamlast', [
            'beallitasok' => [
                'szamlaagentkulcs' => $this->settings->secret('szamlazz_key'),
                'eszamla' => $this->settings->isElectronic(),
                'szamlaLetoltes' => false,
                'valaszVerzio' => 2,
                'szamlaKulsoAzon' => $storno->ref,
            ],
            'fejlec' => ['szamlaszam' => (string) $original->number, 'keltDatum' => $today, 'teljesitesDatum' => $today, 'tipus' => 'SS'],
            'elado' => [],
            'vevo' => ['email' => $order->email ?: null],
        ]));

        return new Issued((string) $answer->szamlaszam);
    }

    public function pay(Invoice $invoice, Order $order): void
    {
        $this->send('action-szamla_agent_kifiz', $this->document('xmlszamlakifiz', [
            'beallitasok' => [
                'szamlaagentkulcs' => $this->settings->secret('szamlazz_key'),
                'szamlaszam' => (string) $invoice->number,
                // In place of what was recorded: a repeated try is not a second payment.
                'additiv' => false,
                'valaszVerzio' => 2,
            ],
            'kifizetes' => ['datum' => $this->settings->today(), 'jogcim' => mb_strtolower($this->method($order->payment_key)), 'osszeg' => Price::decimal($order->total_gross)],
        ]));
    }

    public function pdf(Invoice $invoice): string
    {
        $answer = $this->send('action-szamla_agent_pdf', $this->document('xmlszamlapdf', [
            'szamlaagentkulcs' => $this->settings->secret('szamlazz_key'),
            'szamlaszam' => (string) $invoice->number,
            'valaszVerzio' => 2,
        ]));
        $pdf = base64_decode(preg_replace('/\s+/', '', (string) $answer->pdf) ?? '', true);

        if ($pdf === false || ! str_starts_with($pdf, '%PDF')) {
            throw new InvoiceException('Számlázz.hu: pdf');
        }

        return $pdf;
    }

    /** @return array{string|null, string|null} the Hungarian one, and the community VAT number */
    private function taxNumbers(Order $order): array
    {
        $checked = $order->tax['vat_number'] ?? null;
        $typed = ($order->billing['tax_number'] ?? null) ?: null;

        return match (true) {
            $checked !== null => [null, $checked],
            $typed === null => [null, null],
            ($order->billing['country'] ?? 'HU') === 'HU' => [$typed, null],
            // Neither field is for a number from outside the EU.
            ! isset(Countries::EU[$order->billing['country'] ?? '']) => [null, null],
            default => [null, $typed],
        };
    }

    private function method(string $payment): string
    {
        return match ($payment) {
            'cod' => 'Utánvét',
            'transfer' => 'Átutalás',
            'barion' => 'Barion',
            default => 'Bankkártya',
        };
    }

    /** @param array<string, mixed> $content */
    private function document(string $root, array $content): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $element = $document->createElementNS("http://www.szamlazz.hu/{$root}", $root);
        $document->appendChild($element);
        $this->fill($document, $element, $content);

        return (string) $document->saveXML();
    }

    /** @param array<array-key, mixed> $content in the order of the XSD; null leaves the field out */
    private function fill(DOMDocument $document, DOMElement $parent, array $content): void
    {
        foreach ($content as $name => $value) {
            if (is_int($name) && is_array($value)) {
                $this->fill($document, $parent, $value);

                continue;
            }

            if ($value === null) {
                continue;
            }

            $child = $document->createElement((string) $name);
            $parent->appendChild($child);

            if (is_array($value)) {
                $this->fill($document, $child, $value);
            } else {
                $child->appendChild($document->createTextNode(is_bool($value) ? ($value ? 'true' : 'false') : Value::string($value)));
            }
        }
    }

    private function send(string $action, string $xml): SimpleXMLElement
    {
        try {
            $response = Http::attach($action, $xml, 'request.xml', ['Content-Type' => 'text/xml'])
                ->withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(30)->post(self::URL);
        } catch (Throwable $error) {
            throw new InvoiceException('Számlázz.hu: '.class_basename($error), isUncertain: true, previous: $error);
        }

        return $this->read($response);
    }

    private function read(Response $response): SimpleXMLElement
    {
        $body = $response->body();
        // Its XML has no DTD; nothing is loaded from outside.
        $answer = str_starts_with(ltrim($body), '<') ? @simplexml_load_string($body, options: LIBXML_NONET) : false;

        if ($answer === false) {
            $code = $response->header('szlahu_error_code');
            $message = urldecode($response->header('szlahu_error'));

            throw new InvoiceException(trim("Számlázz.hu {$code}: ".mb_substr($message ?: "HTTP {$response->status()}", 0, 200)), isUncertain: $response->serverError());
        }

        // The answer to a lookup is the invoice itself.
        if ($answer->getName() !== 'xmlszamlavalasz' || (string) $answer->sikeres === 'true') {
            return $answer;
        }

        $code = (string) $answer->hibakod;

        throw new InvoiceException(mb_substr("Számlázz.hu {$code}: ".trim((string) $answer->hibauzenet), 0, 300), providerCode: $code);
    }
}
