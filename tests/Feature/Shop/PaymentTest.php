<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Payments\Payment;
use App\Core\Payments\Payments;
use App\Core\Settings\Settings;
use App\Core\System\MinutePassed;
use App\Shop\Coupons\Coupon;
use App\Shop\Mail\NewOrderMail;
use App\Shop\Mail\OrderMail;
use App\Shop\Mail\PaymentProblemMail;
use App\Shop\Models\Variant;
use App\Shop\Orders\Order;
use App\Shop\Products\ProductService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

const BARION_ID = '6faf16e245e44bc0b60aebad6aeb9ec2';
const SIMPLE_KEY = 'FxDa5w314kLlNseq2sKuVwaqZshZT5d6';

beforeEach(function (): void {
    Mail::fake();
    Http::preventStrayRequests();
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), 'Bögre', $this->developer);
    $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save();
    app(ProductService::class)->save($entry, ['kind' => 'physical', 'vat' => 'normal', 'track_stock' => true, 'options' => [],
        'variants' => [['id' => null, 'values' => [], 'sku' => null, 'price' => '7866.1417', 'stock' => 5, 'stock_before' => 0, 'weight' => null, 'media' => null, 'enabled' => true]]], $this->developer);
    $this->mug = ProductService::of($entry)->variants->sole();
    $online = ['enabled' => true, 'notes' => [], 'fee' => 5_000_000, 'vat' => 'normal'];
    app(Settings::class)->set([
        'shop.shipping' => [['key' => 'bolt', 'enabled' => true, 'kind' => 'pickup', 'names' => ['hu' => 'Átvétel a boltban'], 'notes' => [], 'price' => 0, 'vat' => 'normal', 'free_from' => null]],
        'shop.payments' => ['barion' => $online, 'simplepay' => $online, 'stripe' => $online],
        'payments.gateways' => ['barion' => ['test' => true, 'payee' => 'bolt@example.com'], 'simplepay' => ['test' => true, 'merchant' => 'PUBLICTESTHUF', 'company' => 'Próba Kft.', 'seat' => '1111 Budapest, Fő u. 1.'], 'stripe' => ['test' => true]],
        'payments.barion_key' => 'barion-titok', 'payments.simplepay_key' => SIMPLE_KEY, 'payments.stripe_key' => 'sk_test_abc', 'payments.stripe_webhook' => 'whsec_abc',
        'shop.notify' => 'bolt@example.com',
    ]);
    $this->cookies = [];
    $this->visit = function (string $method, string $uri, array $data = [], array $server = []): TestResponse {
        $response = $this->call($method, $uri, $data, array_filter($this->cookies), [], $server);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    };
    /** Through the shop, to the provider's page: 9 990 Ft. */
    $this->buy = function (string $payment): TestResponse {
        ($this->visit)('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => '1']);
        ($this->visit)('POST', '/penztar', ['email' => 'vevo@example.com', 'name' => 'Kiss Anna', 'phone' => '+36 30 123 4567', 'zip' => '1111', 'city' => 'Budapest', 'address' => 'Fő u. 1.', 'shipping_method' => 'bolt', 'payment_method' => $payment])->assertRedirect('/penztar/osszegzes');
        preg_match('/name="total" value="(\d+)"/', (string) ($this->visit)('GET', '/penztar/osszegzes')->getContent(), $match);

        return ($this->visit)('POST', '/penztar/osszegzes', ['total' => $match[1], 'accept' => '1']);
    };
    $this->stock = fn (): int => (int) Variant::query()->whereKey($this->mug->id)->value('stock');

    // Barion as it would answer; the tests change what it says.
    $this->barion = (object) ['status' => 'Prepared', 'total' => 9990, 'currency' => 'HUF', 'refunds' => [], 'down' => false, 'starts' => 0, 'states' => 0];
    $this->barionAnswers = function (): void {
        Http::fake(['api.test.barion.com/*' => function (Sent $sent) {
            if ($this->barion->down) {
                throw new ConnectionException('down');
            }

            if (str_ends_with($sent->url(), '/Payment/Start')) {
                return Http::response(['PaymentId' => sprintf('%032x', ++$this->barion->starts), 'Errors' => []]);
            }

            if (str_ends_with($sent->url(), '/Payment/Refund')) {
                $this->barion->refunds[] = $sent['TransactionsToRefund'][0]['AmountToRefund'];

                return Http::response(['RefundedTransactions' => [['Status' => 'Succeeded']], 'Errors' => []]);
            }

            $this->barion->states++;
            $ref = Payment::query()->where('provider_id', basename(dirname($sent->url())))->value('ref');

            return Http::response(['Status' => $this->barion->status, 'PaymentRequestId' => $ref, 'Currency' => $this->barion->currency, 'Total' => $this->barion->refunds === [] ? $this->barion->total : 0, 'Errors' => [], 'Transactions' => [
                ['TransactionId' => 'fo', 'POSTransactionId' => $ref, 'Total' => $this->barion->total, 'Status' => 'Succeeded', 'TransactionType' => 'CardPayment', 'RelatedId' => null],
                ['TransactionId' => 'dij', 'POSTransactionId' => null, 'Total' => 100, 'Status' => 'Succeeded', 'TransactionType' => 'GatewayFee', 'RelatedId' => null],
                ...array_map(fn (mixed $amount): array => ['TransactionId' => 'vissza', 'POSTransactionId' => $ref, 'Total' => $amount, 'Status' => 'Succeeded', 'TransactionType' => 'RefundToBankCard', 'RelatedId' => 'fo'], $this->barion->refunds),
            ]]);
        }]);
    };
    $this->notifyBarion = fn (Payment $payment): TestResponse => $this->post("/fizetes-ertesites/barion?paymentId={$payment->provider_id}");
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('Barion: the order is paid only when Barion says so', function (): void {
    ($this->barionAnswers)();
    ($this->buy)('barion')->assertStatus(303)->assertRedirect('https://secure.test.barion.com/Pay?id='.sprintf('%032x', 1));

    $order = Order::query()->sole();
    $payment = Payment::query()->sole();
    // No fee for paying online, even when one is left in the settings.
    expect($order->total_gross)->toBe(99_900_000)->and(($this->stock)())->toBe(4);
    Http::assertSent(fn (Sent $sent): bool => $sent->hasHeader('x-pos-key', 'barion-titok') && $sent['Currency'] === 'HUF' && $sent['OrderNumber'] === $order->number
        && $sent['Transactions'][0]['Total'] === 9990 && $sent['Transactions'][0]['Payee'] === 'bolt@example.com' && $sent['PaymentRequestId'] === $payment->ref
        && str_ends_with($sent['RedirectUrl'], "/rendeles/{$order->token}/fizetes") && str_ends_with($sent['CallbackUrl'], '/fizetes-ertesites/barion'));
    // The customer has a letter about the order, the shop waits for the money.
    Mail::assertQueued(OrderMail::class, fn (OrderMail $mail): bool => $mail->what === 'placed' && str_contains($mail->render(), '24 óráig'));
    Mail::assertNotQueued(NewOrderMail::class);

    // Coming back proves nothing.
    ($this->visit)('GET', "/rendeles/{$order->token}/fizetes")->assertRedirect("/rendeles/{$order->token}?fizetes=1");
    ($this->visit)('GET', "/rendeles/{$order->token}?fizetes=1")->assertOk()->assertSee('A fizetés még nem fejeződött be.')->assertSee('Fizetek most')->assertSee('H-EN-I-1064/2013');
    expect($order->refresh()->payment_status)->toBe('pending');

    $this->barion->status = 'Succeeded';
    ($this->visit)('GET', "/rendeles/{$order->token}/fizetes");
    expect($order->refresh()->payment_status)->toBe('paid')->and($payment->refresh()->status)->toBe('paid');
    ($this->visit)('GET', "/rendeles/{$order->token}?fizetes=1")->assertSee('Sikeres fizetés')->assertSee($payment->provider_id)->assertDontSee('Fizetek most');

    // The notification about the same thing does nothing more.
    ($this->notifyBarion)($payment)->assertOk();
    ($this->notifyBarion)($payment)->assertOk();
    Mail::assertQueuedCount(3);
    Mail::assertQueued(OrderMail::class, fn (OrderMail $mail): bool => $mail->what === 'paid' && str_contains($mail->render(), $order->number));
    Mail::assertQueued(NewOrderMail::class);
    expect($order->events()->where('type', 'payment')->count())->toBe(1);

    // Paid is paid: no second page.
    ($this->visit)('POST', "/rendeles/{$order->token}/fizetes")->assertRedirect("/rendeles/{$order->token}?fizetes=1");
    expect($this->barion->starts)->toBe(1);
});

test('paying again: the page that is open, then a new one', function (): void {
    ($this->barionAnswers)();
    ($this->buy)('barion');
    $order = Order::query()->sole();
    $pay = "/rendeles/{$order->token}/fizetes";

    ($this->visit)('POST', $pay)->assertRedirect('https://secure.test.barion.com/Pay?id='.sprintf('%032x', 1));
    $this->barion->status = 'Canceled';
    ($this->visit)('GET', $pay);
    ($this->visit)('GET', "/rendeles/{$order->token}?fizetes=1")->assertSee('Megszakítottad a fizetést.')->assertDontSee('Sikertelen');
    ($this->visit)('POST', $pay)->assertRedirect('https://secure.test.barion.com/Pay?id='.sprintf('%032x', 2));
    expect(Payment::query()->orderBy('id')->pluck('status')->all())->toBe(['cancelled', 'started']);

    // Refused by the bank: with the number the customer can refer to.
    $this->barion->status = 'Failed';
    ($this->visit)('GET', $pay);
    ($this->visit)('GET', "/rendeles/{$order->token}?fizetes=1")->assertSee('Sikertelen fizetés.')->assertSee(sprintf('%032x', 2));

    // Started from another site, with a wrong code, or on a cancelled order: no.
    ($this->visit)('POST', $pay, [], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertRedirect("/rendeles/{$order->token}");
    ($this->visit)('POST', '/rendeles/'.str_repeat('a', 40).'/fizetes')->assertNotFound();
    $order->forceFill(['status' => 'cancelled'])->save();
    ($this->visit)('POST', $pay);
    expect($this->barion->starts)->toBe(2);
});

test('a provider that does not answer: the order stays, and can be paid later', function (): void {
    ($this->barionAnswers)();
    $this->barion->down = true;
    $response = ($this->buy)('barion');
    $order = Order::query()->sole();
    $response->assertRedirect("/rendeles/{$order->token}?fizetes=hiba");
    ($this->visit)('GET', "/rendeles/{$order->token}?fizetes=hiba")->assertSee('A fizetési oldal most nem érhető el.')->assertDontSee('ConnectionException');
    expect(Payment::query()->sole()->error)->toContain('ConnectionException');

    $this->barion->down = false;
    ($this->visit)('POST', "/rendeles/{$order->token}/fizetes")->assertRedirect('https://secure.test.barion.com/Pay?id='.sprintf('%032x', 1));

    // Barion cannot be asked at the notification: it has to send it again.
    $this->barion->down = true;
    ($this->notifyBarion)(Payment::query()->whereNotNull('provider_id')->sole())->assertStatus(503);
    // Not about a payment of ours: nobody is asked.
    $this->post('/fizetes-ertesites/barion?paymentId='.BARION_ID)->assertOk();
    $this->post('/fizetes-ertesites/mas')->assertNotFound();
});

test('another amount or currency does not pay the order, and the shop hears about it', function (string $what, mixed $value): void {
    ($this->barionAnswers)();
    ($this->buy)('barion');
    $this->barion->status = 'Succeeded';
    $this->barion->{$what} = $value;
    $payment = Payment::query()->sole();
    ($this->notifyBarion)($payment)->assertOk();
    ($this->notifyBarion)($payment)->assertOk();

    expect(Order::query()->sole()->payment_status)->toBe('pending')->and($payment->refresh()->error)->toBe('mismatch');
    Mail::assertQueued(PaymentProblemMail::class, 1);
    Mail::assertQueued(PaymentProblemMail::class, fn (PaymentProblemMail $mail): bool => str_contains($mail->render(), 'más összeg'));
})->with([['total', 990], ['currency', 'EUR']]);

test('SimplePay: every message is signed', function (): void {
    $sign = fn (string $body, string $key = SIMPLE_KEY): string => base64_encode(hash_hmac('sha384', $body, $key, true));
    // The example of SimplePay's own documentation (3.2).
    expect($sign('{"salt":"f2dbffcef9a3ab94b618ddb59f0da637","merchant":"PUBLICTESTHUF","orderRef":"1853354717597262343977","currency":"HUF","customerEmail":"sdk_test@simplepay.com","language":"HU","sdkVersion":"SimplePay_PHP_SDK_2.1.5_250731:819df13a2304433007f4e3159610f623","methods":["CARD"],"total":"25","timeout":"2025-10-06T07:00:34+02:00","url":"https:\/\/sdk.simplepay.hu\/back.php"}'))
        ->toBe('ioi43JEN1utnzPTdJGjuU7we8zgyWh7s0NILYgN0PYLej3OnyjFohbI3YZ747J0v');

    $state = 'INIT';
    $key = SIMPLE_KEY;
    Http::fake(['sandbox.simplepay.hu/*' => function (Sent $sent) use (&$state, &$key, $sign) {
        expect($sent->header('Signature')[0])->toBe($sign($sent->body()))->and($sent['merchant'])->toBe('PUBLICTESTHUF')->and($sent['salt'])->toHaveLength(32);
        $body = (string) json_encode(match (basename($sent->url())) {
            'start' => ['transactionId' => 99844942, 'total' => 9990.0, 'paymentUrl' => 'https://sb-checkout.simplepay.hu/trx/abc'],
            'query' => ['transactions' => [['orderRef' => Payment::query()->value('ref'), 'total' => 9990.0, 'currency' => 'HUF', 'status' => $state]]],
            'refund' => ['refundTransactionId' => 99844943, 'refundTotal' => $sent['refundTotal']],
        });

        return Http::response($body, 200, ['Signature' => $sign($body, $key)]);
    }]);

    // The logo and the statement SimplePay asks for, before the payment starts.
    ($this->visit)('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => '1']);
    ($this->visit)('GET', '/penztar')->assertSee('Fizetesi_tajekoztato.pdf')->assertSee('Teszt üzemmód');
    $response = ($this->buy)('simplepay');
    $response->assertRedirect('https://sb-checkout.simplepay.hu/trx/abc');
    $order = Order::query()->sole();
    $payment = Payment::query()->sole();
    Http::assertSent(fn (Sent $sent): bool => $sent['total'] === '19980' && $sent['orderRef'] === $payment->ref && $sent['invoice']['zip'] === '1111' && $sent['twoStep'] === false);
    $payment->forceFill(['amount' => 99_900_000])->save();
    $order->forceFill(['total_gross' => 99_900_000])->save();

    // The customer is back before SimplePay has finished; what is in the address counts only when it is signed.
    $back = fn (string $event, string $with) => ($this->visit)('GET', "/rendeles/{$order->token}/fizetes?".http_build_query(['r' => base64_encode($json = (string) json_encode(['r' => 0, 't' => 99844942, 'e' => $event, 'm' => 'PUBLICTESTHUF', 'o' => $payment->ref])), 's' => $sign($json, $with)]));
    $back('FAIL', 'mas-kulcs');
    expect($payment->refresh()->status)->toBe('started');
    $back('SUCCESS', SIMPLE_KEY);
    expect($payment->refresh()->status)->toBe('authorized')->and($order->refresh()->payment_status)->toBe('pending');
    ($this->visit)('GET', "/rendeles/{$order->token}?fizetes=1")->assertSee('Sikeres fizetés')->assertSee('99844942')->assertDontSee('Fizetek most');

    // The notification: signed, and answered with a signed copy.
    $state = 'FINISHED';
    $body = (string) json_encode(['salt' => 'x', 'orderRef' => $payment->ref, 'method' => 'CARD', 'merchant' => 'PUBLICTESTHUF', 'transactionId' => 99844942, 'status' => 'FINISHED']);
    $notify = fn (string $signature): TestResponse => $this->call('POST', '/fizetes-ertesites/simplepay', server: ['HTTP_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], content: $body);
    $notify($sign($body, 'mas-kulcs'))->assertStatus(400);
    expect($order->refresh()->payment_status)->toBe('pending');
    $answer = $notify($sign($body))->assertOk();
    expect($order->refresh()->payment_status)->toBe('paid')
        ->and($answer->headers->get('Signature'))->toBe($sign((string) $answer->getContent()))
        ->and($answer->json('orderRef'))->toBe($payment->ref)->and($answer->json('receiveDate'))->toBeString();

    // An answer somebody else signed is no answer.
    $key = 'mas-kulcs';
    $this->actingAs($this->developer)->post("/admin/payments/{$payment->id}/refund", ['amount' => '90'])->assertSessionHasErrors('amount');
    expect($payment->refresh()->refunded)->toBe(0);
});

test('Stripe: the amounts in cents, the notifications signed', function (): void {
    app(Settings::class)->set(['shop.currency' => 'EUR']);
    app(ProductService::class)->repriceAll();
    $session = ['status' => 'open', 'payment_status' => 'unpaid'];
    Http::fake(['api.stripe.com/*' => function (Sent $sent) use (&$session) {
        expect($sent->hasHeader('Authorization', 'Bearer sk_test_abc'))->toBeTrue();
        $id = ['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'];

        return Http::response(match (true) {
            str_ends_with($sent->url(), '/refunds') => ['id' => 're_1', 'status' => 'succeeded'],
            $sent->method() === 'POST' => $id,
            default => [...$id, 'client_reference_id' => Payment::query()->value('ref'), 'currency' => 'eur', 'amount_total' => 999000, 'payment_intent' => ['id' => 'pi_1', 'status' => 'succeeded', 'latest_charge' => ['amount_refunded' => 0]], ...$session],
        });
    }]);
    ($this->buy)('stripe')->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');
    $order = Order::query()->sole();
    $payment = Payment::query()->sole();
    Http::assertSent(function (Sent $sent) use ($payment): bool {
        parse_str($sent->body(), $data);

        return $data['client_reference_id'] === $payment->ref && $data['line_items'][0]['price_data'] === ['currency' => 'eur', 'unit_amount' => '999000', 'product_data' => ['name' => $data['payment_intent_data']['description']]];
    });

    $session = ['status' => 'complete', 'payment_status' => 'paid'];
    $body = (string) json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['client_reference_id' => $payment->ref]]]);
    $notify = fn (int $time, string $secret, string $sent = ''): TestResponse => $this->call('POST', '/fizetes-ertesites/stripe', server: ['HTTP_STRIPE_SIGNATURE' => "t={$time},v1=".hash_hmac('sha256', "{$time}.{$body}", $secret).',v0=abc', 'CONTENT_TYPE' => 'application/json'], content: $sent ?: $body);
    $notify(time(), 'whsec_mas')->assertStatus(400);
    $notify(time() - 600, 'whsec_abc')->assertStatus(400);
    $notify(time(), 'whsec_abc', str_replace('completed', 'expired', $body))->assertStatus(400);
    expect($order->refresh()->payment_status)->toBe('pending');
    $notify(time(), 'whsec_abc')->assertOk();
    expect($order->refresh()->payment_status)->toBe('paid')->and($payment->refresh()->transaction_id)->toBe('pi_1');

    $this->actingAs($this->developer)->post("/admin/payments/{$payment->id}/refund", ['amount' => '12.345'])->assertSessionHasErrors('amount');
    $this->actingAs($this->developer)->post("/admin/payments/{$payment->id}/refund", ['amount' => '12.34'])->assertSessionHasNoErrors();
    Http::assertSent(fn (Sent $sent): bool => str_ends_with($sent->url(), '/refunds') && $sent['payment_intent'] === 'pi_1' && (int) $sent['amount'] === 1234 && $sent->hasHeader('Idempotency-Key'));
});

test('refunds: a part, then the rest, never more', function (): void {
    ($this->barionAnswers)();
    ($this->buy)('barion');
    $this->barion->status = 'Succeeded';
    $order = Order::query()->sole();
    $payment = Payment::query()->sole();
    $refund = fn (User $user, string $amount): TestResponse => $this->actingAs($user)->post("/admin/payments/{$payment->id}/refund", ['amount' => $amount]);

    // Not paid yet.
    $this->barion->status = 'Prepared';
    $refund($this->developer, '100')->assertSessionHasErrors('amount');
    $this->barion->status = 'Succeeded';
    ($this->notifyBarion)($payment);

    $writer = User::factory()->create(['role_id' => Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['shop.products', 'shop.settings']])->id]);
    $refund($writer, '100')->assertForbidden();
    $this->actingAs($writer)->post("/admin/payments/{$payment->id}/check")->assertForbidden();

    $refund($this->developer, '990')->assertSessionHasNoErrors();
    expect($payment->refresh()->refunded)->toBe(9_900_000)->and($order->refresh()->payment_status)->toBe('paid')->and($this->barion->refunds)->toBe([990]);
    Mail::assertQueued(OrderMail::class, fn (OrderMail $mail): bool => $mail->what === 'refunded' && str_contains($mail->render(), "990\u{a0}Ft"));

    $refund($this->developer, '9001')->assertSessionHasErrors('amount');
    // Barion made it, but its answer got lost, or it was made on Barion's own page: it counts.
    $this->barion->refunds[] = 1000;
    $refund($this->developer, '9000')->assertSessionHasErrors('amount');
    expect($payment->refresh()->refunded)->toBe(19_900_000);

    $this->get("/admin/shop/orders/{$order->id}")->assertInertia(fn ($page) => $page->where('payments.0.remaining', '8000')->where('payments.0.is_test', true));
    $refund($this->developer, '8000')->assertSessionHasNoErrors();
    expect($order->refresh()->payment_status)->toBe('refunded')->and($payment->refresh()->remaining())->toBe(0);
    // The stock is another question.
    expect(($this->stock)())->toBe(4)->and($order->status)->toBe('new');
});

