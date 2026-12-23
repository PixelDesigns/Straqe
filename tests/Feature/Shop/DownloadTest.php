<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Fields\MediaLibrary;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Leads\LeadSources;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Core\System\MaintenanceRan;
use App\Shop\Cart\Cart;
use App\Shop\Cart\CartItem;
use App\Shop\Cart\CartService;
use App\Shop\Custom\Upload;
use App\Shop\Downloads\Download;
use App\Shop\Mail\OrderMail;
use App\Shop\Models\Variant;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderData;
use App\Shop\Products\ProductService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    // The media library as the shop sees it: one protected file, one public.
    $this->file = tempnam(sys_get_temp_dir(), 'cms-download');
    file_put_contents($this->file, 'a PDF to sell');
    app()->instance(MediaLibrary::class, new class($this->file) implements MediaLibrary
    {
        public function __construct(private string $file) {}

        public function existing(array $ids, array $kinds = []): array
        {
            return [];
        }

        public function privateFile(string $id): ?array
        {
            return $id === 'vedett' ? ['path' => $this->file, 'name' => 'Útmutató.pdf', 'size' => 13] : null;
        }

        public function import(string $path, string $name, User $user): ?string
        {
            return null;
        }

        public function summaries(array $ids): array
        {
            return [];
        }

        public function pictures(array $ids, string $locale): array
        {
            return [];
        }
    });
    $this->product = function (string $title, array $changes): Variant {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save();
        app(ProductService::class)->save($entry, ['kind' => 'physical', 'vat' => 'normal', 'track_stock' => false, 'options' => [],
            'variants' => [['id' => null, 'values' => [], 'sku' => null, 'price' => '787.4016', 'stock' => 0, 'stock_before' => 0, 'weight' => null, 'media' => null, 'enabled' => true]], ...$changes], $this->developer);

        return ProductService::of($entry)->variants->sole();
    };
    app(Settings::class)->set([
        'shop.shipping' => [['key' => 'bolt', 'enabled' => true, 'kind' => 'pickup', 'names' => ['hu' => 'Átvétel'], 'notes' => [], 'price' => 0, 'vat' => 'normal', 'free_from' => null]],
        'shop.payments' => ['transfer' => ['enabled' => true, 'notes' => [], 'fee' => 0, 'vat' => 'normal']],
    ]);
    $this->cookies = [];
    $this->visit = function (string $method, string $uri, array $data = [], array $server = [], array $files = []): TestResponse {
        $response = $this->call($method, $uri, $data, $this->cookies, $files, $server);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    };
    $this->checkout = function (array $details = [], array $summary = ['waiver' => '1']): TestResponse {
        ($this->visit)('POST', '/penztar', ['email' => 'vevo@example.com', 'name' => 'Kiss Anna', 'phone' => '+36 30 123 4567', 'zip' => '1111', 'city' => 'Budapest', 'address' => 'Fő u. 1.', 'shipping_method' => 'bolt', 'payment_method' => 'transfer', ...$details])->assertRedirect('/penztar/osszegzes');
        preg_match('/name="total" value="(\d+)"/', (string) ($this->visit)('GET', '/penztar/osszegzes')->getContent(), $match);

        return ($this->visit)('POST', '/penztar/osszegzes', ['total' => $match[1] ?? '', 'accept' => '1', ...$summary]);
    };
});

afterEach(function (): void {
    @unlink($this->file);
    File::deleteDirectory(config()->string('cms.page_cache'));
});

test('a product to download needs a protected file', function (): void {
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), 'E-könyv', $this->developer);
    $input = ['kind' => 'download', 'vat' => 'normal', 'track_stock' => false, 'options' => [], 'variants' => [['id' => null, 'values' => [], 'sku' => null, 'price' => '1000', 'stock' => 0, 'stock_before' => 0, 'weight' => null, 'media' => null, 'enabled' => true]]];
    $this->actingAs($this->developer);

    $this->putJson("/admin/shop/products/{$entry->id}", $input)->assertJsonValidationErrors('downloads');
    $this->putJson("/admin/shop/products/{$entry->id}", [...$input, 'downloads' => ['nyilvanos']])->assertJsonValidationErrors('downloads.0');
    $this->putJson("/admin/shop/products/{$entry->id}", [...$input, 'downloads' => ['vedett'], 'download_days' => 7, 'download_count' => 3])->assertOk()
        ->assertJsonPath('values.downloads', ['vedett'])->assertJsonPath('values.download_days', 7)->assertJsonPath('downloadDefaults', ['days' => 30, 'count' => 5]);
});

