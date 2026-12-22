<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Modules\ModuleState;
use App\Core\Settings\Settings;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use App\Media\Models\MediaStatus;
use App\Shop\Models\Product;
use App\Shop\Models\Variant;
use App\Shop\Products\ProductService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
    $this->entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), 'Póló', $this->admin);
    $this->variant = fn (array $changes = []): array => ['id' => null, 'values' => [], 'sku' => null, 'price' => '7866.1417', 'stock' => 5, 'stock_before' => 0, 'weight' => null, 'media' => null, 'enabled' => true, ...$changes];
    $this->input = fn (array $changes = []): array => ['kind' => 'physical', 'vat' => 'normal', 'track_stock' => true, 'options' => [], 'variants' => [($this->variant)()], ...$changes];
    $this->save = fn (array $changes = [], ?Entry $entry = null) => $this->putJson('/admin/shop/products/'.($entry ?? $this->entry)->id, ($this->input)($changes));
    $this->sizes = [['id' => 'meret', 'name' => 'Méret', 'values' => [['id' => 'kics', 'name' => 'S'], ['id' => 'nagy', 'name' => 'L']]]];
    $this->panel = fn (): array => collect($this->get("/admin/content/product/{$this->entry->id}")->inertiaProps('panels'))->firstWhere('component', 'product')['data'];
});

test('a new product starts empty and keeps its price, number and stock', function (): void {
    expect(($this->panel)())->toMatchArray(['currency' => 'HUF', 'exempt' => false])
        ->and(($this->panel)()['values'])->toMatchArray(['kind' => 'physical', 'vat' => 'normal', 'variants' => []]);

    ($this->save)(['variants' => [($this->variant)(['sku' => 'POLO-1', 'weight' => 180])]])->assertOk()
        ->assertJsonPath('values.variants.0.price', '7866.1417')->assertJsonPath('values.variants.0.stock_before', 5);

    expect(Variant::query()->sole())->toMatchArray(['net_price' => 78_661_417, 'sku' => 'POLO-1', 'stock' => 5, 'weight' => 180, 'choice' => '']);
    $row = $this->get('/admin/content/product')->inertiaProps('entries')['data'][0];
    expect($row['values'])->toMatchArray(['shop_price' => "9\u{a0}990\u{a0}Ft", 'shop_stock' => '5', 'shop_sku' => 'POLO-1']);
});

test('what was sold while the editor was open stays sold', function (): void {
    ($this->save)()->assertOk();
    $variant = Variant::query()->sole();
    $variant->forceFill(['stock' => 3])->save(); // Two were sold.

    // The editor still shows 5 and sets 15: ten came in.
    ($this->save)(['variants' => [($this->variant)(['id' => $variant->id, 'stock' => 15, 'stock_before' => 5])]])->assertOk();
    expect($variant->fresh()->stock)->toBe(13);

    ($this->save)(['variants' => [($this->variant)(['id' => $variant->id, 'stock' => 0, 'stock_before' => 15])]])->assertOk();
    expect($variant->fresh()->stock)->toBe(0);
});

test('variants keep their own price and stock, also when they change places', function (): void {
    ($this->save)(['options' => $this->sizes, 'variants' => [
        ($this->variant)(['values' => ['kics'], 'sku' => 'S', 'stock' => 1]),
        ($this->variant)(['values' => ['nagy'], 'sku' => 'L', 'stock' => 2, 'price' => '10000']),
    ]])->assertOk();
    [$small, $large] = Variant::query()->orderBy('position')->get()->all();

    $stock = fn (): string => $this->get('/admin/content/product')->inertiaProps('entries')['data'][0]['values']['shop_stock'];
    expect($stock())->toBe('3 (kevés)');
    $small->forceFill(['stock' => 0])->save();
    expect($stock())->toBe('2 (1 változat elfogyott)');
    $large->forceFill(['stock' => 0])->save();
    expect($stock())->toBe('elfogyott');
    $small->forceFill(['stock' => 1])->save();
    $large->forceFill(['stock' => 2])->save();

    // Places and numbers swapped in one save: the unique keys must not get in the way.
    ($this->save)(['options' => $this->sizes, 'variants' => [
        ($this->variant)(['id' => $large->id, 'values' => ['kics'], 'sku' => 'S', 'stock' => 2, 'stock_before' => 2, 'price' => '10000']),
        ($this->variant)(['id' => $small->id, 'values' => ['nagy'], 'sku' => 'L', 'stock' => 1, 'stock_before' => 1]),
    ]])->assertOk();

    expect($large->fresh())->toMatchArray(['choice' => 'kics', 'sku' => 'S', 'stock' => 2, 'position' => 0])
        ->and($small->fresh())->toMatchArray(['choice' => 'nagy', 'sku' => 'L', 'stock' => 1, 'position' => 1]);

    // Left out is deleted.
    ($this->save)(['variants' => [($this->variant)(['id' => $large->id])]])->assertOk();
    expect(Variant::query()->pluck('id')->all())->toBe([$large->id])->and(Product::query()->sole()->options)->toBeNull();
});

