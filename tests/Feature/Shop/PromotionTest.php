<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\Schema\SchemaRepository;
use App\Core\Leads\LeadSources;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Core\System\MinutePassed;
use App\Shop\Cart\Cart;
use App\Shop\Cart\Reminders;
use App\Shop\Coupons\Coupon;
use App\Shop\Invoicing\InvoiceLine;
use App\Shop\Mail\CartReminderMail;
use App\Shop\Models\Variant;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderLine;
use App\Shop\Orders\OrderService;
use App\Shop\Products\ProductService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Mail::fake();
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    // Gross 1 000, 2 000 …: the nets of 27%.
    $this->net = fn (int $gross, int $rate = 27): string => number_format($gross / (1 + $rate / 100), 4, '.', '');
    $this->product = function (string $title, int $gross, array $changes = [], string $vat = 'normal'): Variant {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save();
        app(ProductService::class)->save($entry, ['kind' => 'physical', 'vat' => $vat, 'track_stock' => false, 'options' => [],
            'variants' => [['id' => null, 'values' => [], 'sku' => null, 'price' => ($this->net)($gross, $vat === 'low' ? 5 : 27), 'stock' => 0, 'stock_before' => 0, 'weight' => null, 'media' => null, 'enabled' => true, ...($changes['variant'] ?? [])]],
            ...array_diff_key($changes, ['variant' => true])], $this->developer);

        return ProductService::of($entry)->variants->sole();
    };
    $this->reprice = function (Variant $variant, int $gross, ?int $sale = null, array $changes = []): void {
        $entry = Entry::query()->where('translation_group', $variant->product->translation_group)->sole();
        $fresh = $variant->fresh();
        app(ProductService::class)->save($entry, ['kind' => 'physical', 'vat' => 'normal', 'track_stock' => false, 'options' => [],
            'variants' => [['id' => $variant->id, 'values' => [], 'sku' => null, 'price' => ($this->net)($gross), 'sale_price' => $sale === null ? null : ($this->net)($sale), 'stock' => 0, 'stock_before' => $fresh->stock, 'weight' => null, 'media' => null, 'enabled' => true]], ...$changes], $this->developer);
    };
    app(Settings::class)->set([
        'shop.shipping' => [['key' => 'futar', 'enabled' => true, 'kind' => 'delivery', 'names' => ['hu' => 'Futár'], 'notes' => [], 'price' => 15748031, 'vat' => 'normal', 'free_from' => null, 'countries' => []]],
        'shop.payments' => ['transfer' => ['enabled' => true, 'notes' => [], 'fee' => 0, 'vat' => 'normal']],
    ]);
    $this->cookies = [];
    $this->visit = function (string $method, string $uri, array $data = []): TestResponse {
        $response = $this->call($method, $uri, $data, $this->cookies);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    };
    $this->details = ['email' => 'vevo@example.com', 'name' => 'Kiss Anna', 'phone' => '+36 30 123 4567', 'zip' => '1111', 'city' => 'Budapest', 'address' => 'Fő u. 1.', 'shipping_method' => 'futar', 'payment_method' => 'transfer'];
    $this->order = function (array $details = []): TestResponse {
        ($this->visit)('POST', '/penztar', [...$this->details, ...$details])->assertRedirect('/penztar/osszegzes');
        preg_match('/name="total" value="(\d+)"/', (string) ($this->visit)('GET', '/penztar/osszegzes')->getContent(), $match);

        return ($this->visit)('POST', '/penztar/osszegzes', ['total' => $match[1] ?? '', 'accept' => '1']);
    };
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a sale shows the lowest price of the 30 days before it, and is what the cart takes', function (): void {
    $this->travel(-40)->days();
    $mug = ($this->product)('Bögre', 2000);
    $this->travelBack();
    $this->travel(-20)->days();
    ($this->reprice)($mug, 1800);
    $this->travelBack();
    $this->travel(-5)->days();
    ($this->reprice)($mug, 2500);
    $this->travelBack();

    // Not lower: no sale.
    $entry = Entry::query()->sole();
    $this->actingAs($this->developer)->putJson("/admin/shop/products/{$entry->id}", ['kind' => 'physical', 'vat' => 'normal', 'track_stock' => false, 'options' => [],
        'variants' => [['id' => $mug->id, 'values' => [], 'sku' => null, 'price' => ($this->net)(2500), 'sale_price' => ($this->net)(2600), 'stock' => 0, 'stock_before' => 0, 'weight' => null, 'media' => null, 'enabled' => true]]])
        ->assertJsonValidationErrors('variants.0.sale_price');

    ($this->reprice)($mug, 2500, 1500);
    expect($mug->fresh()->sale_reference)->toBe(18_000_000)->and(DB::table('shop_price_history')->where('variant_id', $mug->id)->orderByDesc('id')->value('gross_price'))->toBe(15_000_000);
    $this->get('/termekek/bogre')->assertSee("1\u{a0}500\u{a0}Ft", false)->assertSee("<s>1\u{a0}800\u{a0}Ft</s>", false)->assertSee('30 napos legalacsonyabb ár');

    ($this->visit)('POST', '/kosar', ['variant' => $mug->id, 'quantity' => '2']);
    ($this->visit)('GET', '/kosar')->assertSee("3\u{a0}000\u{a0}Ft", false);

    // Gone with the sale price.
    ($this->reprice)($mug, 2500);
    expect($mug->fresh()->sale_reference)->toBeNull();
    $this->get('/termekek/bogre')->assertSee("2\u{a0}500\u{a0}Ft", false)->assertDontSee('30 napos legalacsonyabb ár');
});

