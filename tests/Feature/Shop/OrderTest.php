<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Shop\Cart\Cart;
use App\Shop\Cart\CartItem;
use App\Shop\Cart\CartService;
use App\Shop\Mail\NewOrderMail;
use App\Shop\Mail\OrderLinkMail;
use App\Shop\Mail\OrderMail;
use App\Shop\Models\Variant;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderAccess;
use App\Shop\Orders\OrderService;
use App\Shop\Orders\PurchaseEvent;
use App\Shop\Products\ProductService;
use App\Shop\Shipping\Tracking;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Mail::fake();
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->product = function (string $title, string $net, int $stock, array $changes = []): Variant {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save();
        app(ProductService::class)->save($entry, ['kind' => 'physical', 'vat' => 'normal', 'track_stock' => true, 'options' => [],
            'variants' => [['id' => null, 'values' => [], 'sku' => null, 'price' => $net, 'stock' => $stock, 'stock_before' => 0, 'weight' => null, 'media' => null, 'enabled' => true]], ...$changes], $this->developer);

        return ProductService::of($entry)->variants->sole();
    };
    app(Settings::class)->set([
        'shop.shipping' => [
            ['key' => 'futar', 'enabled' => true, 'kind' => 'delivery', 'names' => ['hu' => 'Futár', 'en' => 'Courier'], 'notes' => ['hu' => '1-2 nap'], 'price' => 10_000_000, 'vat' => 'normal', 'free_from' => 200_000_000],
            ['key' => 'bolt', 'enabled' => true, 'kind' => 'pickup', 'names' => ['hu' => 'Átvétel a boltban'], 'notes' => [], 'price' => 0, 'vat' => 'normal', 'free_from' => null],
            ['key' => 'regi', 'enabled' => false, 'kind' => 'delivery', 'names' => ['hu' => 'Régi futár'], 'notes' => [], 'price' => 0, 'vat' => 'normal', 'free_from' => null],
        ],
        'shop.payments' => ['cod' => ['enabled' => true, 'notes' => [], 'fee' => 3_000_000, 'vat' => 'normal'], 'transfer' => ['enabled' => true, 'notes' => ['hu' => "Számla: 111\nNév: Bolt"], 'fee' => 0, 'vat' => 'normal']],
        'shop.notify' => 'bolt@example.com',
    ]);
    $this->details = ['email' => 'vevo@example.com', 'name' => 'Kiss Anna', 'phone' => '+36 30 123 4567', 'zip' => '1111', 'city' => 'Budapest', 'address' => 'Fő u. 1.', 'shipping_method' => 'futar', 'payment_method' => 'cod'];
    /** A browser of its own, with its cookies. */
    $this->visitor = function (): object {
        return new class($this)
        {
            /** @var array<string, string> */
            public array $cookies = [];

            public function __construct(private mixed $test) {}

            /** @param array<string, mixed> $data */
            public function send(string $method, string $uri, array $data = [], array $server = []): TestResponse
            {
                $response = $this->test->call($method, $uri, $data, array_filter($this->cookies), [], $server);

                foreach ($response->headers->getCookies() as $cookie) {
                    $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
                }

                return $response;
            }

            public function total(): string
            {
                preg_match('/name="total" value="(\d+)"/', (string) $this->send('GET', '/penztar/osszegzes')->getContent(), $match);

                return $match[1] ?? '';
            }
        };
    };
    /** Through the whole shop, to the order. */
    $this->buy = function (Variant $variant, int $quantity = 1, array $details = []): array {
        $visitor = ($this->visitor)();
        $visitor->send('POST', '/kosar', ['variant' => $variant->id, 'quantity' => (string) $quantity])->assertRedirect('/kosar');
        $visitor->send('POST', '/penztar', [...$this->details, ...$details])->assertRedirect('/penztar/osszegzes');

        return [$visitor, $visitor->send('POST', '/penztar/osszegzes', ['total' => $visitor->total(), 'accept' => '1'])];
    };
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a purchase without a script: cart, details, summary, order', function (): void {
    $mug = ($this->product)('Bögre', '7866.1417', 10);
    $visitor = ($this->visitor)();

    $this->get('/termekek/bogre')->assertOk()->assertSee('action="/kosar"', false)->assertSee($mug->id);
    $visitor->send('POST', '/kosar', ['variant' => $mug->id, 'quantity' => '2'])->assertRedirect('/kosar');
    $cart = $visitor->send('GET', '/kosar')->assertOk()->assertSee('Bögre')->assertSee("19\u{a0}980\u{a0}Ft")->assertHeader('Referrer-Policy', 'same-origin');
    expect((string) $cart->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    expect($visitor->cookies['cms_cart_count'])->toBe('2')->and($cart->getContent())->toContain('<meta name="robots" content="noindex">');

    $visitor->send('GET', '/penztar')->assertOk()->assertSee('Futár')->assertSee("1\u{a0}270\u{a0}Ft")->assertSee('Átvétel a boltban')->assertDontSee('Régi futár')->assertSee("+ 381\u{a0}Ft");
    $visitor->send('POST', '/penztar', $this->details)->assertRedirect('/penztar/osszegzes');

    // 2 x 9990 + 1270 + 381
    $visitor->send('GET', '/penztar/osszegzes')->assertOk()->assertSee("21\u{a0}631\u{a0}Ft")->assertSee('Megrendelem, fizetési kötelezettséggel')->assertSee('Kiss Anna')->assertSee('ebből ÁFA (27%)');
    expect(Order::query()->count())->toBe(0)->and($mug->fresh()->stock)->toBe(10);

    $placed = $visitor->send('POST', '/penztar/osszegzes', ['total' => '216310000', 'accept' => '1']);
    $order = Order::query()->sole();
    $placed->assertRedirect("/rendeles/{$order->token}?uj=1");

    expect($order)->toMatchArray(['number' => now()->year.'-00001', 'total_gross' => 216_310_000, 'status' => 'new', 'payment_status' => 'pending', 'shipping_name' => 'Futár', 'email' => 'vevo@example.com'])
        ->and($order->shipping)->toBe(['name' => 'Kiss Anna', 'country' => 'HU', 'zip' => '1111', 'city' => 'Budapest', 'address' => 'Fő u. 1.'])
        ->and($order->lines()->pluck('line_gross', 'kind')->all())->toBe(['item' => 199_800_000, 'shipping' => 12_700_000, 'payment' => 3_810_000])
        ->and((int) $order->lines()->sum('line_net'))->toBe($order->total_net)
        ->and($mug->fresh()->stock)->toBe(8)->and($visitor->cookies['cms_cart_count'])->toBe('0')->and(Cart::query()->sole()->checkout)->toBeNull();

    $visitor->send('GET', "/rendeles/{$order->token}?uj=1")->assertOk()->assertSee('Köszönjük a rendelésed!')->assertSee($order->number)->assertSee("21\u{a0}631\u{a0}Ft")->assertHeader('Referrer-Policy', 'same-origin');
    Mail::assertQueued(OrderMail::class, fn (OrderMail $mail): bool => $mail->hasTo('vevo@example.com') && $mail->what === 'placed');
    Mail::assertQueued(NewOrderMail::class, fn (NewOrderMail $mail): bool => $mail->hasTo('bolt@example.com'));

    // Sent twice: the same order, and what comes next is a new cart.
    $visitor->send('POST', '/penztar/osszegzes', ['total' => '216310000', 'accept' => '1'])->assertRedirect("/rendeles/{$order->token}");
    $visitor->send('POST', '/kosar', ['variant' => $mug->id])->assertRedirect('/kosar');
    expect(Order::query()->count())->toBe(1)->and($mug->fresh()->stock)->toBe(8)->and(CartItem::query()->count())->toBe(1);
});

