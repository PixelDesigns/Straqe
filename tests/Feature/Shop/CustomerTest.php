<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Core\System\MaintenanceRan;
use App\Shop\Customers\Customer;
use App\Shop\Customers\CustomerService;
use App\Shop\Mail\CustomerMail;
use App\Shop\Orders\Order;
use App\Shop\Products\ProductService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Mail::fake();
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), 'Bögre', $this->developer);
    $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save();
    app(ProductService::class)->save($entry, ['kind' => 'physical', 'vat' => 'normal', 'track_stock' => false, 'options' => [],
        'variants' => [['id' => null, 'values' => [], 'sku' => null, 'price' => '787.4016', 'stock' => 0, 'stock_before' => 0, 'weight' => null, 'media' => null, 'enabled' => true]]], $this->developer);
    $this->mug = ProductService::of($entry)->variants->sole();
    app(Settings::class)->set([
        'shop.shipping' => [['key' => 'bolt', 'enabled' => true, 'kind' => 'pickup', 'names' => ['hu' => 'Átvétel'], 'notes' => [], 'price' => 0, 'vat' => 'normal', 'free_from' => null]],
        'shop.payments' => ['cod' => ['enabled' => true, 'notes' => [], 'fee' => 0, 'vat' => 'normal']],
    ]);
    /** A browser of its own, with its cookies. */
    $this->browser = fn (): object => new class($this)
    {
        /** @var array<string, string> */
        public array $cookies = [];

        public function __construct(private mixed $test) {}

        public function send(string $method, string $uri, array $data = [], array $server = []): TestResponse
        {
            $response = $this->test->call($method, $uri, $data, array_filter($this->cookies), [], $server);

            foreach ($response->headers->getCookies() as $cookie) {
                $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
            }

            return $response;
        }
    };
    $this->register = function (object $browser, string $email = 'anna@example.com'): TestResponse {
        return $browser->send('POST', '/fiok/regisztracio', ['name' => 'Kiss Anna', 'email' => $email, 'password' => 'jo-jelszo-123', 'password_confirmation' => 'jo-jelszo-123', 'accept' => '1']);
    };
    $this->link = function (string $kind): string {
        $url = '';
        Mail::assertQueued(CustomerMail::class, function (CustomerMail $mail) use ($kind, &$url): bool {
            $url = (string) $mail->url;

            return $mail->kind === $kind;
        });

        return (string) parse_url($url, PHP_URL_PATH);
    };
    $this->buy = function (object $browser, array $details = []): Order {
        $browser->send('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => '1']);
        $browser->send('POST', '/penztar', ['email' => 'anna@example.com', 'name' => 'Kiss Anna', 'phone' => '+36 30 123 4567', 'zip' => '1111', 'city' => 'Budapest', 'address' => 'Fő u. 1.', 'shipping_method' => 'bolt', 'payment_method' => 'cod', ...$details])->assertRedirect('/penztar/osszegzes');
        preg_match('/name="total" value="(\d+)"/', (string) $browser->send('GET', '/penztar/osszegzes')->getContent(), $match);
        $browser->send('POST', '/penztar/osszegzes', ['total' => $match[1], 'accept' => '1']);

        return Order::query()->latest('id')->firstOrFail();
    };
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('register, confirm by the link of the letter, and the orders of the address are there', function (): void {
    $earlier = ($this->buy)(($this->browser)());
    $browser = ($this->browser)();
    $browser->send('GET', '/fiok')->assertRedirect('/fiok/belepes');
    $browser->send('GET', '/fiok/regisztracio')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    ($this->register)($browser)->assertRedirect('/fiok/belepes?kesz=regisztracio');
    $customer = Customer::query()->sole();
    expect($customer->email_verified_at)->toBeNull()->and($customer->password)->not->toBe('jo-jelszo-123');

    // Not before the address is confirmed.
    $browser->send('POST', '/fiok/belepes', ['email' => 'anna@example.com', 'password' => 'jo-jelszo-123'])->assertStatus(422)->assertSee('még nincs megerősítve');

    $link = ($this->link)('verify');
    // Opening it (a mail scanner does too) confirms nothing; neither does the owner of an address somebody else registered.
    ($this->browser)()->send('GET', $link)->assertOk()->assertSee('Add meg a jelszót');
    ($this->browser)()->send('POST', $link, ['password' => 'nem-ez-volt-az'])->assertStatus(422)->assertCookieMissing(CustomerService::COOKIE);
    expect($customer->refresh()->email_verified_at)->toBeNull();
    $browser->send('POST', $link, ['password' => 'jo-jelszo-123'])->assertRedirect('/fiok?kesz=megerositve')->assertCookie(CustomerService::COOKIE);
    expect($customer->refresh()->email_verified_at)->not->toBeNull()->and($earlier->refresh()->customer_id)->toBe($customer->id);
    $browser->send('GET', '/fiok?kesz=megerositve')->assertOk()->assertSee($earlier->number)->assertSee('Rendeléseim');
    // A link works once.
    ($this->browser)()->send('GET', $link)->assertRedirect('/fiok/belepes?kesz=lejart');
});

test('who registers with a taken address learns nothing; its owner gets a letter', function (): void {
    $browser = ($this->browser)();
    ($this->register)($browser);
    $browser->send('POST', ($this->link)('verify'), ['password' => 'jo-jelszo-123']);

    ($this->register)(($this->browser)(), 'ANNA@example.com')->assertRedirect('/fiok/belepes?kesz=regisztracio');
    expect(Customer::query()->count())->toBe(1);
    Mail::assertQueued(CustomerMail::class, fn (CustomerMail $mail): bool => $mail->kind === 'exists' && str_contains($mail->render(), 'már van fiókod'));

    ($this->browser)()->send('POST', '/fiok/regisztracio', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'rovid', 'password_confirmation' => 'rovid', 'accept' => '1'])->assertStatus(422);
});