test('a timed sale begins and ends on its own', function (): void {
    $mug = ($this->product)('Bögre', 2000);
    ($this->reprice)($mug, 2000, 1000, ['sale_from' => now()->addDay()->startOfMinute()->toImmutable(), 'sale_until' => now()->addDays(3)->startOfMinute()->toImmutable()]);
    expect($mug->fresh()->product->sale_started_at)->toBeNull();
    $this->get('/termekek/bogre')->assertSee("2\u{a0}000\u{a0}Ft", false);

    $this->travel(25)->hours();
    event(new MinutePassed);
    $fresh = $mug->fresh();
    expect($fresh->product->sale_started_at)->not->toBeNull()->and($fresh->sale_reference)->toBe(20_000_000)->and($fresh->gross_price)->toBe(10_000_000);
    $this->get('/termekek/bogre')->assertSee("1\u{a0}000\u{a0}Ft", false)->assertSee("<s>2\u{a0}000\u{a0}Ft</s>", false);

    $this->travel(3)->days();
    event(new MinutePassed);
    expect($mug->fresh()->product->sale_started_at)->toBeNull()->and($mug->fresh()->gross_price)->toBe(20_000_000);
    $this->get('/termekek/bogre')->assertDontSee('<s>', false);
});

test('coupons are kept by those who may change the products', function (): void {
    $this->actingAs($this->developer)->post('/admin/shop/coupons', ['code' => ' nyar 10 ', 'kind' => 'percent', 'percent' => 10, 'enabled' => true])->assertSessionHasNoErrors();
    $coupon = Coupon::query()->sole();
    expect($coupon->code)->toBe('NYAR10');
    $this->post('/admin/shop/coupons', ['code' => 'NYAR10', 'kind' => 'fixed', 'amount' => '', 'enabled' => true])->assertSessionHasErrors(['code', 'amount']);
    $this->put("/admin/shop/coupons/{$coupon->id}", ['code' => 'NYAR10', 'kind' => 'fixed', 'amount' => '1000', 'enabled' => true, 'starts_at' => '2026-12-30T10:00', 'ends_at' => '2026-12-29T10:00'])->assertSessionHasErrors('ends_at');
    $this->get('/admin/shop/coupons')->assertOk()->assertInertia(fn ($page) => $page->where('coupons.0.code', 'NYAR10'));

    $role = Role::query()->forceCreate(['key' => 'rendelesek', 'name' => 'Rendelések', 'capabilities' => ['shop.orders']]);
    $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    $this->get('/admin/shop/coupons')->assertForbidden();
    $this->delete("/admin/shop/coupons/{$coupon->id}")->assertForbidden();
});