test('the price is never what the browser says', function (): void {
    $mug = ($this->product)('Bögre', '1000', 10);
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => $mug->id, 'price' => '1', 'unit_gross' => '1']);
    $visitor->send('POST', '/penztar', $this->details);

    foreach (['1', '', '-5', 'x'] as $total) {
        $visitor->send('POST', '/penztar/osszegzes', ['total' => $total, 'accept' => '1'])->assertStatus(422)->assertSee('közben megváltozott');
    }

    // The shop raises the price while the customer reads the summary.
    $seen = $visitor->total();
    $mug->forceFill(['net_price' => 20_000_000])->save();
    $visitor->send('POST', '/penztar/osszegzes', ['total' => $seen, 'accept' => '1'])->assertStatus(422)->assertSee("2\u{a0}540\u{a0}Ft");
    $visitor->send('POST', '/penztar/osszegzes', ['total' => $visitor->total()])->assertStatus(422)->assertSee('el kell fogadnod');
    expect(Order::query()->count())->toBe(0)->and($mug->fresh()->stock)->toBe(10);
});

test('the last piece goes to one customer only', function (): void {
    $mug = ($this->product)('Bögre', '1000', 1);
    $second = ($this->visitor)();
    $second->send('POST', '/kosar', ['variant' => $mug->id]);
    $second->send('POST', '/penztar', $this->details);
    $total = $second->total();

    ($this->buy)($mug)[1]->assertRedirect();
    $second->send('POST', '/penztar/osszegzes', ['total' => $total, 'accept' => '1'])->assertRedirect('/penztar');
    $second->send('GET', '/kosar')->assertOk()->assertSee('üres');

    expect(Order::query()->count())->toBe(1)->and($mug->fresh()->stock)->toBe(0);
    $this->get('/termekek/bogre')->assertSee('Elfogyott')->assertSee('disabled>Kosárba', false);
    ($this->visitor)()->send('POST', '/kosar', ['variant' => $mug->id])->assertStatus(422)->assertSee('most nem lehet a kosárba tenni');
});

