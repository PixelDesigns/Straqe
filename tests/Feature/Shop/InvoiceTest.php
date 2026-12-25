<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Shop\Invoicing\Invoice;
use App\Shop\Invoicing\InvoiceLine;
use App\Shop\Invoicing\Invoices;
use App\Shop\Invoicing\IssueInvoice;
use App\Shop\Mail\InvoiceFailedMail;
use App\Shop\Orders\Order;
use App\Shop\Products\ProductService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Mail::fake();
    Http::preventStrayRequests();
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), 'Bögre', $this->developer);
    $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save();
    // 1 000 Ft gross.
    app(ProductService::class)->save($entry, ['kind' => 'physical', 'vat' => 'normal', 'track_stock' => true, 'options' => [],
        'variants' => [['id' => null, 'values' => [], 'sku' => 'B-1', 'price' => '787.4016', 'stock' => 10, 'stock_before' => 0, 'weight' => null, 'media' => null, 'enabled' => true]]], $this->developer);
    $this->mug = ProductService::of($entry)->variants->sole();
    $method = ['enabled' => true, 'notes' => [], 'fee' => 0, 'vat' => 'normal'];
    app(Settings::class)->set([
        'shop.shipping' => [['key' => 'bolt', 'enabled' => true, 'kind' => 'pickup', 'names' => ['hu' => 'Átvétel'], 'notes' => [], 'price' => 0, 'vat' => 'normal', 'free_from' => null]],
        'shop.payments' => ['cod' => $method, 'transfer' => $method],
        'shop.invoicing' => ['provider' => 'szamlazz', 'electronic' => true, 'prefix' => 'WEB', 'block' => null],
        'shop.szamlazz_key' => 'agent-kulcs', 'shop.billingo_key' => 'billingo-kulcs',
        'shop.notify' => 'bolt@example.com',
    ]);
    $this->buy = function (string $payment, int $quantity = 3, array $details = []): Order {
        $cookies = [];
        $visit = function (string $method, string $uri, array $data = []) use (&$cookies): TestResponse {
            $response = $this->call($method, $uri, $data, $cookies);

            foreach ($response->headers->getCookies() as $cookie) {
                $cookies[$cookie->getName()] = (string) $cookie->getValue();
            }

            return $response;
        };
        $visit('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => (string) $quantity]);
        $visit('POST', '/penztar', ['email' => 'vevo@example.com', 'name' => 'Kiss Anna', 'phone' => '+36 30 123 4567', 'zip' => '1111', 'city' => 'Budapest', 'address' => 'Fő u. 1.', 'shipping_method' => 'bolt', 'payment_method' => $payment, ...$details])->assertRedirect('/penztar/osszegzes');
        preg_match('/name="total" value="(\d+)"/', (string) $visit('GET', '/penztar/osszegzes')->getContent(), $match);
        $visit('POST', '/penztar/osszegzes', ['total' => $match[1], 'accept' => '1']);

        return Order::query()->latest('id')->firstOrFail();
    };
    $this->markPaid = fn (Order $order): TestResponse => $this->actingAs($this->developer)->put("/admin/shop/orders/{$order->id}", ['status' => $order->status, 'payment_status' => 'paid', 'notify' => false]);

    // Számlázz.hu as it answers; the tests change what it says.
    $this->szamlazz = (object) ['down' => false, 'error' => null, 'made' => [], 'sent' => []];
    $this->szamlazzAnswers = function (): void {
        Http::fake(['www.szamlazz.hu/szamla/' => function (Sent $sent) {
            $field = $sent->data()[0]['name'];
            $xml = simplexml_load_string($sent->data()[0]['contents']);
            $this->szamlazz->sent[] = [$field, $xml];
            $answer = fn (array $data): string => '<?xml version="1.0" encoding="UTF-8"?><xmlszamlavalasz xmlns="http://www.szamlazz.hu/xmlszamlavalasz">'.implode('', array_map(fn ($key, $value) => "<{$key}>{$value}</{$key}>", array_keys($data), $data)).'</xmlszamlavalasz>';

            if ($this->szamlazz->error !== null) {
                return Http::response($answer(['sikeres' => 'false', 'hibakod' => '57', 'hibauzenet' => $this->szamlazz->error]));
            }

            if ($field === 'action-szamla_agent_xml') {
                $number = $this->szamlazz->made[(string) $xml->szamlaKulsoAzon] ?? null;

                return Http::response($number === null ? $answer(['sikeres' => 'false', 'hibakod' => '7', 'hibauzenet' => 'Hiányzó adat']) : "<szamla xmlns=\"http://www.szamlazz.hu/szamla\"><alap><szamlaszam>{$number}</szamlaszam></alap></szamla>");
            }

            if ($field === 'action-szamla_agent_pdf') {
                return Http::response($answer(['sikeres' => 'true', 'szamlaszam' => (string) $xml->szamlaszam, 'pdf' => base64_encode('%PDF-1.4 próba')]));
            }

            $number = ($field === 'action-szamla_agent_st' ? 'WEB-2026-S' : 'WEB-2026-').(count($this->szamlazz->made) + 1);
            $this->szamlazz->made[(string) $xml->beallitasok->szamlaKulsoAzon] = $number;

            // Made, but the answer is lost on the way.
            if ($this->szamlazz->down) {
                throw new ConnectionException('timeout');
            }

            return Http::response($answer(['sikeres' => 'true', 'szamlaszam' => $number, 'szamlabrutto' => '3000']));
        }]);
    };
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('the lines of an invoice come to what the customer paid', function (): void {
    $order = ($this->buy)('transfer');
    $lines = InvoiceLine::of($order);
    [$mug] = $lines;

    // The free pickup is not on it.
    expect($lines)->toHaveCount(1);

    // 3 000 Ft gross at 27%: the VAT is rounded, the net is what is left.
    expect([$mug->gross, $mug->vat, $mug->net, $mug->unitNet, $mug->percent(), $mug->kind])->toBe([30_000_000, 6_380_000, 23_620_000, 7_873_333, '27', 'goods']);
});

test('Számlázz.hu: paid by transfer, the invoice is made and sent by Számlázz.hu', function (): void {
    ($this->szamlazzAnswers)();
    $order = ($this->buy)('transfer');
    expect(Invoice::query()->count())->toBe(0);

    ($this->markPaid)($order)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    expect($invoice->status)->toBe('issued')->and($invoice->number)->toBe('WEB-2026-1');
    [$field, $xml] = $this->szamlazz->sent[0];
    expect($field)->toBe('action-xmlagentxmlfile')
        ->and((string) $xml->beallitasok->szamlaagentkulcs)->toBe('agent-kulcs')
        ->and((string) $xml->beallitasok->eszamla)->toBe('true')
        ->and((string) $xml->beallitasok->szamlaKulsoAzon)->toBe($invoice->ref)
        ->and((string) $xml->fejlec->fizmod)->toBe('Átutalás')
        ->and((string) $xml->fejlec->rendelesSzam)->toBe($order->number)
        ->and((string) $xml->fejlec->szamlaszamElotag)->toBe('WEB')
        ->and((string) $xml->fejlec->fizetve)->toBe('true')
        ->and((string) $xml->vevo->sendEmail)->toBe('true')
        ->and((string) $xml->vevo->email)->toBe('vevo@example.com')
        ->and((string) $xml->tetelek->tetel->afakulcs)->toBe('27')
        ->and([(string) $xml->tetelek->tetel->nettoErtek, (string) $xml->tetelek->tetel->afaErtek, (string) $xml->tetelek->tetel->bruttoErtek])->toBe(['2362', '638', '3000'])
        // The fields in the order of the XSD.
        ->and(array_map(fn ($node) => $node->getName(), iterator_to_array($xml->fejlec->children(), false)))->toBe(['keltDatum', 'teljesitesDatum', 'fizetesiHataridoDatum', 'fizmod', 'penznem', 'szamlaNyelve', 'megjegyzes', 'rendelesSzam', 'szamlaszamElotag', 'fizetve']);
    expect($order->events()->where('type', 'invoice')->value('value'))->toBe('WEB-2026-1');

    // Paid again (the status saved twice) does not make a second one; the customer can open it.
    ($this->markPaid)($order);
    expect(Invoice::query()->count())->toBe(1);
    $this->get("/rendeles/{$order->token}")->assertSee('Számla: WEB-2026-1');
    $this->get("/rendeles/{$order->token}/szamla/{$invoice->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-1.4', false);
    $this->get('/rendeles/'.str_repeat('a', 40)."/szamla/{$invoice->id}")->assertNotFound();
});

test('cash on delivery: the invoice is made when it is handed to the courier', function (): void {
    ($this->szamlazzAnswers)();
    $order = ($this->buy)('cod');
    $this->actingAs($this->developer)->put("/admin/shop/orders/{$order->id}", ['status' => 'processing', 'payment_status' => 'pending', 'notify' => false]);
    expect(Invoice::query()->count())->toBe(0);

    $this->put("/admin/shop/orders/{$order->id}", ['status' => 'shipped', 'payment_status' => 'pending', 'notify' => false])->assertSessionHasNoErrors();
    [, $xml] = $this->szamlazz->sent[0];
    expect(Invoice::query()->sole()->status)->toBe('issued')->and((string) $xml->fejlec->fizmod)->toBe('Utánvét')->and((string) $xml->fejlec->fizetve)->toBe('false');
});

test('a lost answer: the next try asks for the invoice first, so there are never two', function (): void {
    ($this->szamlazzAnswers)();
    $order = ($this->buy)('transfer');
    $this->szamlazz->down = true;
    ($this->markPaid)($order)->assertSessionHasNoErrors();
    expect(Invoice::query()->sole()->status)->toBe('pending')->and($order->refresh()->payment_status)->toBe('paid');

    $this->szamlazz->down = false;
    $this->post("/admin/shop/orders/{$order->id}/invoice")->assertSessionHasNoErrors();
    expect(Invoice::query()->sole()->only(['status', 'number']))->toBe(['status' => 'issued', 'number' => 'WEB-2026-1'])
        ->and(array_map(fn (array $sent) => $sent[0], $this->szamlazz->sent))// Whether the lost one was made as a paid one is not known: it is said again.
        ->toBe(['action-xmlagentxmlfile', 'action-szamla_agent_xml', 'action-szamla_agent_kifiz']);
});

test('refused: the shop hears about it after the last try, and can make it by hand', function (): void {
    ($this->szamlazzAnswers)();
    $order = ($this->buy)('transfer');
    $this->szamlazz->error = 'XML beolvasási hiba';
    ($this->markPaid)($order)->assertSessionHasNoErrors();
    expect(Invoice::query()->sole()->only(['status', 'error']))->toBe(['status' => 'failed', 'error' => 'Számlázz.hu 57: XML beolvasási hiba']);

    // In the queue it is tried again later; after the last try the shop is told.
    $job = (new IssueInvoice($order->id))->withFakeQueueInteractions();
    $job->handle(app(Invoices::class));
    $job->assertReleased(120);
    Mail::assertNotQueued(InvoiceFailedMail::class);
    app(Invoices::class)->failed($order->id, 'Számlázz.hu 57: XML beolvasási hiba');
    Mail::assertQueued(InvoiceFailedMail::class, fn (InvoiceFailedMail $mail): bool => str_contains($mail->render(), 'XML beolvasási hiba'));
    expect($order->events()->where('type', 'invoice_failed')->count())->toBe(1);

    $this->post("/admin/shop/orders/{$order->id}/invoice")->assertSessionHasErrors('invoice');
    $this->szamlazz->error = null;
    $this->post("/admin/shop/orders/{$order->id}/invoice")->assertSessionHasNoErrors();
    expect(Invoice::query()->sole()->status)->toBe('issued');
});

test('VAT of other countries and companies get their codes', function (): void {
    ($this->szamlazzAnswers)();
    $order = ($this->buy)('transfer');
    DB::table('shop_order_lines')->where('order_id', $order->id)->update(['vat_name' => '0% (EU)', 'vat_rate' => 0]);
    $order->forceFill(['tax' => ['mode' => 'reverse', 'country' => 'DE', 'vat_number' => 'DE123456789'], 'billing' => [...$order->billing, 'country' => 'DE', 'company' => 'Muster GmbH', 'tax_number' => 'DE123456789']])->save();
    app(Invoices::class)->issue($order);
    [, $xml] = $this->szamlazz->sent[0];
    expect((string) $xml->tetelek->tetel->afakulcs)->toBe('KBAET')->and((string) $xml->tetelek->tetel->afaErtek)->toBe('0')
        ->and((string) $xml->vevo->nev)->toBe('Muster GmbH')->and((string) $xml->vevo->adoszamEU)->toBe('DE123456789')->and((string) $xml->vevo->orszag)->toBe('Németország');

    // One-stop shop: the rate of the country, and no Hungarian VAT for NAV.
    $other = ($this->buy)('transfer');
    DB::table('shop_order_lines')->where('order_id', $other->id)->update(['vat_name' => '19% (DE)', 'vat_rate' => 1900]);
    app(Invoices::class)->issue($other);
    [, $xml] = $this->szamlazz->sent[1];
    expect((string) $xml->tetelek->tetel->afakulcs)->toBe('19')->and((string) $xml->fejlec->eusAfa)->toBe('true');
});

test('storno by hand, never by itself', function (): void {
    ($this->szamlazzAnswers)();
    $order = ($this->buy)('transfer');
    ($this->markPaid)($order);
    $invoice = Invoice::query()->sole();
    $this->put("/admin/shop/orders/{$order->id}", ['status' => 'cancelled', 'payment_status' => 'refunded', 'notify' => false]);
    expect($invoice->refresh()->status)->toBe('issued');

    $writer = User::factory()->create(['role_id' => Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['shop.products', 'shop.settings']])->id]);
    $this->actingAs($writer)->post("/admin/shop/invoices/{$invoice->id}/cancel")->assertForbidden();
    $this->actingAs($writer)->post("/admin/shop/orders/{$order->id}/invoice")->assertForbidden();
    $this->actingAs($writer)->get("/admin/shop/invoices/{$invoice->id}/pdf")->assertForbidden();

    $this->actingAs($this->developer)->post("/admin/shop/invoices/{$invoice->id}/cancel")->assertSessionHasNoErrors();
    [$field, $xml] = $this->szamlazz->sent[1];
    expect($field)->toBe('action-szamla_agent_st')->and((string) $xml->fejlec->szamlaszam)->toBe('WEB-2026-1')->and((string) $xml->fejlec->tipus)->toBe('SS')
        ->and($invoice->refresh()->status)->toBe('cancelled')
        ->and(Invoice::query()->where('kind', 'storno')->sole()->only(['number', 'cancels_id']))->toBe(['number' => 'WEB-2026-S2', 'cancels_id' => $invoice->id]);
    $this->post("/admin/shop/invoices/{$invoice->id}/cancel")->assertSessionHasErrors('invoice');
    $this->get("/admin/shop/invoices/{$invoice->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get("/admin/shop/orders/{$order->id}")->assertInertia(fn ($page) => $page->has('invoices', 2)->where('invoicing', true));
});

test('Billingo: a partner, the invoice, then the letter', function (): void {
    app(Settings::class)->set(['shop.invoicing' => ['provider' => 'billingo', 'electronic' => false, 'prefix' => '', 'block' => 42], 'shop.currency' => 'EUR']);
    app(ProductService::class)->repriceAll();
    Http::fake(['api.billingo.hu/v3/*' => fn (Sent $sent) => match (true) {
        str_ends_with($sent->url(), '/partners') => Http::response(['id' => 7], 201),
        str_contains($sent->url(), '/currencies') => Http::response(['conversation_rate' => 391.5]),
        str_ends_with($sent->url(), '/documents') => Http::response(['id' => 99, 'invoice_number' => 'BIL-2026-1'], 201),
        str_ends_with($sent->url(), '/send') => Http::response(['emails' => ['vevo@example.com']]),
        str_ends_with($sent->url(), '/cancel') => Http::response(['id' => 100, 'invoice_number' => 'BIL-2026-2']),
        str_contains($sent->url(), '/download') => Http::response('%PDF-1.4 billingo', 200, ['Content-Type' => 'application/pdf']),
    }]);
    $order = ($this->buy)('transfer', 1);
    ($this->markPaid)($order)->assertSessionHasNoErrors();

    $invoice = Invoice::query()->sole();
    expect($invoice->only(['status', 'number', 'provider_id']))->toBe(['status' => 'issued', 'number' => 'BIL-2026-1', 'provider_id' => '99']);
    Http::assertSent(fn (Sent $sent): bool => $sent->hasHeader('X-API-KEY', 'billingo-kulcs') && str_ends_with($sent->url(), '/partners') && $sent['tax_type'] === 'NO_TAX_NUMBER' && $sent['address']['country_code'] === 'HU');
    Http::assertSent(fn (Sent $sent): bool => str_ends_with($sent->url(), '/documents') && $sent['vendor_id'] === $invoice->ref && $sent['block_id'] === 42 && $sent['partner_id'] === 7
        && $sent['currency'] === 'EUR' && $sent['conversion_rate'] === 391.5 && $sent['electronic'] === false && $sent['paid'] === true && $sent['payment_method'] === 'wire_transfer'
        && $sent['items'][0]['vat'] === '27%' && $sent['items'][0]['unit_price_type'] === 'gross' && $sent['items'][0]['unit_price'] === 1000.0);
    Http::assertSent(fn (Sent $sent): bool => str_ends_with($sent->url(), '/documents/99/send') && $sent['emails'] === ['vevo@example.com']);

    $this->post("/admin/shop/invoices/{$invoice->id}/cancel")->assertSessionHasNoErrors();
    Http::assertSent(fn (Sent $sent): bool => str_ends_with($sent->url(), '/documents/99/cancel') && $sent['cancellation_recipients'] === 'vevo@example.com');
    $this->get("/rendeles/{$order->token}/szamla/{$invoice->id}")->assertOk()->assertSee('%PDF-1.4 billingo', false);

    // A rate Billingo does not know: nothing is sent, and the shop is told why.
    $other = ($this->buy)('transfer', 1);
    DB::table('shop_order_lines')->where('order_id', $other->id)->update(['vat_name' => '25,5% (FI)', 'vat_rate' => 2550]);
    $this->post("/admin/shop/orders/{$other->id}/invoice")->assertSessionHasErrors(['invoice' => 'A Billingo nem ismeri ezt az ÁFA-kulcsot: 25,5%. Ezt a számlát a Billingóban kell kiállítani.']);
});

test('the settings: keys never come back, the Agent key in lower case', function (): void {
    Http::fake(['api.billingo.hu/v3/document-blocks*' => Http::response(['data' => [['id' => 42, 'name' => 'Webshop', 'prefix' => 'WEB']]])]);
    $this->actingAs($this->developer)->get('/admin/shop/invoicing')->assertOk()->assertDontSee('agent-kulcs')->assertDontSee('billingo-kulcs')
        ->assertInertia(fn ($page) => $page->where('hasSecret.szamlazz_key', true)->where('blocks.0', ['id' => 42, 'name' => 'Webshop (WEB)']));

    $values = ['provider' => 'szamlazz', 'electronic' => true, 'prefix' => '', 'block' => null, 'secrets' => ['szamlazz_key' => '', 'billingo_key' => '']];
    $this->put('/admin/shop/invoicing', $values)->assertSessionHasNoErrors();
    expect(app(Settings::class)->string('shop.szamlazz_key'))->toBe('agent-kulcs');
    $this->put('/admin/shop/invoicing', [...$values, 'secrets' => ['szamlazz_key' => ' UJ-KULCS ', 'billingo_key' => '']])->assertSessionHasNoErrors();
    expect(app(Settings::class)->string('shop.szamlazz_key'))->toBe('uj-kulcs');

    app(Settings::class)->set(['shop.billingo_key' => '']);
    $this->put('/admin/shop/invoicing', [...$values, 'provider' => 'billingo'])->assertSessionHasErrors('secrets.billingo_key')->assertSessionDoesntHaveErrors('block');
    $this->put('/admin/shop/invoicing', [...$values, 'provider' => 'billingo', 'secrets' => ['szamlazz_key' => '', 'billingo_key' => 'uj']])->assertSessionHasNoErrors();
    $this->put('/admin/shop/invoicing', [...$values, 'provider' => 'billingo'])->assertSessionHasErrors('block');
    $this->put('/admin/shop/invoicing', [...$values, 'prefix' => 'W B'])->assertSessionHasErrors('prefix');

    $writer = User::factory()->create(['role_id' => Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['shop.orders']])->id]);
    $this->actingAs($writer)->get('/admin/shop/invoicing')->assertForbidden();
    $this->actingAs($writer)->put('/admin/shop/invoicing', $values)->assertForbidden();
});