test('a coupon takes off by VAT rate, goes on the order and the invoice, and comes back with a cancel', function (): void {
    $mug = ($this->product)('Bögre', 6000);
    $book = ($this->product)('Könyv', 4000, [], 'low');
    Coupon::query()->forceCreate(['code' => 'EZER', 'kind' => 'fixed', 'amount' => 10_000_000, 'max_uses' => 1]);
    ($this->visit)('POST', '/kosar', ['variant' => $mug->id]);
    ($this->visit)('POST', '/kosar', ['variant' => $book->id]);

    ($this->visit)('POST', '/kosar', ['apply_coupon' => '1', 'coupon' => 'nincs'])->assertStatus(422)->assertSee('Nincs ilyen kupon.');
    ($this->visit)('POST', '/kosar', ['apply_coupon' => '1', 'coupon' => 'ezer'])->assertRedirect('/kosar');
    ($this->visit)('GET', '/kosar')->assertSee('Kupon: EZER')->assertSee("−1\u{a0}000\u{a0}Ft", false)->assertSee("9\u{a0}000\u{a0}Ft", false);
    ($this->order)()->assertRedirect();

    $order = Order::query()->with('lines')->sole();
    $discounts = $order->lines->where('kind', 'discount');
    expect($order->coupon_code)->toBe('EZER')
        ->and($discounts->pluck('line_gross', 'vat_name')->all())->toBe(['5%' => 4_000_000, '27%' => 6_000_000])
        // 10 000 of goods, 1 000 off, 2 000 of shipping.
        ->and($order->total_gross)->toBe(110_000_000)
        ->and(Coupon::query()->sole()->used)->toBe(1);
    expect(array_sum(array_map(fn (InvoiceLine $line): int => $line->gross, InvoiceLine::of($order))))->toBe($order->total_gross)
        ->and(collect(InvoiceLine::of($order))->firstWhere('gross', -6_000_000))->not->toBeNull();
    $this->get("/rendeles/{$order->token}")->assertSee('Kedvezmény (EZER)')->assertSee("−600\u{a0}Ft", false);

    // Its last use is gone; a cancelled order gives it back.
    ($this->visit)('POST', '/kosar', ['variant' => $mug->id]);
    ($this->visit)('POST', '/kosar', ['apply_coupon' => '1', 'coupon' => 'EZER'])->assertStatus(422)->assertSee('Ez a kupon elfogyott.');
    app(OrderService::class)->setStatus($order, 'cancelled', $this->developer, notify: false);
    expect(Coupon::query()->sole()->used)->toBe(0);
});

test('free shipping, a category of its own, and once to an address', function (): void {
    $group = fn (string $name, ?string $parent = null): Term => Term::query()->forceCreate(['taxonomy' => 'product_category', 'name' => $name, 'slug' => Str::slug($name), 'locale' => 'hu', 'parent_id' => $parent, 'translation_group' => strtolower((string) Str::ulid())]);
    $clothes = $group('Ruhák');
    $shirts = $group('Pólók', $clothes->id);
    $shirt = ($this->product)('Póló', 5000);
    Entry::query()->where('title', 'Póló')->sole()->terms()->attach($shirts->id);
    $mug = ($this->product)('Bögre', 3000);
    Coupon::query()->forceCreate(['code' => 'RUHA20', 'kind' => 'percent', 'percent' => 20, 'categories' => [$clothes->translation_group], 'once_per_email' => true]);
    Coupon::query()->forceCreate(['code' => 'INGYEN', 'kind' => 'shipping', 'min_total' => 100_000_000]);

    ($this->visit)('POST', '/kosar', ['variant' => $mug->id]);
    ($this->visit)('POST', '/kosar', ['apply_coupon' => '1', 'coupon' => 'RUHA20'])->assertStatus(422)->assertSee('nem érvényes');
    ($this->visit)('POST', '/kosar', ['variant' => $shirt->id]);
    ($this->visit)('POST', '/kosar', ['apply_coupon' => '1', 'coupon' => 'RUHA20'])->assertRedirect('/kosar');
    // 20% of the shirt only.
    ($this->visit)('GET', '/kosar')->assertSee("−1\u{a0}000\u{a0}Ft", false);
    ($this->order)()->assertRedirect();
    expect(Order::query()->sole()->lines->where('kind', 'discount')->sum('line_gross'))->toBe(10_000_000);

    // The same address again: the coupon goes, and it is said.
    $this->cookies = [];
    ($this->visit)('POST', '/kosar', ['variant' => $shirt->id]);
    ($this->visit)('POST', '/kosar', ['apply_coupon' => '1', 'coupon' => 'RUHA20'])->assertRedirect('/kosar');
    ($this->visit)('POST', '/penztar', $this->details);
    ($this->visit)('GET', '/penztar/osszegzes')->assertSee('A(z) RUHA20 kupont levettük')->assertSee('már felhasználtad');
    expect(Cart::query()->whereNull('order_id')->sole()->coupon_code)->toBeNull();

    ($this->visit)('POST', '/kosar', ['apply_coupon' => '1', 'coupon' => 'INGYEN'])->assertStatus(422)->assertSee("10\u{a0}000\u{a0}Ft feletti");
    ($this->visit)('POST', '/kosar', ['variant' => $shirt->id, 'quantity' => '1']);
    ($this->visit)('POST', '/kosar', ['apply_coupon' => '1', 'coupon' => 'INGYEN'])->assertRedirect('/kosar');
    ($this->order)()->assertRedirect();
    $order = Order::query()->latest('created_at')->latest('id')->first();
    expect($order->lines->firstWhere('kind', 'shipping')->line_gross)->toBe(0)->and($order->total_gross)->toBe(100_000_000);
});