test('the cart follows the stock and what is for sale', function (): void {
    $mug = ($this->product)('Bögre', '1000', 5);
    $hat = ($this->product)('Sapka', '2000', 5);
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => $mug->id, 'quantity' => '50']);
    $visitor->send('GET', '/kosar')->assertSee('már csak 5 db');
    $visitor->send('POST', '/kosar', ['variant' => $hat->id, 'quantity' => '2']);
    // By the line of the cart: the same variant can be there twice, with other texts.
    [$mugLine, $hatLine] = CartItem::query()->orderBy('id')->pluck('id')->all();
    $visitor->send('POST', '/kosar', ['quantities' => [$mugLine => '3', $hatLine => '1']]);
    expect(CartItem::query()->orderBy('id')->pluck('quantity')->all())->toBe([3, 1]);

    Entry::query()->where('title', 'Sapka')->update(['status' => 'draft']);
    $visitor->send('POST', '/kosar', ['quantities' => [], 'checkout' => '1'])->assertOk()->assertSee('már nem kapható');
    $visitor->send('POST', '/kosar', ['remove' => (string) $mugLine])->assertRedirect('/kosar');
    $visitor->send('GET', '/kosar')->assertSee('üres');
    $visitor->send('GET', '/penztar')->assertRedirect('/kosar');
});

test('a draft, a switched-off variant or one without a price cannot be bought', function (): void {
    $mug = ($this->product)('Bögre', '1000', 5);
    $add = fn (string $id) => ($this->visitor)()->send('POST', '/kosar', ['variant' => $id])->assertStatus(422);
    $mug->forceFill(['enabled' => false])->save();
    $add($mug->id);
    $mug->forceFill(['enabled' => true, 'net_price' => null])->save();
    $add($mug->id);
    $mug->forceFill(['net_price' => 1])->save();
    Entry::query()->where('type', 'product')->update(['published_at' => now()->addDay(), 'status' => 'scheduled']);
    $add($mug->id);
    $add('x');
    ($this->visitor)()->send('POST', '/kosar', ['variant' => ['x'], 'quantities' => 'x', 'remove' => ['y']])->assertRedirect('/kosar');
    expect(CartItem::query()->count())->toBe(0);
});

