<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Locales;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Shop\Models\Variant;
use App\Shop\Orders\Order;
use App\Shop\Products\ProductService;
use App\Shop\ShopSettings;
use App\Shop\Tax\Countries;
use App\Shop\Tax\Vies;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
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

/** Sells to Germany, Finland and Switzerland as well. */
function sellsAbroad(array $changes = []): void
{
    app(Settings::class)->set(['shop.countries' => ['DE', 'FI', 'CH'], 'shop.vat_companies' => true, 'shop.vat_destination' => true, ...$changes]);
}

function vies(string $status = 'valid', string $name = 'Muster GmbH'): void
{
    Http::preventStrayRequests();
    Http::fake(['ec.europa.eu/*' => match ($status) {
        'down' => Http::response(['actionSucceed' => false, 'errorWrappers' => [['error' => 'MS_UNAVAILABLE']]]),
        'error' => fn () => throw new ConnectionException('timeout'),
        default => Http::response(['valid' => $status === 'valid', 'name' => $name]),
    }]);
}

$company = ['country' => 'DE', 'company' => 'Muster GmbH', 'tax_number' => '123 456 789'];

test('the VAT follows where the goods go and who buys them', function (array $settings, array $details, string $mode, int $item, string $name) use ($company): void {
    vies();
    sellsAbroad($settings);
    ($this->buy)(($this->product)('Bögre', '1000', 5), details: [...$details, ...($details['company'] ?? false ? $company : [])])[1]->assertRedirect();
    $order = Order::query()->sole();
    $line = $order->lines()->where('kind', 'item')->sole();

    expect($order->tax['mode'])->toBe($mode)->and($line->unit_gross)->toBe($item * 10_000)->and($line->vat_name)->toBe($name)
        ->and($order->lines()->where('kind', 'shipping')->sole()->vat_name)->toBe($name)
        ->and((int) $order->lines()->sum('line_gross'))->toBe($order->total_gross);
})->with([
    'at home' => [[], [], 'home', 1270, '27%'],
    'a private person in the EU' => [[], ['country' => 'DE'], 'destination', 1190, '19% (DE)'],
    'a rate with a decimal' => [[], ['country' => 'FI'], 'destination', 1255, '25,5% (FI)'],
    'a reduced rate that was set' => [['shop.vat_abroad' => ['DE' => ['normal' => 700]]], ['country' => 'DE'], 'destination', 1070, '7% (DE)'],
    'under the limit of the one-stop shop' => [['shop.vat_destination' => false], ['country' => 'DE'], 'home', 1270, '27%'],
    'a company in the EU' => [[], ['company' => true], 'reverse', 1000, '0% (EU)'],
    'a company, when it is not set' => [['shop.vat_companies' => false], ['company' => true], 'destination', 1190, '19% (DE)'],
    'outside the EU' => [[], ['country' => 'CH'], 'export', 1000, '0% (EX)'],
    'billed at home, sent to Germany' => [[], ['other_address' => '1', 'shipping_name' => 'X', 'shipping_country' => 'DE', 'shipping_zip' => '1', 'shipping_city' => 'Berlin', 'shipping_address' => 'Y 1.'], 'destination', 1190, '19% (DE)'],
    'fetched in the shop' => [[], ['country' => 'DE', 'shipping_method' => 'bolt'], 'home', 1270, '27%'],
    'an exempt seller' => [['shop.vat_exempt' => true], ['country' => 'DE'], 'exempt', 1000, 'AAM'],
]);

test('a service is taxed at home, unless an EU company buys it', function () use ($company): void {
    vies();
    sellsAbroad();
    $service = ($this->product)('Tanácsadás', '1000', 0, ['kind' => 'service', 'track_stock' => false]);

    ($this->buy)($service, details: ['country' => 'DE', 'shipping_method' => '']);
    ($this->buy)($service, details: ['country' => 'CH', 'shipping_method' => '']);
    ($this->buy)($service, details: [...$company, 'shipping_method' => '']);
    expect(Order::query()->orderBy('number')->get()->map(fn (Order $order): string => $order->tax['mode'])->all())->toBe(['home', 'home', 'reverse']);
});

test('a VAT number counts only when the register of the EU knows it', function (string $answer, string $text) use ($company): void {
    vies($answer);
    sellsAbroad();
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => ($this->product)('Bögre', '1000', 5)->id]);
    $visitor->send('POST', '/penztar', [...$this->details, ...$company])->assertRedirect('/penztar/osszegzes');
    $visitor->send('GET', '/penztar/osszegzes')->assertOk()->assertSee($text);
    $visitor->send('POST', '/penztar/osszegzes', ['total' => $visitor->total(), 'accept' => '1'])->assertRedirect();

    expect(Order::query()->sole()->tax['mode'])->toBe($answer === 'valid' ? 'reverse' : 'destination');
    // A broken connection is not recorded by the fake.
    $answer === 'error' || Http::assertSent(fn ($request): bool => $request['countryCode'] === 'DE' && $request['vatNumber'] === '123456789' && ! str_contains($request->body(), 'vevo@example.com'));
})->with([['valid', 'ellenőrzött közösségi adószámmal'], ['invalid', 'nem igazolta'], ['down', 'most nem válaszol'], ['error', 'most nem válaszol']]);

