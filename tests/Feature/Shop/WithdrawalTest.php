<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteTime;
use App\Shop\Cart\Cart;
use App\Shop\Mail\NewWithdrawalMail;
use App\Shop\Mail\OrderMail;
use App\Shop\Mail\WithdrawalMail;
use App\Shop\Models\Variant;
use App\Shop\Orders\Order;
use App\Shop\Products\ProductService;
use App\Shop\Withdrawals\Withdrawal;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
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

test('anybody can withdraw online, in the words of the law, and gets a proof at once', function (): void {
    ($this->buy)(($this->product)('Bögre', '1000', 5));
    $order = Order::query()->sole();
    Mail::fake();
    $visitor = ($this->visitor)();

    $visitor->send('GET', '/elallas')->assertOk()->assertSee('Elállás a szerződéstől')->assertSee('>Elállás megerősítése</button>', false);
    $visitor->send('POST', '/elallas', ['name' => 'Kiss Anna', 'email' => 'vevo@example.com', 'order_number' => $order->number, 'what' => "Csak a bögre\n[x](https://tamado.hu)"])->assertRedirect('/elallas?kesz=1');
    $visitor->send('GET', '/elallas?kesz=1')->assertSee('Megkaptuk a nyilatkozatodat');

    $withdrawal = Withdrawal::query()->sole();
    expect($withdrawal)->toMatchArray(['order_id' => $order->id, 'status' => 'new', 'email' => 'vevo@example.com'])->and($order->events()->where('type', 'withdrawal')->count())->toBe(1);
    Mail::assertQueued(WithdrawalMail::class, fn (WithdrawalMail $mail): bool => $mail->hasTo('vevo@example.com'));
    Mail::assertQueued(NewWithdrawalMail::class, fn (NewWithdrawalMail $mail): bool => $mail->hasTo('bolt@example.com'));

    // Its content and the time it arrived, and no link of a stranger.
    $proof = (new WithdrawalMail($withdrawal->id))->render();
    expect(html_entity_decode(strip_tags($proof)))->toContain("Elállok a(z) {$order->number} számú rendeléshez tartozó szerződéstől.")->toContain('Csak a bögre')->toContain('Kiss Anna')
        ->toContain(str_replace('T', ' ', app(SiteTime::class)->toInput($withdrawal->created_at)))
        ->and($proof.(new NewWithdrawalMail($withdrawal->id))->render())->not->toContain('href="https://tamado.hu');
});

test('a statement counts without a matching order, and the page does not tell', function (): void {
    ($this->buy)(($this->product)('Bögre', '1000', 5));
    $number = Order::query()->sole()->number;
    $send = fn (string $email, string $number) => ($this->visitor)()->send('POST', '/elallas', ['name' => 'X', 'email' => $email, 'order_number' => $number]);

    // The same answer for a wrong number, somebody else's order and a right one.
    foreach ([['mas@example.com', $number], ['vevo@example.com', '2020-1'], ['vevo@example.com', $number]] as [$email, $order]) {
        $send($email, $order)->assertRedirect('/elallas?kesz=1');
    }

    expect(Withdrawal::query()->count())->toBe(3)->and(Withdrawal::query()->whereNotNull('order_id')->count())->toBe(1);
    Mail::assertQueued(WithdrawalMail::class, 3);
});

test('what is wrong in a statement is asked again', function (): void {
    $send = fn (array $data, array $server = []) => ($this->visitor)()->send('POST', '/elallas', ['name' => 'X', 'email' => 'x@example.com', 'order_number' => '1', ...$data], $server);

    $send(['name' => ''])->assertStatus(422)->assertSee('shop-error-name', false);
    $send(['email' => ['x'], 'what' => ['y']])->assertStatus(422);
    $send([], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertStatus(422)->assertSee('nyomd meg újra');
    expect(Withdrawal::query()->count())->toBe(0);

    foreach (range(1, 5) as $ignored) {
        $send([])->assertRedirect();
    }

    $send([])->assertStatus(422)->assertSee('az elállás így is érvényes');
    expect(Withdrawal::query()->count())->toBe(5);
});

test('the way to it is on every page of a purchase', function (): void {
    $link = '>Elállás a szerződéstől</a>';
    $mug = ($this->product)('Bögre', '1000', 5);
    $this->get('/termekek/bogre')->assertSee($link, false);
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => $mug->id]);
    $visitor->send('GET', '/kosar')->assertSee($link, false);
    $visitor->send('POST', '/penztar', $this->details);
    $visitor->send('GET', '/penztar/osszegzes')->assertSee($link, false)->assertSee('14 napon belül');
    $visitor->send('POST', '/penztar/osszegzes', ['total' => $visitor->total(), 'accept' => '1']);
    $order = Order::query()->sole();

    // From the order it is filled in already.
    $this->get("/rendeles/{$order->token}")->assertSee("href=\"/elallas/{$order->token}\"", false);
    $this->get("/elallas/{$order->token}")->assertOk()->assertSee('value="Kiss Anna"', false)->assertSee("value=\"{$order->number}\"", false);
    $this->get('/elallas/'.str_repeat('a', 40))->assertNotFound();
    expect((new OrderMail($order->id, 'placed'))->render())->toContain("/elallas/{$order->token}");
});