test('what is missing is asked, what was typed stays', function (): void {
    $mug = ($this->product)('Bögre', '1000', 5);
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => $mug->id]);
    $send = fn (array $changes) => $visitor->send('POST', '/penztar', [...$this->details, ...$changes]);

    $send(['name' => '', 'email' => 'nem cím', 'phone' => 'abc', 'city' => '"><script>x</script>'])->assertStatus(422)->assertSee('shop-error-name', false)->assertSee('shop-error-email', false)->assertSee('telefonszámnak')
        ->assertSee('value="&quot;&gt;&lt;script&gt;x', false)->assertDontSee('<script>x', false);
    $send(['shipping_method' => 'regi'])->assertStatus(422);
    $send(['payment_method' => 'ingyen'])->assertStatus(422);
    $send(['other_address' => '1'])->assertStatus(422)->assertSee('shop-error-shipping_zip', false);
    $send(['company' => 'Bolt Kft.'])->assertStatus(422)->assertSee('shop-error-tax_number', false);
    $send(['name' => ['x'], 'note' => ['y']])->assertStatus(422);
    $visitor->send('GET', '/penztar/osszegzes')->assertRedirect('/penztar');

    // Fetched in the shop: another address is not asked for.
    $send(['shipping_method' => 'bolt', 'other_address' => '1', 'payment_method' => 'transfer'])->assertRedirect('/penztar/osszegzes');
    $visitor->send('GET', '/penztar')->assertSee('value="Kiss Anna"', false);
    expect((string) Cart::query()->toBase()->value('checkout'))->not->toContain('Kiss');
});

test('shipping is free over the limit, and not needed for a service', function (): void {
    ($this->buy)(($this->product)('Drága', '15748.0315', 5))[1]->assertRedirect();
    expect(Order::query()->sole()->lines()->where('kind', 'shipping')->value('line_gross'))->toBe(0);

    $service = ($this->product)('Tanácsadás', '10000', 0, ['kind' => 'service', 'track_stock' => false]);
    ($this->buy)($service, details: ['shipping_method' => ''])[1]->assertRedirect();
    $order = Order::query()->where('number', 'like', '%-00002')->sole();
    expect($order->shipping)->toBeNull()->and($order->shipping_name)->toBeNull()->and($order->lines()->pluck('kind')->all())->toBe(['item', 'payment'])->and($service->fresh()->stock)->toBe(0);
});