test('the login: wrong, too many, right, and out again', function (): void {
    $browser = ($this->browser)();
    ($this->register)($browser);
    $browser->send('POST', ($this->link)('verify'), ['password' => 'jo-jelszo-123']);
    $browser->send('POST', '/fiok/kilepes')->assertRedirect('/fiok/belepes');
    $browser->send('GET', '/fiok')->assertRedirect('/fiok/belepes');

    $other = ($this->browser)();
    $other->send('POST', '/fiok/belepes', ['email' => 'anna@example.com', 'password' => 'jo-jelszo-123'], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertRedirect('/fiok/belepes');

    foreach (range(1, 5) as $try) {
        $other->send('POST', '/fiok/belepes', ['email' => 'anna@example.com', 'password' => 'rossz'])->assertStatus(422);
    }

    $other->send('POST', '/fiok/belepes', ['email' => 'anna@example.com', 'password' => 'jo-jelszo-123'])->assertStatus(422)->assertSee('Túl sok próbálkozás');
    $this->travel(6)->minutes();
    $response = $other->send('POST', '/fiok/belepes', ['email' => 'Anna@example.com ', 'password' => 'jo-jelszo-123'])->assertRedirect('/fiok');
    $cookie = collect($response->headers->getCookies())->firstWhere(fn ($cookie) => $cookie->getName() === CustomerService::COOKIE);
    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getSameSite())->toBe('lax')
        ->and(DB::table('shop_customer_sessions')->value('id'))->toBe(hash('sha256', (string) $cookie->getValue()));
    $other->send('GET', '/fiok')->assertOk();

    // No way into the admin with it.
    $other->send('GET', '/admin')->assertRedirect();
});

test('a forgotten password: a link only to a confirmed account, and every other session ends', function (): void {
    $browser = ($this->browser)();
    ($this->register)($browser);
    $browser->send('POST', ($this->link)('verify'), ['password' => 'jo-jelszo-123']);

    ($this->browser)()->send('POST', '/fiok/jelszo', ['email' => 'nincs@example.com'])->assertRedirect('/fiok/belepes?kesz=jelszo');
    Mail::assertNotQueued(CustomerMail::class, fn (CustomerMail $mail): bool => $mail->kind === 'reset');
    $other = ($this->browser)();
    $other->send('POST', '/fiok/jelszo', ['email' => 'anna@example.com'])->assertRedirect('/fiok/belepes?kesz=jelszo');
    $link = ($this->link)('reset');

    $other->send('GET', $link)->assertOk()->assertSee('Új jelszó');
    $other->send('POST', $link, ['password' => 'uj-jelszo-456', 'password_confirmation' => 'masik'])->assertStatus(422);
    $other->send('POST', $link, ['password' => 'uj-jelszo-456', 'password_confirmation' => 'uj-jelszo-456'])->assertRedirect('/fiok?kesz=jelszo');
    $other->send('GET', '/fiok')->assertOk();
    $browser->send('GET', '/fiok')->assertRedirect('/fiok/belepes');
    $other->send('GET', $link)->assertRedirect('/fiok/belepes?kesz=lejart');
});