test('the cron asks about the open payments, and lets go of the orders nobody paid', function (): void {
    ($this->barionAnswers)();
    ($this->buy)('barion');
    $order = Order::query()->sole();
    event(new MinutePassed);
    expect($this->barion->states)->toBe(0);

    $this->travel(11)->minutes();
    event(new MinutePassed);
    event(new MinutePassed);
    expect($this->barion->states)->toBe(1);

    // Open for a day: not while Barion says the customer may still pay.
    $this->travel(Payments::KEPT_HOURS)->hours();
    event(new MinutePassed);
    expect($order->refresh()->status)->toBe('new');
    $this->barion->status = 'Expired';
    $this->travel(31)->minutes();
    event(new MinutePassed);
    expect($order->refresh()->status)->toBe('cancelled')->and(($this->stock)())->toBe(5);
    Mail::assertQueued(OrderMail::class, fn (OrderMail $mail): bool => $mail->what === 'expired' && str_contains($mail->render(), 'nem érkezett meg'));

    // The money comes after all: it is kept, and somebody has to decide.
    $this->barion->status = 'Succeeded';
    ($this->notifyBarion)(Payment::query()->sole());
    expect($order->refresh()->payment_status)->toBe('paid')->and($order->status)->toBe('cancelled');
    Mail::assertQueued(PaymentProblemMail::class, fn (PaymentProblemMail $mail): bool => $mail->problem === 'cancelled' && str_contains($mail->render(), 'törölve volt'));
});