test('money that comes for a cancelled order makes no invoice by itself', function (): void {
    ($this->szamlazzAnswers)();
    $order = ($this->buy)('transfer');
    $this->actingAs($this->developer)->put("/admin/shop/orders/{$order->id}", ['status' => 'cancelled', 'payment_status' => 'pending', 'notify' => false]);
    $this->put("/admin/shop/orders/{$order->id}", ['status' => 'cancelled', 'payment_status' => 'paid', 'notify' => false])->assertSessionHasNoErrors();
    expect(Invoice::query()->count())->toBe(0);

    $this->post("/admin/shop/orders/{$order->id}/invoice")->assertSessionHasNoErrors();
    expect(Invoice::query()->sole()->status)->toBe('issued');
});

test('a storno whose answer was lost is looked for before it is made again', function (): void {
    ($this->szamlazzAnswers)();
    $order = ($this->buy)('transfer');
    ($this->markPaid)($order);
    $invoice = Invoice::query()->sole();
    $this->szamlazz->down = true;
    $this->post("/admin/shop/invoices/{$invoice->id}/cancel")->assertSessionHasErrors('invoice');
    expect(Invoice::query()->where('kind', 'storno')->sole()->status)->toBe('pending');

    $this->szamlazz->down = false;
    $this->szamlazz->sent = [];
    $this->post("/admin/shop/invoices/{$invoice->id}/cancel")->assertSessionHasNoErrors();
    expect($this->szamlazz->sent[0][0])->toBe('action-szamla_agent_xml')->and($invoice->refresh()->status)->toBe('cancelled');
});