test('the answer about a number is kept for a day, with the order for ever', function () use ($company): void {
    vies();
    sellsAbroad();
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => ($this->product)('Bögre', '1000', 5)->id]);
    $visitor->send('POST', '/penztar', [...$this->details, ...$company]);
    $visitor->send('GET', '/penztar/osszegzes');
    $visitor->send('POST', '/penztar', [...$this->details, ...$company]);
    Http::assertSentCount(1);

    $this->travel(25)->hours();
    $total = $visitor->total();
    Http::assertSentCount(2);
    $visitor->send('POST', '/penztar/osszegzes', ['total' => $total, 'accept' => '1']);
    expect(Order::query()->sole()->tax)->toMatchArray(['vat_number' => 'DE123456789', 'name' => 'Muster GmbH']);
    $this->actingAs(User::factory()->admin()->create())->get('/admin/shop/orders/'.Order::query()->sole()->id)->assertOk();
});

test('nobody can claim to be a checked company', function () use ($company): void {
    vies('invalid');
    sellsAbroad();
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => ($this->product)('Bögre', '1000', 5)->id]);
    $visitor->send('POST', '/penztar', [...$this->details, ...$company, 'vat_check' => ['status' => 'valid', 'number' => 'DE123456789', 'at' => '9999999999']]);
    $visitor->send('POST', '/penztar/osszegzes', ['total' => $visitor->total(), 'accept' => '1', 'vat_check' => ['status' => 'valid']]);
    expect(Order::query()->sole()->tax['mode'])->toBe('destination');
});

test('the register is asked for nothing at home and for private persons', function (): void {
    vies();
    sellsAbroad();
    $mug = ($this->product)('Bögre', '1000', 50);

    foreach ([['company' => 'Kft.', 'tax_number' => '12345676-2-42'], ['country' => 'DE'], ['country' => 'CH', 'company' => 'AG', 'tax_number' => 'CHE-1']] as $details) {
        ($this->buy)($mug, details: $details)[1]->assertRedirect();
    }

    Http::assertNothingSent();
    expect((new Vies)->check('DE;x')['status'])->toBe('invalid')->and((new Vies)->check('<script>')['status'])->toBe('invalid');
});

test('it ships only where the shop and the method go', function (): void {
    sellsAbroad();
    $shipping = app(Settings::class)->get('shop.shipping');
    $shipping[0]['countries'] = ['HU', 'DE'];
    app(Settings::class)->set(['shop.shipping' => $shipping]);
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => ($this->product)('Bögre', '1000', 5)->id]);

    $visitor->send('GET', '/penztar')->assertSee('data-countries="HU DE"', false)->assertSee('Csak ide: Magyarország, Németország.')->assertSee('<option value="CH"', false)->assertDontSee('<option value="US"', false);
    $visitor->send('POST', '/penztar', [...$this->details, 'country' => 'CH'])->assertStatus(422)->assertSee('a megadott országba nem szállítunk');
    $visitor->send('POST', '/penztar', [...$this->details, 'country' => 'US'])->assertStatus(422);
    $visitor->send('POST', '/penztar', [...$this->details, 'country' => ['DE']])->assertRedirect('/penztar/osszegzes');
    $visitor->send('POST', '/penztar', [...$this->details, 'country' => 'CH', 'shipping_method' => 'bolt'])->assertRedirect('/penztar/osszegzes');
});

test('a shop that sells at home only does not ask for the country', function (): void {
    $visitor = ($this->visitor)();
    $visitor->send('POST', '/kosar', ['variant' => ($this->product)('Bögre', '1000', 5)->id]);
    $visitor->send('GET', '/penztar')->assertOk()->assertDontSee('name="country"', false);
});

test('the countries and their rates are set in the admin', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $page = $this->get('/admin/shop/settings')->assertOk();
    expect($page->inertiaProps('standard'))->toHaveCount(27)->and(count($page->inertiaProps('countries')))->toBeGreaterThan(190);
    $form = [...json_decode((string) json_encode($page->inertiaProps('values')), true), 'countries' => ['DE', 'HU', 'CH'], 'vat_destination' => true, 'vat_companies' => true,
        'vat_abroad' => ['DE' => ['normal' => 19, 'low' => '7', 'nincs' => 3], 'FR' => ['normal' => null]]];

    $this->put('/admin/shop/settings', $form)->assertSessionHasNoErrors();
    $shop = app(ShopSettings::class);
    expect($shop->countries())->toBe(['HU', 'DE', 'CH'])->and($shop->vatAbroad())->toBe(['DE' => ['normal' => 1900, 'low' => 700]])
        ->and($shop->rateIn('DE', 'low'))->toBe(700)->and($shop->rateIn('DE', 'reduced'))->toBe(1900)->and($shop->rateIn('FR', 'low'))->toBe(2000);

    foreach ([['country' => 'XX'], ['countries' => ['XX']], ['vat_abroad' => ['CH' => ['normal' => 8]]], ['vat_abroad' => ['DE' => ['normal' => 190]]]] as $wrong) {
        $this->put('/admin/shop/settings', [...$form, ...$wrong])->assertSessionHasErrors();
    }
});

test('every language of the sites names every country', function (): void {
    foreach (array_keys(Locales::NATIVE) as $locale) {
        expect(array_diff_key(Countries::names('en'), Countries::names($locale)))->toBe([])->and(array_diff_key(Countries::EU, Countries::names($locale)))->toBe([]);
    }

    expect(Countries::name('DE', 'hu'))->toBe('Németország')->and(Countries::name('DE', '../x'))->toBe('Germany')->and(Countries::EU)->toHaveCount(27);
});