test('a form of another site changes nothing', function (): void {
    $mug = ($this->product)('Bögre', '1000', 5);
    $visitor = ($this->visitor)();

    foreach ([['HTTP_SEC_FETCH_SITE' => 'cross-site'], ['HTTP_ORIGIN' => 'https://tamado.hu']] as $server) {
        $visitor->send('POST', '/kosar', ['variant' => $mug->id], $server);
    }

    expect(Cart::query()->count())->toBe(0);
    $visitor->send('POST', '/kosar', ['variant' => $mug->id], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    $visitor->send('POST', '/penztar', $this->details);
    $visitor->send('POST', '/penztar/osszegzes', ['total' => $visitor->total(), 'accept' => '1'], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertStatus(422);
    expect(Order::query()->count())->toBe(0);
});

test('nobody can send a flood of letters to one address', function (): void {
    $mug = ($this->product)('Bögre', '1000', 50);

    foreach (range(1, 5) as $ignored) {
        ($this->buy)($mug)[1]->assertRedirect();
    }

    ($this->buy)($mug)[1]->assertStatus(422)->assertSee('Túl sok rendelés');
    ($this->buy)($mug, details: ['email' => 'masik@example.com'])[1]->assertRedirect();
});

test('an order is seen by its secret address only', function (): void {
    $order = Order::query()->findOrFail((function (): string {
        ($this->buy)(($this->product)('Bögre', '1000', 5), details: ['payment_method' => 'transfer']);

        return Order::query()->sole()->id;
    })());

    $this->get("/rendeles/{$order->token}")->assertOk()->assertSee("Számla: 111\nNév: Bolt", false)->assertSee("Közlemény: {$order->number}")->assertDontSee('Köszönjük');
    foreach (['', $order->number, $order->id, str_repeat('a', 40), $order->token.'/x'] as $guess) {
        $this->get("/rendeles/{$guess}")->assertNotFound();
    }
    expect($order->toArray())->not->toHaveKey('token');

    app(Settings::class)->set(['tracking.ga4' => 'G-ABC1234']);
    $this->get("/rendeles/{$order->token}")->assertDontSee('G-ABC1234');
});

test('the letters hold the order, and a name is no link in them', function (): void {
    ($this->buy)(($this->product)('Bögre [x](https://tamado.hu)', '1000', 5), details: ['name' => '[Kattints](https://tamado.hu)', 'payment_method' => 'transfer', 'note' => '[y](https://tamado.hu)']);
    $order = Order::query()->sole();
    $customer = (new OrderMail($order->id, 'placed'))->render();
    $shop = (new NewOrderMail($order->id))->render();

    expect($customer)->toContain($order->number)->toContain("/rendeles/{$order->token}")->toContain('Számla')->not->toContain('href="https://tamado.hu')
        ->and($shop)->toContain("/admin/shop/orders/{$order->id}")->not->toContain('href="https://tamado.hu')->not->toContain($order->token);

    foreach (['new', 'processing', 'shipped', 'completed', 'cancelled'] as $what) {
        foreach (['hu', 'en', 'de'] as $locale) {
            app()->setLocale($locale);
            expect((new OrderMail($order->id, $what))->render())->not->toContain('shop_public.')->and((new OrderMail($order->id, $what))->envelope()->subject)->not->toContain('shop_public.');
        }
    }
});

test('in another language everything is in that language', function (): void {
    app(Settings::class)->set(['languages.others' => ['en']]);
    $mug = ($this->product)('Bögre', '1000', 5);
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/en/kosar', ['variant' => $mug->id])->assertRedirect('/en/kosar');
    $visitor->send('GET', '/en/kosar')->assertSee('Go to checkout')->assertSee('action="/en/kosar"', false);
    $visitor->send('GET', '/en/penztar')->assertSee('Courier');
    $visitor->send('POST', '/en/penztar', $this->details)->assertRedirect('/en/penztar/osszegzes');
    preg_match('/name="total" value="(\d+)"/', (string) $visitor->send('GET', '/en/penztar/osszegzes')->assertSee('Order with obligation to pay')->getContent(), $match);
    $visitor->send('POST', '/en/penztar/osszegzes', ['total' => $match[1], 'accept' => '1']);
    $order = Order::query()->sole();
    expect($order)->toMatchArray(['locale' => 'en', 'shipping_name' => 'Courier', 'payment_name' => 'Cash on delivery']);
    Mail::assertQueued(OrderMail::class, fn (OrderMail $mail): bool => $mail->locale === 'en');
});

test('the shop leads an order through its states, and the stock follows', function (): void {
    $mug = ($this->product)('Bögre', '1000', 5);
    ($this->buy)($mug, 2);
    $order = Order::query()->sole();
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $save = fn (array $changes) => $this->put("/admin/shop/orders/{$order->id}", ['status' => 'new', 'payment_status' => 'pending', 'tracking' => null, 'staff_note' => null, 'notify' => true, ...$changes]);

    expect($this->get('/admin/shop/orders?q=kiss')->assertOk()->inertiaProps('orders')['data'][0]['number'])->toBe($order->number)
        ->and($this->get('/admin/shop/orders?q=%25')->inertiaProps('orders')['data'])->toBe([])
        ->and($this->get('/admin/shop/orders?status=shipped')->inertiaProps('orders')['data'])->toBe([]);
    $this->get("/admin/shop/orders/{$order->id}")->assertOk();

    Mail::fake();
    $save(['payment_status' => 'paid', 'staff_note' => 'Törékeny'])->assertSessionHasNoErrors();
    Mail::assertNothingQueued();
    $save(['status' => 'shipped', 'payment_status' => 'paid', 'tracking' => 'GLS123']);
    Mail::assertQueued(OrderMail::class, fn (OrderMail $mail): bool => $mail->what === 'shipped');
    $this->get("/rendeles/{$order->token}")->assertSee('GLS123')->assertSee('kifizetve')->assertDontSee('Törékeny');

    $save(['status' => 'cancelled', 'notify' => false]);
    expect($mug->fresh()->stock)->toBe(5);
    $save(['status' => 'cancelled']);
    expect($mug->fresh()->stock)->toBe(5);

    // Sold to somebody else meanwhile: it cannot come back.
    $mug->forceFill(['stock' => 1])->save();
    $save(['status' => 'processing', 'staff_note' => 'nem marad'])->assertSessionHasErrors('status');
    expect($order->fresh())->toMatchArray(['status' => 'cancelled', 'staff_note' => null])->and($mug->fresh()->stock)->toBe(1);
    $mug->forceFill(['stock' => 2])->save();
    $save(['status' => 'processing'])->assertSessionHasNoErrors();
    expect($mug->fresh()->stock)->toBe(0)->and($order->events()->where('type', 'status')->count())->toBe(3);
});

test('an order stays what it was when the product changes or goes', function (): void {
    $mug = ($this->product)('Bögre', '1000', 5);
    ($this->buy)($mug);
    $entry = Entry::query()->where('title', 'Bögre')->sole();
    app(EntryService::class)->delete($entry, $this->developer);
    $order = Order::query()->sole();

    expect($order->lines()->where('kind', 'item')->sole())->toMatchArray(['name' => 'Bögre', 'variant_id' => null, 'unit_gross' => 12_700_000]);
    $this->get("/rendeles/{$order->token}")->assertOk()->assertSee('Bögre');
    $this->actingAs($this->developer)->put("/admin/shop/orders/{$order->id}", ['status' => 'cancelled', 'payment_status' => 'pending'])->assertSessionHasNoErrors();
});

test('the orders and the settings have their own rights', function (): void {
    ($this->buy)(($this->product)('Bögre', '1000', 5));
    $order = Order::query()->sole();
    $this->get('/admin/shop/orders')->assertRedirect('/admin/login');
    $this->actingAs(User::factory()->role('editor')->create());
    $this->get('/admin/shop/orders')->assertOk();
    $this->get('/admin/shop/checkout')->assertForbidden();
    $this->put('/admin/shop/checkout', [])->assertForbidden();

    $role = Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['shop.products']]);
    $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    $this->get('/admin/shop/orders')->assertForbidden();
    $this->get("/admin/shop/orders/{$order->id}")->assertForbidden();
    $this->put("/admin/shop/orders/{$order->id}", ['status' => 'cancelled', 'payment_status' => 'paid'])->assertForbidden();
});