test('cash on delivery: the money came, and the invoicing service hears about it', function (): void {
    ($this->szamlazzAnswers)();
    $order = ($this->buy)('cod');
    $this->actingAs($this->developer)->put("/admin/shop/orders/{$order->id}", ['status' => 'shipped', 'payment_status' => 'pending', 'notify' => false]);
    $invoice = Invoice::query()->sole();
    expect($invoice->paid_at)->toBeNull();

    // Refused: it is on the order, with a button to try again.
    $this->szamlazz->error = 'Hiányzó adat';
    ($this->markPaid)($order->refresh())->assertSessionHasNoErrors();
    expect($invoice->refresh()->paid_at)->toBeNull();
    app(Invoices::class)->payFailed($invoice->id, 'Számlázz.hu 57: Hiányzó adat');
    expect($order->events()->where('type', 'invoice_unpaid')->count())->toBe(1);

    $this->szamlazz->error = null;
    $this->szamlazz->sent = [];
    $this->post("/admin/shop/invoices/{$invoice->id}/pay")->assertSessionHasNoErrors();
    [$field, $xml] = $this->szamlazz->sent[0];
    expect($field)->toBe('action-szamla_agent_kifiz')
        ->and(array_map(fn ($node) => $node->getName(), iterator_to_array($xml->beallitasok->children(), false)))->toBe(['szamlaagentkulcs', 'szamlaszam', 'additiv', 'valaszVerzio'])
        ->and((string) $xml->beallitasok->szamlaszam)->toBe($invoice->number)->and((string) $xml->beallitasok->additiv)->toBe('false')
        ->and((string) $xml->kifizetes->jogcim)->toBe('utánvét')->and((string) $xml->kifizetes->osszeg)->toBe('3000')
        ->and($invoice->refresh()->paid_at)->not->toBeNull();

    // Once is enough.
    $this->post("/admin/shop/invoices/{$invoice->id}/pay")->assertSessionHasNoErrors();
    expect($this->szamlazz->sent)->toHaveCount(1);
    $writer = User::factory()->create(['role_id' => Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['shop.products']])->id]);
    $this->actingAs($writer)->post("/admin/shop/invoices/{$invoice->id}/pay")->assertForbidden();
});

