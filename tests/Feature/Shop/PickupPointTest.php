<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\MaintenanceRan;
use App\Shop\Orders\Order;
use App\Shop\Products\ProductService;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Mail::fake();
    Http::preventStrayRequests();
    // The lists of the points are kept in storage/: a temporary one keeps the real one clean.
    $this->storage = storage_path('framework/testing/storage-'.uniqid());
    File::ensureDirectoryExists($this->storage);
    app()->useStoragePath($this->storage);
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), 'Bögre', $this->developer);
    $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save();
    app(ProductService::class)->save($entry, ['kind' => 'physical', 'vat' => 'normal', 'track_stock' => true, 'options' => [],
        'variants' => [['id' => null, 'values' => [], 'sku' => null, 'price' => '787.4016', 'stock' => 10, 'stock_before' => 0, 'weight' => 350, 'media' => null, 'enabled' => true]]], $this->developer);
    $this->mug = ProductService::of($entry)->variants->sole();
    $method = fn (string $key, string $kind): array => ['key' => $key, 'enabled' => true, 'kind' => $kind, 'names' => ['hu' => strtoupper($key)], 'notes' => [], 'price' => 0, 'vat' => 'normal', 'free_from' => null];
    app(Settings::class)->set([
        'shop.shipping' => [$method('fox', 'foxpost'), $method('glsp', 'gls'), $method('pack', 'packeta'), $method('bolt', 'pickup')],
        'shop.payments' => ['cod' => ['enabled' => true, 'notes' => [], 'fee' => 0, 'vat' => 'normal'], 'transfer' => ['enabled' => true, 'notes' => [], 'fee' => 0, 'vat' => 'normal']],
        'shop.packeta' => ['key' => 'abcdefgh12345678', 'sender' => 'bolt.hu'],
    ]);
    $this->foxpostDown = false;
    Http::fake([
        'cdn.foxpost.hu/foxplus.json' => fn () => $this->foxpostDown ? Http::response('', 500) : Http::response([['place_id' => 1, 'operator_id' => 'hu719', 'name' => 'FOXPOST A-BOX Spar', 'zip' => '1138', 'city' => 'Budapest', 'street' => 'Párkány utca 10.']]),
        'map.gls-hungary.com/data/deliveryPoints/hu.json' => Http::response(['items' => [
            ['id' => '1011-ALPHA', 'name' => 'Alpha Zoo', 'contact' => ['countryCode' => 'HU', 'postalCode' => '1011', 'city' => 'Budapest', 'address' => 'Batthyány tér 5.']],
            ['id' => '1011-FULL', 'name' => 'Tele automata', 'contact' => ['postalCode' => '1011', 'city' => 'Budapest', 'address' => 'Fő u. 2.'], 'lockerSaturation' => 'outOfOrder'],
        ]]),
        'widget.packeta.com/*' => fn (Sent $sent) => Http::response($sent['point']['id'] === '95'
            ? ['isValid' => true, 'point' => ['name' => 'Budapest, Fő utca 3.', 'address' => ['street' => 'Fő utca 3.', 'city' => 'Budapest', 'zip' => '1011', 'country' => 'hu']], 'errors' => []]
            : ['isValid' => false, 'errors' => [['code' => 'NotFound']]]),
    ]);
    $this->cookies = [];
    $this->visit = function (string $method, string $uri, array $data = []): TestResponse {
        $response = $this->call($method, $uri, $data, $this->cookies);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    };
    $this->details = fn (string $shipping, ?string $point, string $payment = 'cod'): TestResponse => ($this->visit)('POST', '/penztar', [
        'email' => 'vevo@example.com', 'name' => 'Kiss Anna', 'phone' => '06 30 123 4567', 'zip' => '1111', 'city' => 'Budapest', 'address' => 'Fő u. 1.',
        'shipping_method' => $shipping, 'payment_method' => $payment, ...($point === null ? [] : ['point' => $point]),
    ]);
    $this->order = function (string $shipping, string $point, string $payment = 'cod'): Order {
        $this->cookies = [];
        ($this->visit)('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => '2']);
        ($this->details)($shipping, $point, $payment)->assertRedirect('/penztar/osszegzes');
        preg_match('/name="total" value="(\d+)"/', (string) ($this->visit)('GET', '/penztar/osszegzes')->getContent(), $match);
        ($this->visit)('POST', '/penztar/osszegzes', ['total' => $match[1], 'accept' => '1']);

        return Order::query()->latest('id')->firstOrFail();
    };
});