test('bought: the customer consents, pays, and gets links that run out', function (): void {
    $book = ($this->product)('E-könyv', ['kind' => 'download', 'downloads' => ['vedett'], 'download_count' => 2]);
    ($this->visit)('POST', '/kosar', ['variant' => $book->id, 'quantity' => '1']);

    // No shipping for a file; and the right to withdraw goes only with the customer's consent.
    ($this->visit)('GET', '/penztar/osszegzes');
    ($this->checkout)(['shipping_method' => ''], [])->assertStatus(422)->assertSee('el kell fogadnod az azonnali teljesítést');
    ($this->checkout)(['shipping_method' => ''])->assertRedirect();
    $order = Order::query()->with('lines')->sole();
    expect($order->waiver_at)->not->toBeNull()->and($order->lines->sole()->only(['product_kind', 'no_withdrawal']))->toBe(['product_kind' => 'download', 'no_withdrawal' => true]);

    // Not paid yet: nothing to download.
    expect(Download::query()->count())->toBe(0);
    $this->actingAs($this->developer)->put("/admin/shop/orders/{$order->id}", ['status' => 'new', 'payment_status' => 'paid', 'notify' => false])->assertSessionHasNoErrors();
    $download = Download::query()->sole();
    expect($download->only(['name', 'max_count']))->toBe(['name' => 'Útmutató.pdf', 'max_count' => 2])->and($download->expires_at->isAfter(now()->addDays(29)))->toBeTrue();
    Mail::assertQueued(OrderMail::class, fn (OrderMail $mail): bool => $mail->what === 'downloads' && str_contains($mail->render(), "/letoltes/{$download->token}"));
    $this->get("/rendeles/{$order->token}")->assertSee('Útmutató.pdf')->assertSee("/letoltes/{$download->token}", false);

    $file = $this->get("/letoltes/{$download->token}")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect($file->headers->get('Content-Disposition'))->toContain('attachment');
    // The rest of the file in pieces is not counted again.
    $this->get("/letoltes/{$download->token}", ['Range' => 'bytes=5-'])->assertStatus(206);
    $this->get("/letoltes/{$download->token}")->assertOk();
    $this->get("/letoltes/{$download->token}")->assertStatus(410)->assertSee('lejárt');
    $this->get('/letoltes/'.str_repeat('a', 40))->assertStatus(410);

    // Renewed in the admin: it works again.
    $this->post("/admin/shop/orders/{$order->id}/downloads")->assertSessionHasNoErrors();
    $this->get("/letoltes/{$download->token}")->assertOk();
    // The money was given back, the file goes too.
    $order->refresh()->forceFill(['payment_status' => 'refunded'])->save();
    $this->get("/letoltes/{$download->token}")->assertStatus(410);
    $order->forceFill(['payment_status' => 'paid'])->save();
    $this->travel(31)->days();
    $this->get("/letoltes/{$download->token}")->assertStatus(410);

    $writer = User::factory()->create(['role_id' => Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['shop.products', 'shop.settings']])->id]);
    $this->actingAs($writer)->post("/admin/shop/orders/{$order->id}/downloads")->assertForbidden();
});

test('a download is taxed where the customer lives', function (string $country, ?string $company, string $vat): void {
    app(Settings::class)->set(['shop.countries' => ['DE', 'US'], 'shop.vat_destination' => true, 'shop.vat_companies' => true]);
    $book = ($this->product)('E-könyv', ['kind' => 'download', 'downloads' => ['vedett']]);
    $mug = ($this->product)('Bögre', []);
    ($this->visit)('POST', '/kosar', ['variant' => $book->id, 'quantity' => '1']);
    ($this->visit)('POST', '/kosar', ['variant' => $mug->id, 'quantity' => '1']);
    // The goods are fetched in the shop: their VAT stays at home.
    ($this->checkout)(['country' => $country, ...($company ? ['company' => $company, 'tax_number' => 'DE123456789'] : [])])->assertRedirect();

    expect(Order::query()->sole()->lines->pluck('vat_name', 'name')->all())->toBe(['E-könyv' => $vat, 'Bögre' => '27%', 'Átvétel' => '27%']);
})->with([
    'a person in Germany' => ['DE', null, '19% (DE)'],
    'a person in the USA' => ['US', null, '0% (EX)'],
]);

