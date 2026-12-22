<?php

declare(strict_types=1);

use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Core\Http\RemoteFile;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Media\Models\Media;
use App\Shop\Import\ProductCsv;
use App\Shop\Import\ShopImport;
use App\Shop\Models\Product;
use App\Shop\Products\ProductService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->storage = storage_path('framework/testing/storage-'.uniqid());
    File::ensureDirectoryExists($this->storage);
    app()->useStoragePath($this->storage);
    config(['cms.media_path' => $this->storage.'/public-media']);
    Http::preventStrayRequests();
    ob_start();
    $image = imagecreatetruecolor(8, 8);
    imagepng($image);
    $this->png = (string) ob_get_clean();
    ob_start();
    imagepng(imagecreatetruecolor(9, 9));
    $this->other = (string) ob_get_clean();
    $this->developer = User::factory()->developer()->create();
    $this->actingAs($this->developer);
    $this->csv = fn (array $rows): string => implode("\n", array_map(fn (array $row): string => implode(',', array_map(fn (string $cell): string => '"'.str_replace('"', '""', $cell).'"', $row)), $rows));
    $this->send = fn (string $text, bool $gross = true) => $this->post('/admin/shop/import', ['file' => UploadedFile::fake()->createWithContent('woo.csv', $text), 'gross' => $gross]);
});

afterEach(fn () => File::deleteDirectory($this->storage));

test('a WooCommerce export with Hungarian columns: products, variants, categories, sale and images', function (): void {
    Http::fake([
        '93.184.216.34/bogre.png' => Http::response($this->png, 200, ['Content-Type' => 'image/png']),
        '93.184.216.34/polo-s.png' => Http::response($this->other, 200, ['Content-Type' => 'image/png']),
    ]);
    $text = "\xEF\xBB\xBF".($this->csv)([
        ['Azonosító', 'Típus', 'Cikkszám', 'Név', 'Közzétéve', 'Rövid leírás', 'Leírás', 'Akciós ár', 'Normál ár', 'Kategória', 'Képek', 'Fő', 'Készlet', 'Raktáron?', 'Tömeg (kg)', 'Tulajdonság neve 1', 'Tulajdonság (1) értéke(i)'],
        ['10', 'simple', 'BOG-1', 'Bögre', '1', '<p>Kerámia <b>bögre</b></p>', '<p>Szép.</p><script>alert(1)</script>', '1000', '1270', 'Konyha > Bögrék', 'http://93.184.216.34/bogre.png', '', '5', '1', '0,35', '', ''],
        ['20', 'variable', '', 'Póló', '0', '', '', '', '', 'Ruha', '', '', '', '', '', 'Méret', 'S, M'],
        ['21', 'variation', 'POLO-S', 'Póló - S', '1', '', '', '', '2540', '', 'http://93.184.216.34/polo-s.png', 'id:20', '3', '1', '', 'Méret', 'S'],
        ['22', 'variation', 'POLO-M', 'Póló - M', '1', '', '', '', '2540', '', '', 'id:20', '0', '0', '', 'Méret', 'M'],
        ['30', 'grouped', 'CSOM', 'Csomag', '1', '', '', '', '', '', '', '', '', '', '', '', ''],
        ['31', 'variation', 'X', 'Árva', '1', '', '', '', '100', '', '', 'id:99', '', '', '', 'Méret', 'L'],
    ]);

    ($this->send)($text)->assertSessionHasNoErrors();
    $import = ShopImport::query()->sole();
    expect($import->only(['status', 'total', 'done', 'created', 'updated', 'images']))->toBe(['status' => 'done', 'total' => 2, 'done' => 2, 'created' => 2, 'updated' => 0, 'images' => 2])
        ->and(implode("\n", $import->problems ?? []))->toContain('6. sor')->toContain('grouped')->toContain('7. sor');

    $mug = Entry::query()->where('title', 'Bögre')->sole();
    $variant = ProductService::of($mug)->variants->sole();
    // Gross in the file: 1 270 is 1 000 net; on sale for 1 000.
    expect($mug->status)->toBe(EntryStatus::Published)
        ->and($mug->fields['rovid_leiras'])->toBe('Kerámia bögre')
        ->and((string) $mug->fields['leiras'])->toContain('Szép.')->not->toContain('script')
        ->and($variant->only(['sku', 'net_price', 'sale_price', 'gross_price', 'stock', 'weight']))->toBe(['sku' => 'BOG-1', 'net_price' => 10_000_000, 'sale_price' => 7_874_016, 'gross_price' => 10_000_000, 'stock' => 5, 'weight' => 350])
        ->and($mug->fields['kepek'])->toHaveCount(1)
        ->and(Media::query()->count())->toBe(2);
    $kitchen = Term::query()->where('name', 'Konyha')->sole();
    expect(Term::query()->where('name', 'Bögrék')->sole()->parent_id)->toBe($kitchen->id)
        ->and($mug->terms()->pluck('name')->all())->toBe(['Bögrék']);

    $shirt = Entry::query()->where('title', 'Póló')->sole();
    $product = ProductService::of($shirt);
    expect($shirt->status)->toBe(EntryStatus::Draft)
        ->and(Product::nameIn($product->options[0]['name'], 'hu', 'hu'))->toBe('Méret')
        ->and($product->variants->pluck('stock', 'sku')->all())->toBe(['POLO-S' => 3, 'POLO-M' => 0])
        ->and($product->track_stock)->toBeTrue()
        ->and($product->variants->firstWhere('sku', 'POLO-S')->media_id)->not->toBeNull();

    // Again, with other numbers: the same products change.
    $again = str_replace(['"1270"', '"5","1","0,35"'], ['"1524"', '"7","1","0,35"'], $text);
    ($this->send)($again)->assertSessionHasNoErrors();
    expect(ShopImport::query()->latest('created_at')->latest('id')->first()->only(['created', 'updated']))->toBe(['created' => 0, 'updated' => 2])
        ->and(ProductService::of($mug)->variants->sole()->only(['id', 'net_price', 'stock']))->toBe(['id' => $variant->id, 'net_price' => 12_000_000, 'stock' => 7])
        ->and(Entry::query()->where('type', 'product')->count())->toBe(2)
        ->and(Media::query()->count())->toBe(2);

    // Ours back: nothing new.
    $export = $this->get('/admin/shop/import/export')->assertOk()->streamedContent();
    expect($export)->toContain('BOG-1')->toContain('POLO-S')->toContain('Konyha > Bögrék')->toContain('Attribute 1 name');
    ($this->send)($export)->assertSessionHasNoErrors();
    expect(ShopImport::query()->latest('created_at')->latest('id')->first()->only(['created', 'updated']))->toBe(['created' => 0, 'updated' => 2])
        ->and(Entry::query()->where('type', 'product')->count())->toBe(2)
        ->and(ProductService::of($shirt)->variants->pluck('stock', 'sku')->all())->toBe(['POLO-S' => 3, 'POLO-M' => 0]);
})->skip(fn (): bool => ! function_exists('imagepng'), 'GD');