test('what does not fit together is refused', function (array $changes, string $error): void {
    $variants = array_map(fn (array $variant): array => ($this->variant)($variant), $changes['variants'] ?? [[]]);
    ($this->save)([...$changes, 'options' => ($changes['options'] ?? false) ? $this->sizes : [], 'variants' => $variants])->assertUnprocessable()->assertJsonValidationErrors($error);
    expect(Variant::query()->count())->toBe(0);
})->with([
    'a missing choice' => [['options' => true, 'variants' => [['values' => []]]], 'variants.0.values'],
    'an unknown choice' => [['options' => true, 'variants' => [['values' => ['xxxx']]]], 'variants.0.values'],
    'the same choice twice' => [['options' => true, 'variants' => [['values' => ['kics']], ['values' => ['kics']]]], 'variants.1.values'],
    'two without options' => [['variants' => [[], []]], 'variants.1.values'],
    'a variant of nobody' => [['variants' => [['id' => '01ma74rt32v4pnsfhkb6ne8gmb']]], 'variants.0.values'],
    'the same number twice' => [['options' => true, 'variants' => [['values' => ['kics'], 'sku' => 'A'], ['values' => ['nagy'], 'sku' => 'a']]], 'variants.0.sku'],
    'a price that is none' => [['variants' => [['price' => '12,5']]], 'variants.0.price'],
    'a negative stock' => [['variants' => [['stock' => -1]]], 'variants.0.stock'],
    'an unknown rate' => [['vat' => 'x'], 'vat'],
    'a picture that is gone' => [['variants' => [['media' => '01ma74rt32v4pnsfhkb6ne8gmb']]], 'variants.0.media'],
]);

test('an item number belongs to one product', function (): void {
    ($this->save)(['variants' => [($this->variant)(['sku' => 'ABC'])]])->assertOk();
    $other = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), 'Másik', $this->admin);

    ($this->save)(['variants' => [($this->variant)(['sku' => 'abc'])]], $other)->assertJsonValidationErrors('variants.0.sku');
    ($this->save)(['variants' => [($this->variant)(['id' => Variant::query()->sole()->id, 'sku' => 'abc'])]])->assertOk();
});

test('another product\'s variant cannot be taken over', function (): void {
    ($this->save)()->assertOk();
    $other = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), 'Másik', $this->admin);

    ($this->save)(['variants' => [($this->variant)(['id' => Variant::query()->sole()->id])]], $other)->assertJsonValidationErrors('variants.0.values');
});

test('a price change is remembered, the same price is not', function (): void {
    ($this->save)()->assertOk();
    $id = Variant::query()->sole()->id;
    ($this->save)(['variants' => [($this->variant)(['id' => $id, 'stock_before' => 5])]])->assertOk();
    expect(DB::table('shop_price_history')->count())->toBe(1);

    ($this->save)(['variants' => [($this->variant)(['id' => $id, 'stock_before' => 5, 'price' => '1000'])]])->assertOk();
    expect(DB::table('shop_price_history')->orderBy('id')->pluck('gross_price')->all())->toBe([99_900_000, 12_700_000]);
});

test('a language version is the same product with its own names', function (): void {
    ($this->save)(['options' => $this->sizes, 'variants' => [($this->variant)(['values' => ['kics']])]])->assertOk();
    $english = app(EntryService::class)->translate($this->entry, 'en', $this->admin);
    $options = $this->sizes;
    $options[0]['name'] = 'Size';

    ($this->save)(['options' => $options, 'variants' => [($this->variant)(['id' => Variant::query()->sole()->id, 'values' => ['kics'], 'stock_before' => 5])]], $english)->assertOk();
    expect(Product::query()->sole()->options[0]['name'])->toBe(['hu' => 'Méret', 'en' => 'Size'])
        ->and(($this->panel)()['values']['options'][0]['name'])->toBe('Méret');

    // It goes with the last of its versions.
    app(EntryService::class)->delete($english, $this->admin);
    expect(Product::query()->count())->toBe(1);
    app(EntryService::class)->delete($this->entry, $this->admin);
    expect(Product::query()->count())->toBe(0)->and(Variant::query()->count())->toBe(0);
});

test('a copy has the prices, but no number and nothing in stock', function (): void {
    ($this->save)(['options' => $this->sizes, 'variants' => [($this->variant)(['values' => ['kics'], 'sku' => 'S'])]])->assertOk();
    $copy = app(EntryService::class)->duplicate($this->entry, $this->admin);

    expect(ProductService::of($copy)?->variants->sole())->toMatchArray(['net_price' => 78_661_417, 'sku' => null, 'stock' => 0, 'choice' => 'kics']);
});