test('what the customer gives: texts and a file, kept apart, protected', function (): void {
    $ring = ($this->product)('Gyűrű', ['fields' => [
        ['id' => 'szoveg', 'type' => 'text', 'required' => true, 'label' => 'Gravírozás'],
        ['id' => 'kep', 'type' => 'file', 'required' => false, 'label' => 'Minta'],
    ]]);
    $this->get('/termekek/gyuru')->assertSee('name="custom[szoveg]"', false)->assertSee('enctype="multipart/form-data"', false);

    ($this->visit)('POST', '/kosar', ['variant' => $ring->id])->assertStatus(422)->assertSee('Töltsd ki: Gravírozás.');
    $fake = UploadedFile::fake()->createWithContent('minta.png', '<?php echo 1;');
    ($this->visit)('POST', '/kosar', ['variant' => $ring->id, 'custom' => ['szoveg' => 'Anna']], files: ['custom_files' => ['kep' => $fake]])->assertStatus(422)->assertSee('csak JPG, PNG, WebP vagy PDF');
    ($this->visit)('POST', '/kosar', ['variant' => $ring->id, 'custom' => ['szoveg' => "Anna\u{0}"]], files: ['custom_files' => ['kep' => UploadedFile::fake()->image('minta.png', 20, 20)]])->assertRedirect('/kosar');
    ($this->visit)('POST', '/kosar', ['variant' => $ring->id, 'custom' => ['szoveg' => 'Béla']]);
    ($this->visit)('POST', '/kosar', ['variant' => $ring->id, 'custom' => ['szoveg' => 'Béla']]);
    expect(CartItem::query()->orderBy('id')->pluck('quantity')->all())->toBe([1, 2]);
    ($this->visit)('GET', '/kosar')->assertSee('Gravírozás: Anna')->assertSee('Minta: minta.png');

    $upload = Upload::query()->sole();
    Storage::disk('local')->assertExists($upload->path);
    expect($upload->path)->toStartWith('shop-uploads/')->and($upload->mime)->toBe('image/png');

    ($this->checkout)([], [])->assertRedirect();
    $order = Order::query()->with('lines')->sole();
    expect($order->lines->where('kind', 'item')->pluck('custom')->all())->toBe([
        [['id' => 'szoveg', 'type' => 'text', 'label' => 'Gravírozás', 'value' => 'Anna'], ['id' => 'kep', 'type' => 'file', 'label' => 'Minta', 'value' => 'minta.png', 'upload' => $upload->id]],
        [['id' => 'szoveg', 'type' => 'text', 'label' => 'Gravírozás', 'value' => 'Béla']],
    ])->and($upload->refresh()->order_id)->toBe($order->id);

    $this->actingAs($this->developer)->get("/admin/shop/orders/{$order->id}")->assertInertia(fn ($page) => $page->where('lines.0.custom.1.url', route('shop.uploads.show', $upload->id)));
    $this->get("/admin/shop/uploads/{$upload->id}")->assertOk()->assertHeader('Content-Type', 'image/png');
    $writer = User::factory()->create(['role_id' => Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['shop.products', 'shop.settings']])->id]);
    $this->actingAs($writer)->get("/admin/shop/uploads/{$upload->id}")->assertForbidden();

    // Erased with the customer's data; what nobody ordered goes after a month.
    ($this->visit)('POST', '/kosar', ['variant' => $ring->id, 'custom' => ['szoveg' => 'C']], files: ['custom_files' => ['kep' => UploadedFile::fake()->image('masik.png', 20, 20)]]);
    $left = Upload::query()->whereNull('order_id')->sole();
    app(PersonalData::class)->erase('vevo@example.com');
    Storage::disk('local')->assertMissing($upload->path);
    $this->travel(32)->days();
    event(new MaintenanceRan);
    Storage::disk('local')->assertMissing($left->path);
    expect(Upload::query()->count())->toBe(0);
});

test('the shop sets how long and how many times', function (): void {
    $this->actingAs($this->developer);
    $form = ['country' => 'HU', 'countries' => [], 'vat_destination' => false, 'vat_companies' => false, 'vat_abroad' => [], 'currency' => 'HUF', 'vat_exempt' => false, 'show_net' => false, 'low_stock' => 3, 'rates' => [['key' => 'normal', 'name' => '27%', 'percent' => '27']], 'download_days' => 14, 'download_count' => 10];
    $this->put('/admin/shop/settings', $form)->assertSessionHasNoErrors();
    expect(app(Settings::class)->get('shop.downloads'))->toBe(['days' => 14, 'count' => 10]);
    $this->put('/admin/shop/settings', [...$form, 'download_days' => 0])->assertSessionHasErrors('download_days');
});

test('for a download the phone is the customer\'s choice; what was typed and not ordered is not kept long', function (): void {
    $book = ($this->product)('E-könyv', ['kind' => 'download', 'downloads' => ['vedett']]);
    ($this->visit)('POST', '/kosar', ['variant' => $book->id, 'quantity' => '1']);
    app(Settings::class)->set([LeadSources::SETTING => true]);

    ($this->visit)('POST', '/penztar', ['email' => 'vevo@example.com', 'name' => 'Kiss Anna', 'phone' => '', 'zip' => '1111', 'city' => 'Budapest', 'address' => 'Fő u. 1.', 'shipping_method' => '', 'payment_method' => 'transfer'])->assertRedirect('/penztar/osszegzes');
    // The page has no measuring code: the source the browser kept with consent is passed on by a script of its own.
    ($this->visit)('GET', '/penztar/osszegzes')->assertOk()->assertSee("sessionStorage.getItem('cms_lead')", false)->assertSee('cms_consent=', false);

    $cart = Cart::query()->sole();
    expect($cart->checkout['email'] ?? null)->toBe('vevo@example.com')
        ->and(app(OrderData::class)->find('vevo@example.com'))->toHaveCount(1);

    // Two days on it is still a cart, but nobody's data.
    $this->travel(CartService::TYPED_HOURS + 1)->hours();
    app(CartService::class)->purge();
    expect($cart->fresh()?->checkout)->toBeNull();
});