test('paid twice: the second one is told to the shop', function (): void {
    ($this->barionAnswers)();
    ($this->buy)('barion');
    $order = Order::query()->sole();
    $this->barion->status = 'Canceled';
    ($this->visit)('GET', "/rendeles/{$order->token}/fizetes");
    $this->barion->status = 'Prepared';
    ($this->visit)('POST', "/rendeles/{$order->token}/fizetes");
    $this->barion->status = 'Succeeded';
    Payment::query()->orderBy('id')->get()->each(fn (Payment $payment) => ($this->notifyBarion)($payment));

    Mail::assertQueued(PaymentProblemMail::class, fn (PaymentProblemMail $mail): bool => $mail->problem === 'twice');
    // One of them given back: the order is still paid.
    $this->actingAs($this->developer)->post('/admin/payments/'.Payment::query()->max('id').'/refund', ['amount' => '9990'])->assertSessionHasNoErrors();
    expect($order->refresh()->payment_status)->toBe('paid');
});

test('the settings: keys never come back, and a provider needs everything', function (): void {
    $page = $this->actingAs($this->developer)->get('/admin/site/payments')->assertOk();
    $page->assertDontSee('barion-titok')->assertDontSee(SIMPLE_KEY)->assertDontSee('sk_test_abc')
        ->assertInertia(fn ($page) => $page->where('hasSecret.barion_key', true)->where('values.gateways.barion.payee', 'bolt@example.com')->where('notifyUrls.stripe', url('/fizetes-ertesites/stripe')));
    expect(DB::table('settings')->where('key', 'payments.barion_key')->value('value'))->not->toContain('barion-titok');

    $off = ['enabled' => false, 'test' => true];
    $save = fn (array $gateways, array $secrets = []): TestResponse => $this->put('/admin/site/payments', ['gateways' => ['barion' => $off, 'simplepay' => $off, 'stripe' => $off, ...$gateways], 'secrets' => $secrets]);
    $save(['barion' => ['enabled' => true, 'test' => false, 'payee' => 'penz@example.com']], ['barion_key' => '', 'stripe_key' => ''])->assertSessionHasNoErrors();
    expect(app(Settings::class)->string('payments.barion_key'))->toBe('barion-titok')->and(app(Settings::class)->get('payments.gateways')['barion'])->toEqual(['payee' => 'penz@example.com', 'test' => false])
        // Switched off: its keys are gone.
        ->and(app(Settings::class)->string('payments.stripe_key'))->toBe('');
    app(Settings::class)->set(['payments.barion_key' => '']);
    $save(['barion' => ['enabled' => true, 'test' => false, 'payee' => '']])->assertSessionHasErrors(['secrets.barion_key', 'gateways.barion.payee']);
    $save(['stripe' => ['enabled' => true, 'test' => false]], ['stripe_key' => 'pk_live_abc', 'stripe_webhook' => 'whsec_x'])->assertSessionHasErrors('secrets.stripe_key');
    $this->actingAs(User::factory()->create())->get('/admin/site/payments')->assertForbidden();

    // The shop only takes one that is ready, in its own currency (Barion has no Danish crown).
    $payment = ['enabled' => false, 'notes' => [], 'fee' => '0', 'vat' => 'normal'];
    $values = ['notify' => null, 'terms_page' => null, 'privacy_page' => null, 'shipping' => [], 'payments' => ['cod' => $payment, 'transfer' => $payment, 'barion' => [...$payment, 'enabled' => true], 'simplepay' => $payment, 'stripe' => $payment]];
    $this->actingAs($this->developer)->put('/admin/shop/checkout', $values)->assertSessionHasErrors('payments.barion.enabled');
    app(Settings::class)->set(['payments.barion_key' => 'x']);
    $this->put('/admin/shop/checkout', $values)->assertSessionHasNoErrors();
    app(Settings::class)->set(['shop.currency' => 'DKK']);
    $this->put('/admin/shop/checkout', $values)->assertSessionHasErrors('payments.barion.enabled');
    ($this->visit)('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => '1']);
    ($this->visit)('GET', '/penztar')->assertDontSee('value="barion"', false);
});

test('a coupon that takes it all: nothing is asked of the provider, the order is paid', function (): void {
    Http::fake();
    Coupon::query()->forceCreate(['code' => 'AJANDEK', 'kind' => 'percent', 'percent' => 100]);
    ($this->visit)('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => '1']);
    ($this->visit)('POST', '/kosar', ['apply_coupon' => '1', 'coupon' => 'AJANDEK'])->assertRedirect('/kosar');
    ($this->buy)('barion')->assertRedirect();

    $order = Order::query()->sole();
    expect($order->total_gross)->toBe(0)->and($order->payment_status)->toBe('paid')->and(Payment::query()->count())->toBe(0);
    Http::assertNothingSent();
    Mail::assertQueued(NewOrderMail::class);
});