test('the import page is for who may change the products; what is no CSV is said', function (): void {
    ($this->send)('ez nem csv')->assertSessionHasErrors('file');
    $this->get('/admin/shop/import')->assertOk();

    $role = Role::query()->forceCreate(['key' => 'rendelesek', 'name' => 'Rendelések', 'capabilities' => ['shop.orders']]);
    $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    $this->get('/admin/shop/import')->assertForbidden();
    $this->get('/admin/shop/import/export')->assertForbidden();
    ($this->send)("Name,Regular price\nA,1")->assertForbidden();
});

test('an image is fetched from public addresses only', function (string $url): void {
    Http::fake(['*' => Http::response('x')]);

    expect(RemoteFile::download($url))->toBeNull();
    Http::assertNothingSent();
})->with([
    'the server itself' => 'http://127.0.0.1/kep.png',
    'the local network' => 'http://10.0.0.5/kep.png',
    'the cloud metadata' => 'http://169.254.169.254/latest/meta-data',
    'IPv6 loopback' => 'http://[::1]/kep.png',
    'a name of the server' => 'http://localhost/kep.png',
    'not http' => 'file:///etc/passwd',
    'with a password' => 'http://user:pass@93.184.216.34/kep.png',
]);

test('a redirect inside is not followed', function (): void {
    Http::fake(['93.184.216.34/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/admin'])]);

    expect(RemoteFile::download('http://93.184.216.34/kep.png'))->toBeNull();
    Http::assertSentCount(1);
});

test('a list saved by a Hungarian Excel keeps its letters', function (): void {
    $read = ProductCsv::read((string) iconv('UTF-8', 'CP1250', "Name;Regular price\nŐszi bögre – űrös;1000\n"));

    expect(json_encode($read, JSON_UNESCAPED_UNICODE))->toContain('Őszi bögre – űrös');
});