test('an invoice made as a paid one is not told again; Billingo gets the payment of the others', function (): void {
    app(Settings::class)->set(['shop.invoicing' => ['provider' => 'billingo', 'electronic' => true, 'prefix' => '', 'block' => 42]]);
    Http::fake(['api.billingo.hu/v3/*' => fn (Sent $sent) => match (true) {
        str_ends_with($sent->url(), '/partners') => Http::response(['id' => 7], 201),
        str_ends_with($sent->url(), '/documents') => Http::response(['id' => 99, 'invoice_number' => 'BIL-2026-1'], 201),
        default => Http::response([]),
    }]);
    $order = ($this->buy)('transfer');
    ($this->markPaid)($order);
    expect(Invoice::query()->sole()->paid_at)->not->toBeNull();
    Http::assertNotSent(fn (Sent $sent): bool => str_ends_with($sent->url(), '/payments'));

    $other = ($this->buy)('cod');
    $this->put("/admin/shop/orders/{$other->id}", ['status' => 'shipped', 'payment_status' => 'pending', 'notify' => false]);
    ($this->markPaid)($other->refresh())->assertSessionHasNoErrors();
    Http::assertSent(fn (Sent $sent): bool => $sent->method() === 'PUT' && str_ends_with($sent->url(), '/documents/99/payments') && $sent->data()[0]['price'] === 3000.0 && $sent->data()[0]['payment_method'] === 'cash_on_delivery');
    expect($other->events()->where('type', 'invoice_paid')->count())->toBe(1);
});