afterEach(function (): void {
    File::deleteDirectory($this->storage);
    File::deleteDirectory(config()->string('cms.page_cache'));
});

test('a pickup point is chosen on the map, and the server checks it', function (): void {
    ($this->visit)('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => '2']);
    ($this->visit)('GET', '/penztar')->assertOk()->assertSee('data-point="foxpost"', false)->assertSee('data-packeta="abcdefgh12345678"', false)->assertSee('Csomagpont kiválasztása')
        // The maps themselves come only with a click.
        ->assertDontSee('<iframe', false)->assertDontSee('src="https://map.gls-hungary.com', false)->assertDontSee('src="https://widget.packeta.com', false);

    ($this->details)('fox', null)->assertStatus(422)->assertSee('Válaszd ki a csomagpontot a térképen.');
    ($this->details)('fox', 'gls:1011-ALPHA')->assertStatus(422);
    ($this->details)('fox', 'foxpost:hu999')->assertStatus(422)->assertSee('Ez a csomagpont most nem választható.');
    ($this->details)('glsp', 'gls:1011-FULL')->assertStatus(422);
    ($this->details)('pack', 'packeta:12')->assertStatus(422);
    ($this->details)('fox', 'foxpost:hu719')->assertRedirect('/penztar/osszegzes');
    ($this->visit)('GET', '/penztar/osszegzes')->assertSee('FOXPOST A-BOX Spar')->assertSee('Párkány utca 10.');
    ($this->visit)('GET', '/penztar')->assertSee('value="foxpost:hu719"', false);

    // The list is kept: the second check does not download it again.
    ($this->details)('fox', 'foxpost:hu719');
    Http::assertSentCount(3);
});

test('the order keeps the point, as the carrier has it', function (string $shipping, string $point, array $kept): void {
    $order = ($this->order)($shipping, $point);

    expect($order->point)->toMatchArray($kept)->and($order->shipping)->toBeNull();
    $this->get('/rendeles/'.$order->token)->assertSee($kept['name']);
    $this->actingAs($this->developer)->get("/admin/shop/orders/{$order->id}")->assertInertia(fn ($page) => $page->where('order.point.id', $kept['id']));
})->with([
    'Foxpost' => ['fox', 'foxpost:hu719', ['carrier' => 'foxpost', 'id' => 'hu719', 'name' => 'FOXPOST A-BOX Spar', 'zip' => '1138', 'country' => 'HU']],
    'GLS' => ['glsp', 'gls:1011-ALPHA', ['carrier' => 'gls', 'id' => '1011-ALPHA', 'name' => 'Alpha Zoo', 'address' => 'Batthyány tér 5.']],
    'Packeta' => ['pack', 'packeta:95', ['carrier' => 'packeta', 'id' => '95', 'name' => 'Budapest, Fő utca 3.', 'city' => 'Budapest']],
]);

test('a carrier that cannot be asked: the customer is told, nothing is ordered', function (): void {
    $this->foxpostDown = true;
    ($this->visit)('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => '1']);
    ($this->details)('fox', 'foxpost:hu719')->assertStatus(422)->assertSee('A csomagpontokat most nem tudjuk ellenőrizni.');
});

test('without the Packeta key it cannot be chosen; the lists are renewed at night', function (): void {
    app(Settings::class)->set(['shop.packeta' => ['key' => '', 'sender' => '']]);
    ($this->visit)('POST', '/kosar', ['variant' => $this->mug->id, 'quantity' => '1']);
    ($this->visit)('GET', '/penztar')->assertDontSee('data-point="packeta"', false)->assertSee('data-point="gls"', false);

    ($this->details)('glsp', 'gls:1011-ALPHA');
    touch(storage_path('app/private/shop-points/gls-hu.json'), time() - 7200);
    event(new MaintenanceRan);
    Http::assertSentCount(2);
});

test('the parcels go out in the files of the carriers', function (): void {
    $fox = ($this->order)('fox', 'foxpost:hu719');
    $pack = ($this->order)('pack', 'packeta:95');
    $gls = ($this->order)('glsp', 'gls:1011-ALPHA', 'transfer');
    $shipped = ($this->order)('fox', 'foxpost:hu719');
    $shipped->forceFill(['status' => 'shipped'])->save();
    $this->actingAs($this->developer);

    $csv = $this->get('/admin/shop/orders/export/foxpost')->assertOk()->streamedContent();
    expect(explode("\n", trim($csv)))->toBe([
        '"Címzett neve";"Címzett telefonszáma";"Címzett email címe";"Átvételi automata";Település;Irányítószám;"Utca, házszám";"Utánvét összeg";"Csomag méret";"Futár információk";"Saját adatok";Címkenyomtatás;Törékeny;"Egyedi vonalkód";"Referencia kód"',
        "\"Kiss Anna\";+36301234567;vevo@example.com;hu719;;;;2000;M;;;;;;{$fox->number}",
    ]);

    $csv = $this->get('/admin/shop/orders/export/packeta')->streamedContent();
    expect(explode("\n", trim($csv))[2])->toBe(";{$pack->number};Anna;Kiss;;vevo@example.com;+36301234567;2000;HUF;2000;0.7;95;bolt.hu");

    // Not paid yet by transfer: it waits.
    expect(trim($this->get('/admin/shop/orders/export/gls')->streamedContent()))->not->toContain($gls->number);
    $gls->forceFill(['payment_status' => 'paid'])->save();
    expect($this->get('/admin/shop/orders/export/gls')->streamedContent())->toContain("{$gls->number};\"Kiss Anna\";+36301234567;vevo@example.com;1011-ALPHA;\"Alpha Zoo\";1011;Budapest;\"Batthyány tér 5.\";HU;0;HUF;0.7");

    $this->get('/admin/shop/orders')->assertInertia(fn ($page) => $page->where('carriers', ['foxpost', 'gls', 'packeta']));
    $writer = User::factory()->create(['role_id' => Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['shop.products', 'shop.settings']])->id]);
    $this->actingAs($writer)->get('/admin/shop/orders/export/foxpost')->assertForbidden();
});