test('logged in at the checkout: the details are there, the order and its address go to the account', function (): void {
    $browser = ($this->browser)();
    ($this->register)($browser);
    $browser->send('POST', ($this->link)('verify'), ['password' => 'jo-jelszo-123']);
    $customer = Customer::query()->sole();

    $browser->send('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => '1']);
    $browser->send('GET', '/penztar')->assertSee('Belépve: Kiss Anna')->assertSee('value="anna@example.com"', false);
    $order = ($this->buy)($browser, ['company' => 'Anna Kft.', 'tax_number' => '12345676-1-42']);
    expect($order->customer_id)->toBe($customer->id)
        ->and($customer->addresses()->sole()->only(['name', 'company', 'zip', 'address']))->toBe(['name' => 'Kiss Anna', 'company' => 'Anna Kft.', 'zip' => '1111', 'address' => 'Fő u. 1.']);

    // The same address twice is kept once; a second one is offered at the next checkout.
    ($this->buy)($browser, ['company' => 'Anna Kft.', 'tax_number' => '12345676-1-42']);
    $browser->send('POST', '/fiok/cimek', ['name' => 'Kiss Anna', 'zip' => '6720', 'city' => 'Szeged', 'address' => 'Kárász u. 2.'])->assertRedirect('/fiok/cimek?kesz=cim');
    expect($customer->addresses()->count())->toBe(2);
    $second = $customer->addresses()->where('city', 'Szeged')->sole();
    $browser->send('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => '1']);
    $browser->send('GET', "/penztar?cim={$second->id}")->assertSee('value="Szeged"', false)->assertSee('Mentett címeid');

    // Somebody else's address is not his to delete.
    $intruder = ($this->browser)();
    ($this->register)($intruder, 'masik@example.com');
    $intruder->send('POST', (string) parse_url((string) Mail::queued(CustomerMail::class)->last()->url, PHP_URL_PATH), ['password' => 'jo-jelszo-123']);
    $intruder->send('POST', '/fiok/cimek', ['id' => $second->id, 'action' => 'delete']);
    expect($customer->addresses()->count())->toBe(2);
    $browser->send('POST', '/fiok/cimek', ['id' => $second->id, 'action' => 'delete']);
    expect($customer->addresses()->count())->toBe(1);
});

test('details, password and deleting the account', function (): void {
    $browser = ($this->browser)();
    ($this->register)($browser);
    $browser->send('POST', ($this->link)('verify'), ['password' => 'jo-jelszo-123']);
    $order = ($this->buy)($browser);
    $elsewhere = ($this->browser)();
    $elsewhere->send('POST', '/fiok/belepes', ['email' => 'anna@example.com', 'password' => 'jo-jelszo-123']);

    $browser->send('POST', '/fiok/adatok', ['name' => 'Kiss Anna Mária', 'phone' => '+36 30 999 8888'])->assertRedirect('/fiok/adatok?kesz=adatok');
    $browser->send('POST', '/fiok/adatok', ['action' => 'password', 'current_password' => 'rossz', 'password' => 'uj-jelszo-456', 'password_confirmation' => 'uj-jelszo-456'])->assertStatus(422)->assertSee('Ez nem a jelszavad.');
    $browser->send('POST', '/fiok/adatok', ['action' => 'password', 'current_password' => 'jo-jelszo-123', 'password' => 'uj-jelszo-456', 'password_confirmation' => 'uj-jelszo-456'])->assertRedirect('/fiok/adatok?kesz=jelszo');
    $elsewhere->send('GET', '/fiok')->assertRedirect('/fiok/belepes');
    $browser->send('GET', '/fiok/adatok')->assertOk()->assertSee('Kiss Anna Mária');

    $browser->send('POST', '/fiok/torles', ['password' => 'rossz'])->assertStatus(422);
    $browser->send('POST', '/fiok/torles', ['password' => 'uj-jelszo-456'])->assertRedirect('/fiok/belepes?kesz=torolve');
    expect(Customer::query()->count())->toBe(0)->and($order->refresh()->customer_id)->toBeNull()
        ->and(DB::table('shop_customer_sessions')->count())->toBe(0);
});

test('the privacy tools, the nightly cleanup and the admin list', function (): void {
    $browser = ($this->browser)();
    ($this->register)($browser);
    $browser->send('POST', ($this->link)('verify'), ['password' => 'jo-jelszo-123']);
    ($this->register)(($this->browser)(), 'soha@example.com');

    $privacy = app(PersonalData::class);
    expect($privacy->find('anna@example.com')['customers']['items'][0]['fields'])->toMatchArray(['Név' => 'Kiss Anna', 'E-mail-cím' => 'anna@example.com']);
    expect($privacy->erase('soha@example.com')['customers'])->toBe(1);
    ($this->register)(($this->browser)(), 'soha@example.com');

    $this->actingAs($this->developer)->get('/admin/shop/customers')->assertInertia(fn ($page) => $page->has('customers.data', 2)->where('customers.data.0.verified', false));
    $writer = User::factory()->create(['role_id' => Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['shop.products', 'shop.settings']])->id]);
    $this->actingAs($writer)->get('/admin/shop/customers')->assertForbidden();

    // Not confirmed in a week: the address was not the person's.
    $this->travel(8)->days();
    event(new MaintenanceRan);
    expect(Customer::query()->pluck('email')->all())->toBe(['anna@example.com']);
});