test('what is made to order says that there is no way back', function (): void {
    $mug = ($this->product)('Névre szóló bögre', '1000', 5, ['no_withdrawal' => true]);
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => $mug->id]);
    $visitor->send('POST', '/penztar', $this->details);
    $visitor->send('GET', '/penztar/osszegzes')->assertSee('Nem vonatkozik erre: Névre szóló bögre.');
    $visitor->send('POST', '/penztar/osszegzes', ['total' => $visitor->total(), 'accept' => '1']);
    $order = Order::query()->sole();
    expect($order->lines()->where('kind', 'item')->sole()->no_withdrawal)->toBeTrue();
    $this->get("/elallas/{$order->token}")->assertSee('nem vonatkozik')->assertSee('Névre szóló bögre');
});

test('the shop sees the statements and what it did with them', function (): void {
    ($this->visitor)()->send('POST', '/elallas', ['name' => 'X', 'email' => 'x@example.com', 'order_number' => '1']);
    $withdrawal = Withdrawal::query()->sole();
    $this->actingAs(User::factory()->role('editor')->create());
    expect($this->get('/admin/shop/withdrawals')->assertOk()->inertiaProps('withdrawals')['data'][0])->toMatchArray(['order_number' => '1', 'order_id' => null]);
    $this->put("/admin/shop/withdrawals/{$withdrawal->id}", ['status' => 'refunded', 'staff_note' => 'Utalva'])->assertSessionHasNoErrors();
    $this->put("/admin/shop/withdrawals/{$withdrawal->id}", ['status' => 'x'])->assertSessionHasErrors('status');
    expect($withdrawal->fresh())->toMatchArray(['status' => 'refunded', 'staff_note' => 'Utalva']);

    $role = Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['shop.products']]);
    $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    $this->get('/admin/shop/withdrawals')->assertForbidden();
    $this->put("/admin/shop/withdrawals/{$withdrawal->id}", ['status' => 'new'])->assertForbidden();
});

test('a customer\'s data is found and given out, orders and statements', function (): void {
    ($this->buy)(($this->product)('Bögre', '1000', 5), details: ['note' => 'Csengess!']);
    ($this->visitor)()->send('POST', '/elallas', ['name' => 'Kiss Anna', 'email' => 'vevo@example.com', 'order_number' => 'x', 'what' => 'Bögre']);

    $found = app(PersonalData::class)->find(' Vevo@Example.com ')['orders']['items'];
    expect($found)->toHaveCount(2)->and($found[0]['fields'])->toMatchArray(['Név' => 'Kiss Anna', 'Telefonszám' => '+36 30 123 4567', 'Megjegyzés' => 'Csengess!', 'Termékek' => '1 × Bögre'])
        ->and(app(PersonalData::class)->find('vevo@example.co')['orders']['items'])->toBe([])->and(app(PersonalData::class)->find('')['orders']['items'])->toBe([]);
});

test('an erasure leaves only what the invoice needs', function (): void {
    $mug = ($this->product)('Bögre', '1000', 5);
    ($this->buy)($mug, details: ['note' => 'Csengess!']);
    ($this->buy)($mug, details: ['email' => 'masik@example.com']);
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => $mug->id]);
    $visitor->send('POST', '/penztar', $this->details);
    $visitor->send('POST', '/elallas', ['name' => 'Kiss Anna', 'email' => 'vevo@example.com', 'order_number' => 'x']);
    $order = Order::query()->where('email', 'vevo@example.com')->sole();
    $carts = Cart::query()->whereNull('order_id')->count();

    expect(app(PersonalData::class)->erase('Vevo@example.com')['orders'])->toBe(2);
    $kept = $order->fresh();
    expect($kept)->toMatchArray(['email' => '', 'phone' => null, 'shipping' => null, 'note' => null])->and($kept->billing['name'])->toBe('Kiss Anna')->and($kept->total_gross)->toBe($order->total_gross)->and($kept->lines()->count())->toBe(3)
        ->and(Withdrawal::query()->count())->toBe(0)->and(Cart::query()->whereNull('order_id')->count())->toBe($carts - 1)
        ->and(Order::query()->where('email', 'masik@example.com')->count())->toBe(1)->and(app(PersonalData::class)->erase('vevo@example.com')['orders'])->toBe(0);
    $this->get("/rendeles/{$order->token}")->assertNotFound();

    // Its handling goes on, but there is nobody to write to.
    Mail::fake();
    $this->actingAs(User::factory()->admin()->create());
    $this->get("/admin/shop/orders/{$order->id}")->assertOk();
    $this->put("/admin/shop/orders/{$order->id}", ['status' => 'completed', 'payment_status' => 'paid', 'notify' => true])->assertSessionHasNoErrors();
    Mail::assertNothingQueued();
});

test('old orders lose the same by themselves, after eight years everything', function (): void {
    $mug = ($this->product)('Bögre', '1000', 5);
    ($this->buy)($mug);
    ($this->buy)($mug, details: ['email' => 'b@example.com']);
    Order::query()->where('email', 'b@example.com')->update(['status' => 'cancelled']);
    app(Settings::class)->set(['privacy.retention.orders' => 12]);

    $this->travel(13)->months();
    expect(app(PersonalData::class)->purge()['orders'])->toBe(2)->and(Order::query()->sole()->email)->toBe('')->and(app(PersonalData::class)->purge()['orders'])->toBe(0);

    $this->travel(8)->years();
    expect(app(PersonalData::class)->purge()['orders'])->toBe(1)->and(Order::query()->count())->toBe(0);
});