test('the reminder of a cart left: only to who asked, once, with the way back and out', function (): void {
    $mug = ($this->product)('Bögre', 2000);
    ($this->visit)('POST', '/kosar', ['variant' => $mug->id]);
    ($this->visit)('GET', '/penztar')->assertDontSee('name="remind"', false);

    app(Settings::class)->set(['shop.reminders' => true]);
    ($this->visit)('GET', '/penztar')->assertSee('name="remind"', false);
    ($this->visit)('POST', '/penztar', [...$this->details, 'remind' => '1'])->assertRedirect('/penztar/osszegzes');
    $cart = Cart::query()->sole();
    expect($cart->remind_from)->not->toBeNull()// Keyed with the site's secret: not the plain hash anybody could compute.
        ->and($cart->email_hash)->toBe(Reminders::hash('Vevo@Example.com'))->not->toBe(hash('sha256', 'vevo@example.com'));

    // Somebody else did not ask.
    $other = $this->first = $this->cookies;
    $this->cookies = [];
    ($this->visit)('POST', '/kosar', ['variant' => $mug->id]);
    ($this->visit)('POST', '/penztar', [...$this->details, 'email' => 'mas@example.com']);

    event(new MinutePassed);
    Mail::assertNothingQueued();
    $this->travel(25)->hours();
    event(new MinutePassed);
    event(new MinutePassed);
    Mail::assertQueuedCount(1);
    $token = null;
    Mail::assertQueued(CartReminderMail::class, function (CartReminderMail $mail) use (&$token): bool {
        $token = $mail->token;

        return $mail->hasTo('vevo@example.com') && str_contains($mail->render(), 'Bögre') && str_contains($mail->render(), "/kosar/leiratkozas/{$mail->token}");
    });

    // The link brings the cart into another browser; a mail scanner opening it takes it from nobody.
    $first = $this->first;
    $this->cookies = [];
    ($this->visit)('GET', "/kosar/vissza/{$token}")->assertRedirect('/kosar');
    ($this->visit)('GET', '/kosar')->assertSee('Bögre');
    $this->cookies = $first;
    ($this->visit)('GET', '/kosar')->assertSee('Bögre');
    $this->get("/kosar/leiratkozas/{$token}")->assertOk()->assertSee('Leiratkoztál');
    expect($cart->fresh()->email_hash)->toBeNull();
    $this->get('/kosar/leiratkozas/'.str_repeat('a', 40))->assertSee('már nem érvényes');
    $this->cookies = $other;
});