test('the shipping and payment methods are set in the admin', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $form = json_decode((string) json_encode($this->get('/admin/shop/checkout')->assertOk()->inertiaProps('values')), true);
    expect($form['shipping'][0])->toMatchArray(['key' => 'futar', 'price' => '1000', 'free_from' => '20000']);
    $form['shipping'][] = ['key' => null, 'enabled' => true, 'kind' => 'pickup', 'names' => ['hu' => 'Raktár', 'xx' => 'kimarad'], 'notes' => [], 'price' => '0', 'vat' => 'low', 'free_from' => null];
    $form['payments']['cod']['fee'] = '500.5';

    $this->put('/admin/shop/checkout', $form)->assertSessionHasNoErrors();
    $saved = app(Settings::class)->get('shop.shipping');
    expect($saved[0]['key'])->toBe('futar')->and($saved[3])->toMatchArray(['names' => ['hu' => 'Raktár'], 'vat' => 'low'])->and($saved[3]['key'])->toMatch('/^[a-z0-9]{8}$/')
        ->and(app(Settings::class)->get('shop.payments')['cod']['fee'])->toBe(5_005_000);

    $form['shipping'][0]['price'] = '12x';
    $form['shipping'][1]['names'] = ['hu' => ''];
    $this->put('/admin/shop/checkout', $form)->assertSessionHasErrors(['shipping.0.price', 'shipping.1.names.hu']);
});