test('a Packeta method needs the key of the account', function (): void {
    $method = fn (string $kind): array => ['key' => null, 'enabled' => true, 'kind' => $kind, 'names' => ['hu' => 'Csomagpont'], 'notes' => [], 'price' => '0', 'vat' => 'normal', 'free_from' => null, 'countries' => []];
    $payment = ['enabled' => true, 'notes' => [], 'fee' => '0', 'vat' => 'normal'];
    $values = ['notify' => null, 'terms_page' => null, 'privacy_page' => null, 'shipping' => [$method('packeta')], 'payments' => ['cod' => $payment, 'transfer' => $payment, 'barion' => [...$payment, 'enabled' => false], 'simplepay' => [...$payment, 'enabled' => false], 'stripe' => [...$payment, 'enabled' => false]],
        'gateways' => ['barion' => ['test' => true, 'payee' => ''], 'simplepay' => ['test' => true, 'merchant' => '', 'company' => '', 'seat' => ''], 'stripe' => ['test' => true]], 'secrets' => [], 'packeta' => ['key' => '', 'sender' => '']];
    $this->actingAs($this->developer)->put('/admin/shop/checkout', $values)->assertSessionHasErrors('packeta.key');
    $this->put('/admin/shop/checkout', [...$values, 'packeta' => ['key' => 'abcdefgh12345678', 'sender' => 'bolt.hu']])->assertSessionHasNoErrors();
    expect(app(Settings::class)->get('shop.packeta'))->toBe(['key' => 'abcdefgh12345678', 'sender' => 'bolt.hu']);
    $this->get('/admin/shop/checkout')->assertInertia(fn ($page) => $page->where('values.packeta.key', 'abcdefgh12345678'));
});