test('the picture of a variant counts as used', function (): void {
    $image = Media::query()->forceCreate(['path' => 'kek.jpg', 'filename' => 'kek.jpg', 'original_name' => 'kek.jpg', 'checksum' => str_repeat('a', 64), 'variants' => [], 'extension' => 'jpg', 'mime' => 'image/jpeg', 'kind' => MediaKind::Image, 'size' => 1, 'status' => MediaStatus::Ready]);
    ($this->save)(['variants' => [($this->variant)(['media' => $image->id])]])->assertOk();
    expect(DB::table('media_usages')->where('media_id', $image->id)->value('field_key'))->toBe('variants');

    // Saving the texts keeps it.
    $this->put("/admin/content/product/{$this->entry->id}", ['title' => 'Póló', 'slug' => 'polo', 'fields' => [], 'terms' => [], 'status' => 'draft'])->assertSessionHasNoErrors();
    expect(DB::table('media_usages')->where('media_id', $image->id)->count())->toBe(1);
});

test('only who may work on the products changes them', function (): void {
    $role = Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['entries.product.view', 'entries.product.edit', 'entries.product.edit_others']]);
    $writer = User::factory()->create(['role_id' => $role->id]);
    $this->actingAs($writer);
    ($this->save)()->assertForbidden();
    expect($this->get("/admin/content/product/{$this->entry->id}")->assertOk()->inertiaProps('panels'))->toBe([]);

    // The right to the prices is not a right to others' entries.
    $role->forceFill(['capabilities' => ['entries.product.view', 'entries.product.edit', 'shop.products']])->save();
    $this->actingAs($writer->fresh());
    ($this->save)()->assertForbidden();
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Oldal', $writer);
    ($this->save)([], $page)->assertNotFound();
});

test('a product locked by somebody else is not saved', function (): void {
    $this->entry->forceFill(['locked_by' => User::factory()->admin()->create()->id, 'locked_at' => now()])->save();
    ($this->save)()->assertJsonValidationErrors('lock');
});

test('the shop has its currency and rates', function (): void {
    ($this->save)(['vat' => 'low'])->assertOk();
    $rates = [['key' => 'normal', 'name' => '27%', 'percent' => 27], ['key' => 'low', 'name' => 'Könyv', 'percent' => 5.5], ['key' => null, 'name' => 'Új', 'percent' => 12], ['key' => null, 'name' => 'Még egy', 'percent' => 1]];
    $form = ['country' => 'HU', 'countries' => [], 'vat_destination' => false, 'vat_companies' => false, 'vat_abroad' => [], 'currency' => 'EUR', 'vat_exempt' => false, 'show_net' => false, 'low_stock' => 10, 'rates' => $rates];

    $this->put('/admin/shop/settings', [...$form, 'rates' => [$rates[0]]])->assertSessionHasErrors('rates');
    $this->put('/admin/shop/settings', $form)->assertSessionHasNoErrors();
    $saved = app(Settings::class)->get('shop.vat_rates');
    expect(array_column($saved, 'rate'))->toBe([2700, 550, 1200, 100])->and($saved[1]['key'])->toBe('low')->and($saved[2]['key'])->toMatch('/^[a-z0-9]{8}$/');

    // Another rate and currency: another price for the customer.
    expect(DB::table('shop_price_history')->orderByDesc('id')->first())->toMatchArray(['currency' => 'EUR', 'gross_price' => 82_987_800]);
    expect($this->get('/admin/content/product')->inertiaProps('entries')['data'][0]['values']['shop_stock'])->toBe('5 (kevés)');

    $this->put('/admin/shop/settings', [...$form, 'rates' => $saved === [] ? [] : array_map(fn (array $rate): array => ['key' => $rate['key'], 'name' => $rate['name'], 'percent' => $rate['rate'] / 100], $saved), 'vat_exempt' => true])->assertSessionHasNoErrors();
    expect($this->get('/admin/content/product')->inertiaProps('entries')['data'][0]['values']['shop_price'])->toBe("7\u{a0}866,14\u{a0}€");
});

test('only who may set up the shop sees its settings', function (): void {
    $this->actingAs(User::factory()->role('editor')->create());
    $this->get('/admin/shop/settings')->assertForbidden();
    $this->put('/admin/shop/settings', [])->assertForbidden();
});

test('the shop is off until somebody switches it on', function (): void {
    $file = storage_path('framework/testing/optional-'.uniqid().'.json');
    $state = new ModuleState($file, ['shop']);
    expect($state->isModuleEnabled('shop'))->toBeFalse()->and($state->isModuleEnabled('blog'))->toBeTrue();
    $before = $state->fingerprint();

    $state->setModule('shop', true);
    expect((new ModuleState($file, ['shop']))->isModuleEnabled('shop'))->toBeTrue()->and($state->fingerprint())->not->toBe($before);

    $state->setModule('shop', false);
    expect((new ModuleState($file, ['shop']))->isModuleEnabled('shop'))->toBeFalse();
    File::delete($file);
});