test('a shop without methods says so, old carts go', function (): void {
    $mug = ($this->product)('Bögre', '1000', 5);
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => $mug->id]);
    app(Settings::class)->set(['shop.payments' => []]);
    $visitor->send('GET', '/penztar')->assertOk()->assertSee('A rendelés most nem érhető el');

    $this->travel(CartService::DAYS + 1)->days();
    $visitor->send('GET', '/kosar')->assertSee('üres');
    expect(app(CartService::class)->purge())->toBe(1)->and(CartItem::query()->count())->toBe(0);
});

test('the addresses of the shop are taken', function (): void {
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Kosár', $this->developer);
    expect($page->path)->toBe('/kosar-2');
    $this->get('/kosar/valami')->assertNotFound();
    $this->get('/penztar')->assertRedirect('/kosar');
});

test('an old order shows only its state through the link; a key sent to its address opens it for a day', function (): void {
    ($this->buy)(($this->product)('Bögre', '1000', 5), details: ['payment_method' => 'transfer']);
    $order = Order::query()->sole();
    Mail::fake();
    $url = "/rendeles/{$order->token}";
    $this->get($url)->assertOk()->assertSee('Bögre');

    $this->travel(OrderAccess::DAYS + 1)->days();
    $this->get($url)->assertOk()->assertSee($order->number)->assertSee('Link kérése e-mailben')
        ->assertDontSee('Bögre')->assertDontSee($order->name);
    // Neither its invoices nor a payment through the bare link.
    $this->get("{$url}/szamla/1")->assertRedirect($url);

    // A form of another site sends nothing; three letters an hour at most.
    $this->post("{$url}/megnyitas", [], ['Origin' => 'https://evil.example'])->assertRedirect();
    Mail::assertNothingQueued();

    foreach (range(1, 5) as $try) {
        $this->post("{$url}/megnyitas")->assertRedirect("{$url}?megnyitas=1");
    }

    Mail::assertQueued(OrderLinkMail::class, 3);
    $this->get("{$url}?megnyitas=1")->assertOk()->assertSee('elküldtük a linket');

    $key = app(OrderAccess::class)->key($order);
    $this->get("{$url}?kulcs={$key}")->assertOk()->assertSee('Bögre');
    // Another last character, whatever the real one is.
    $wrong = substr($key, 0, -1).(str_ends_with($key, '0') ? '1' : '0');
    $this->get("{$url}?kulcs={$wrong}")->assertOk()->assertDontSee('Bögre');

    // A day later the key is over; a new secret (anonymising) ends every key at once.
    $fresh = app(OrderAccess::class)->key($order);
    $order->forceFill(['token' => Str::random(40)])->save();
    $this->get("/rendeles/{$order->token}?kulcs={$fresh}")->assertOk()->assertDontSee('Bögre');
    $this->travel(OrderAccess::KEY_HOURS + 1)->hours();
    $this->get("{$url}?kulcs={$key}")->assertNotFound();
});

test('a purchase is told once it is one, from a page without the codes of others (D-146)', function (): void {
    app(Settings::class)->set(['tracking.ga4' => 'G-ABC1234567']);
    $mug = ($this->product)('Bögre', '1000', 10);
    ($this->buy)($mug, 2);
    $order = Order::query()->sole();
    $page = (string) $this->get("/rendeles/{$order->token}")->assertOk()->getContent();

    // No code of Google on the page with the secret address: only the frame that tells it.
    expect($page)->not->toContain('googletagmanager')->toContain('/cms-meres')->toContain('no-referrer');
    preg_match('#data-cms-measure>(.*?)</script>#s', $page, $match);
    expect(json_decode($match[1], true))->toMatchArray(['name' => 'purchase', 'id' => $order->number, 'value' => 2000, 'currency' => 'HUF', 'shipping' => 1000])
        ->and($match[1])->not->toContain('Kiss')->not->toContain('example.com');

    app(OrderService::class)->setStatus($order, 'cancelled', $this->developer, notify: false);
    $this->get("/rendeles/{$order->token}")->assertDontSee('data-cms-measure>', false);
    app(OrderService::class)->setStatus($order->refresh(), 'new', $this->developer, notify: false);
    $this->travel(3)->days();
    expect(PurchaseEvent::of($order->refresh()))->toBeNull();
});