test('an order keeps where the customer came from, with its value, until its data goes', function (): void {
    app(Settings::class)->set([LeadSources::SETTING => true]);
    $mug = ($this->product)('Bögre', 2000);
    ($this->visit)('POST', '/kosar', ['variant' => $mug->id]);
    ($this->visit)('POST', '/penztar', $this->details)->assertRedirect('/penztar/osszegzes');
    $summary = (string) ($this->visit)('GET', '/penztar/osszegzes')->getContent();
    expect($summary)->toContain('method="post" data-cms-lead');
    preg_match('/name="total" value="(\d+)"/', $summary, $match);
    ($this->visit)('POST', '/penztar/osszegzes', ['total' => $match[1], 'accept' => '1', 'cms_lead' => json_encode(['gclid' => 'Cj0-shop', 'landing' => '/termekek/bogre'])])->assertRedirect();

    $order = Order::query()->sole();
    expect(app(LeadSources::class)->of('order', $order->id))->toMatchArray(['channel' => 'paid', 'source' => 'google', 'gclid' => 'Cj0-shop', 'value' => $order->total_gross, 'currency' => 'HUF']);
    $this->actingAs($this->developer)->get("/admin/shop/orders/{$order->id}")->assertInertia(fn ($page) => $page->where('order.lead.landing_page', '/termekek/bogre'));

    // What the shop knows is told whoever asks for their data.
    OrderLine::query()->where('order_id', $order->id)->where('kind', 'item')->update(['custom' => json_encode([['id' => 'a', 'type' => 'text', 'label' => 'Gravírozás', 'value' => 'Annának']])]);
    expect(json_encode(app(PersonalData::class)->find('vevo@example.com'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->toContain('Gravírozás: Annának')->toContain('Cj0-shop')->toContain('/termekek/bogre');

    app(PersonalData::class)->erase('vevo@example.com');
    expect(OrderLine::query()->whereNotNull('custom')->count())->toBe(0);
    expect(app(LeadSources::class)->of('order', $order->id))->toBeNull();
});

test('no reminder to who has ordered since in another browser', function (): void {
    app(Settings::class)->set(['shop.reminders' => true]);
    $mug = ($this->product)('Bögre', 2000);
    ($this->visit)('POST', '/kosar', ['variant' => $mug->id]);
    ($this->visit)('POST', '/penztar', [...$this->details, 'remind' => '1'])->assertRedirect('/penztar/osszegzes');
    $this->cookies = [];
    ($this->visit)('POST', '/kosar', ['variant' => $mug->id]);
    ($this->order)()->assertRedirect();

    $this->travel(25)->hours();
    event(new MinutePassed);
    Mail::assertNotQueued(CartReminderMail::class);
});

test('a cancelled order puts back what it took, whatever the product counts since', function (): void {
    $mug = ($this->product)('Bögre', 2000, ['track_stock' => true, 'variant' => ['stock' => 5]]);
    $book = ($this->product)('Könyv', 2000);
    ($this->visit)('POST', '/kosar', ['variant' => $mug->id, 'quantity' => '2']);
    ($this->visit)('POST', '/kosar', ['variant' => $book->id, 'quantity' => '1']);
    ($this->order)()->assertRedirect();
    $order = Order::query()->sole();
    expect($mug->fresh()->stock)->toBe(3)->and(OrderLine::query()->where('variant_id', $mug->id)->sole()->stock_taken)->toBeTrue();

    $mug->product->forceFill(['track_stock' => false])->save();
    $book->product->forceFill(['track_stock' => true])->save();
    app(OrderService::class)->setStatus($order, 'cancelled', $this->developer, notify: false);
    expect($mug->fresh()->stock)->toBe(5)->and($book->fresh()->stock)->toBe(0);
});

test('a Hungarian tax number is checked, another one is not', function (): void {
    $mug = ($this->product)('Bögre', 2000);
    ($this->visit)('POST', '/kosar', ['variant' => $mug->id]);
    ($this->visit)('POST', '/penztar', [...$this->details, 'company' => 'Kft.', 'tax_number' => '12345678-1-42'])->assertStatus(422)->assertSee('Ez nem magyar adószám');
    ($this->visit)('POST', '/penztar', [...$this->details, 'company' => 'Kft.', 'tax_number' => '12345676-1-42'])->assertRedirect('/penztar/osszegzes');
});

test('a coupon can leave out what is on sale', function (): void {
    $cap = ($this->product)('Sapka', 2000, ['variant' => ['sale_price' => ($this->net)(1000)]]);
    $mug = ($this->product)('Bögre', 3000);
    $this->actingAs($this->developer)->post('/admin/shop/coupons', ['code' => 'TIZ', 'kind' => 'percent', 'percent' => 10, 'not_on_sale' => true, 'enabled' => true])->assertSessionHasNoErrors();

    ($this->visit)('POST', '/kosar', ['variant' => $cap->id]);
    ($this->visit)('POST', '/kosar', ['apply_coupon' => '1', 'coupon' => 'TIZ'])->assertStatus(422)->assertSee('akciós termékekre nem érvényes');
    ($this->visit)('POST', '/kosar', ['variant' => $mug->id]);
    ($this->visit)('POST', '/kosar', ['apply_coupon' => '1', 'coupon' => 'TIZ'])->assertRedirect('/kosar');
    // Of the mug only.
    ($this->visit)('GET', '/kosar')->assertSee("−300\u{a0}Ft", false);
});