test('the parcel can be followed on the carrier\'s page', function (): void {
    $order = ($this->buy)(($this->product)('Bögre', '1000', 10));
    $order = Order::query()->sole();
    $save = fn (string $tracking) => $this->actingAs($this->developer)->put("/admin/shop/orders/{$order->id}", ['status' => 'shipped', 'payment_status' => 'pending', 'tracking' => $tracking, 'staff_note' => null, 'notify' => false])->assertSessionHasNoErrors();
    $methods = app(Settings::class)->get('shop.shipping');
    $follow = fn (): array => array_column(app(Tracking::class)->of($order->refresh()), 'url');

    $save('GLS12345, GLS67890');
    expect($follow())->toBe([null, null]);
    $methods[0]['carrier'] = 'gls';
    app(Settings::class)->set(['shop.shipping' => $methods]);
    expect($follow())->toBe(['https://gls-group.com/HU/hu/csomagkovetes/?match=GLS12345', 'https://gls-group.com/HU/hu/csomagkovetes/?match=GLS67890']);
    $this->get("/rendeles/{$order->token}")->assertSee('match=GLS12345" target="_blank"', false);
    expect((new OrderMail($order->id, 'shipped'))->render())->toContain('match=GLS67890');

    // A link of the shop goes as it is; words are no number, and nothing else than a web address is a link.
    $save('https://futar.example/x?id=1');
    expect($follow())->toBe(['https://futar.example/x?id=1']);
    $save('holnap 10 óra után');
    expect($follow())->toBe([null]);
    $save('javascript:alert(1)');
    expect($follow())->toBe([null]);

    $values = fn (array $changes): array => ['notify' => '', 'terms_page' => null, 'privacy_page' => null, 'payments' => [], 'shipping' => [['key' => 'futar', 'enabled' => true, 'kind' => 'delivery', 'names' => ['hu' => 'Futár'], 'notes' => [], 'countries' => [], 'price' => '0', 'vat' => 'normal', 'free_from' => null, ...$changes]]];
    $this->put('/admin/shop/checkout', $values(['carrier' => 'other', 'tracking_url' => 'https://futar.example/']))->assertSessionHasErrors('shipping.0.tracking_url');
    $this->put('/admin/shop/checkout', $values(['carrier' => 'other', 'tracking_url' => 'javascript:{code}']))->assertSessionHasErrors('shipping.0.tracking_url');
    $this->put('/admin/shop/checkout', $values(['carrier' => 'other', 'tracking_url' => 'https://futar.example/{code}', 'min_weight' => 500, 'max_weight' => 100]))->assertSessionHasErrors('shipping.0.max_weight')->assertSessionDoesntHaveErrors('shipping.0.tracking_url');
});

test('a shipping method takes parcels within its weights', function (): void {
    $methods = app(Settings::class)->get('shop.shipping');
    $methods[0]['max_weight'] = 2000;
    $methods[1] = [...$methods[1], 'min_weight' => 1500, 'max_weight' => 5000];
    app(Settings::class)->set(['shop.shipping' => $methods]);
    $stone = ($this->product)('Kő', '1000', 100, ['variants' => [['id' => null, 'values' => [], 'sku' => null, 'price' => '1000', 'stock' => 100, 'stock_before' => 0, 'weight' => 800, 'media' => null, 'enabled' => true]]]);
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => $stone->id, 'quantity' => '1']);
    $visitor->send('GET', '/penztar')->assertSee('Futár')->assertDontSee('Átvétel a boltban');
    $visitor->send('POST', '/penztar', $this->details)->assertRedirect('/penztar/osszegzes');

    // It got heavier since: the chosen method does not take it any more.
    $visitor->send('POST', '/kosar', ['variant' => $stone->id, 'quantity' => '2']);
    $visitor->send('GET', '/penztar')->assertDontSee('Futár')->assertSee('Átvétel a boltban');
    $visitor->send('GET', '/penztar/osszegzes')->assertRedirect('/penztar');
    $visitor->send('POST', '/kosar', ['variant' => $stone->id, 'quantity' => '9']);
    $visitor->send('GET', '/penztar')->assertSee('nehezebb annál');
});
