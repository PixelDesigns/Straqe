<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use App\Media\Models\MediaStatus;
use App\Rendering\Api\EntryPresenter;
use App\Shop\Products\ProductForm;
use App\Shop\Products\ProductService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->type = fn (string $type) => app(SchemaRepository::class)->get()->type($type);
    /** "S/Fekete" => [gross price, stock], '' for a simple product. */
    $this->product = function (string $title, array $variants, array $changes = [], array $fields = []): Entry {
        $entry = app(EntryService::class)->create(($this->type)('product'), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'fields' => $fields])->save();
        $options = [];
        $names = ['Méret', 'Szín'];

        foreach (array_keys($variants) as $choice) {
            foreach ($choice === '' ? [] : explode('/', (string) $choice) as $index => $value) {
                $options[$index] ??= ['id' => "opt{$index}", 'name' => $names[$index], 'values' => []];
                $options[$index]['values'][$value] = ['id' => substr(md5($value), 0, 6), 'name' => $value];
            }
        }

        app(ProductService::class)->save($entry, [
            'kind' => 'physical', 'vat' => 'zero', 'track_stock' => true,
            'options' => array_map(fn (array $option): array => [...$option, 'values' => array_values($option['values'])], $options),
            'variants' => array_map(fn (string $choice, array $row): array => [
                'id' => null, 'values' => $choice === '' ? [] : array_map(fn (string $value): string => substr(md5($value), 0, 6), explode('/', $choice)),
                'sku' => $row[2] ?? null, 'price' => $row[0] === null ? null : (string) $row[0], 'stock' => $row[1], 'stock_before' => 0, 'weight' => null, 'media' => $row[3] ?? null, 'enabled' => $row[4] ?? true,
            ], array_map(strval(...), array_keys($variants)), $variants),
            ...$changes,
        ], $this->developer);

        return $entry->fresh();
    };
    $this->titles = function (string $address): array {
        preg_match_all('/b-product-card-title">([^<]*)</', (string) $this->get($address)->assertOk()->getContent(), $match);

        return $match[1];
    };
    $this->image = fn (string $name): Media => Media::query()->forceCreate([
        'path' => "{$name}.jpg", 'filename' => "{$name}.jpg", 'original_name' => "{$name}.jpg", 'extension' => 'jpg', 'mime' => 'image/jpeg', 'kind' => MediaKind::Image, 'size' => 1,
        'width' => 800, 'height' => 600, 'alt' => ['hu' => "Kép: {$name}"], 'checksum' => md5($name).md5($name), 'status' => MediaStatus::Ready, 'variants' => [],
    ]);
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a product shows its price, stock, pictures and text without a template', function (): void {
    $first = ($this->image)('elol');
    $product = ($this->product)('Bögre', ['' => ['7990', 2, 'BOGRE-1']], ['vat' => 'normal'], ['kepek' => [$first->id, ($this->image)('hatul')->id], 'rovid_leiras' => "Kézzel <festett>\nbögre", 'leiras' => '<p>Hosszú leírás</p>']);
    $html = (string) $this->get($product->path)->assertOk()->getContent();

    expect($html)->toContain('<h1>Bögre</h1>')->toContain(">10\u{a0}147\u{a0}Ft</span>")->toContain('Már csak 2 db')->toContain("Kézzel &lt;festett&gt;<br />\nbögre")->toContain('<p>Hosszú leírás</p>')
        ->toContain('alt="Kép: elol"')->toContain('b-product-thumbs')->not->toContain('<select')->not->toContain('nettó')
        ->and(substr_count($html, 'Kézzel &lt;festett'))->toBe(1)->and(substr_count($html, '/elol.jpg"'))->toBeGreaterThan(1);

    app(Settings::class)->set(['shop.show_net' => true]);
    $this->get($product->path)->assertSee("nettó 7\u{a0}990\u{a0}Ft");
});

test('the variants can be picked without a script, what is not for sale is nowhere', function (): void {
    $product = ($this->product)('Póló', ['S/Fekete' => ['5000', 0], 'S/Fehér' => ['5000', 10], 'L/Fekete' => ['6000', 10], 'L/Fehér' => ['99999', 5, 'TITOK', null, false], 'XL/Fekete' => [null, 5]]);
    $html = (string) $this->get($product->path)->assertOk()->getContent();

    expect($html)->toContain(">5\u{a0}000\u{a0}Ft – 6\u{a0}000\u{a0}Ft</span>")->toContain("disabled>S / Fekete – 5\u{a0}000\u{a0}Ft (Elfogyott)</option>")->toContain(" selected>S / Fehér – 5\u{a0}000\u{a0}Ft</option>")
        ->toContain('data-options=\'["Méret","Szín"]\'')->not->toContain("99\u{a0}999")->not->toContain('TITOK')->not->toContain('XL');

    // How many there are is not told, only that there are some.
    preg_match("/data-variants='([^']*)'/", $html, $match);
    expect(array_keys(json_decode($match[1], true)[0]))->toBe(['id', 'values', 'price', 'was', 'net', 'stock', 'state', 'image']);
});

test('what is typed as a name cannot break out of the page', function (): void {
    $product = ($this->product)('<script>x</script>', ['S\'"><img src=x>' => ['5000', 1]]);
    $html = (string) $this->get($product->path)->assertOk()->getContent();
    $list = (string) $this->get('/termekek')->assertOk()->getContent();

    expect($html)->not->toContain('<img src=x>')->not->toContain('<script>x')->and($list)->not->toContain('<img src=x>')->not->toContain('<script>x');
    preg_match("/data-variants='([^']*)'/", $html, $match);
    expect(json_decode($match[1], true)[0]['values'])->toBe(['S\'"><img src=x>']);
});

test('a product without a price has nothing to buy', function (): void {
    $product = ($this->product)('Hamarosan', ['' => [null, 5]]);
    $entry = app(EntryService::class)->create(($this->type)('product'), 'Üres', $this->developer);
    $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save();

    foreach ([$product, $entry->fresh()] as $page) {
        $this->get($page->path)->assertOk()->assertDontSee('data-cms-price')->assertDontSee('"Product"', false);
    }
});

test('the list of products can be filtered and sorted', function (): void {
    ($this->product)('Póló', ['S/Fekete' => ['5000', 0], 'L/Fehér' => ['7000', 5]]);
    ($this->product)('Pulóver', ['S/Fehér' => ['12000', 5], 'L/Fekete' => ['12000', 5]]);
    ($this->product)('Bögre', ['' => ['3000', 0]]);
    ($this->product)('Ár nélkül', ['' => [null, 1]]);

    expect(($this->titles)('/termekek'))->toHaveCount(4)
        ->and(($this->titles)('/termekek?rendezes=olcso'))->toBe(['Bögre', 'Póló', 'Pulóver', 'Ár nélkül'])
        ->and(($this->titles)('/termekek?rendezes=draga'))->toBe(['Pulóver', 'Póló', 'Bögre', 'Ár nélkül'])
        ->and(($this->titles)('/termekek?rendezes=nev'))->toBe(['Ár nélkül', 'Bögre', 'Póló', 'Pulóver'])
        ->and(($this->titles)('/termekek?ar_tol=4+000&ar_ig=11000'))->toBe(['Póló'])
        ->and(($this->titles)('/termekek?keszleten=1&rendezes=nev'))->toBe(['Póló', 'Pulóver'])
        ->and(($this->titles)('/termekek?t[meret][]=s&rendezes=nev'))->toBe(['Póló', 'Pulóver'])
        // One variant has to fit all: there is a small shirt and a white one, but no small white one.
        ->and(($this->titles)('/termekek?t[meret][]=s&t[szin][]=feher'))->toBe(['Pulóver'])
        ->and(($this->titles)('/termekek?t[meret][]=s&t[meret][]=l&t[szin][]=fekete&keszleten=1'))->toBe(['Pulóver'])
        ->and(($this->titles)('/termekek?t[meret][]=s&ar_ig=6000&keszleten=1'))->toBe([]);

    $this->get('/termekek?ar_ig=1')->assertSee('Ezekkel a szűrőkkel nincs találat.')->assertSee('Szűrők törlése');
    $this->get('/termekek')->assertSee('name="t[szin][]" value="fekete"', false)->assertDontSee('Szűrők törlése');
});

test('odd filters are ignored, a filtered list is neither stored nor indexed', function (): void {
    ($this->product)('Póló', ['S/Fekete' => ['5000', 5]]);

    foreach (['t=x', 't[meret]=x', 't[meret][][]=x', "t[meret][]='", 't[%27][]=s', 'ar_tol[]=1', 'ar_tol=abc', 'rendezes[]=x', 'rendezes=id;drop', 'keszleten[]=1', 'utm_source=x'] as $query) {
        expect(($this->titles)("/termekek?{$query}"))->toBe(['Póló']);
        $this->get("/termekek?{$query}")->assertDontSee('name="robots"', false);
    }

    $this->get('/termekek?t[meret][]=s')->assertSee('<meta name="robots" content="noindex">', false)->assertSee('<link rel="canonical" href="'.rtrim(config('app.url'), '/').'/termekek">', false)->assertSee(' value="s" checked', false);
    expect(is_file(config()->string('cms.page_cache').'/pages/termekek/index.html'))->toBeFalse();
    $this->get('/termekek')->assertOk();
    expect(is_file(config()->string('cms.page_cache').'/pages/termekek/index.html'))->toBeTrue();
});

test('the pages of a filtered list keep the filter', function (): void {
    foreach (range(1, 13) as $number) {
        ($this->product)("Termék {$number}", ['' => [(string) (1000 + $number), 1]]);
    }

    $html = (string) $this->get('/termekek?rendezes=olcso&ar_tol=1')->assertOk()->getContent();
    expect($html)->toContain('href="/termekek/oldal/2?ar_tol=1&amp;rendezes=olcso"')->and(($this->titles)('/termekek/oldal/2?ar_tol=1&rendezes=olcso'))->toBe(['Termék 13']);
});

test('a category lists its own, with its own choices and the categories inside it', function (): void {
    $category = fn (string $name, ?string $parent = null): Term => Term::query()->forceCreate(['taxonomy' => 'product_category', 'name' => $name, 'slug' => strtolower($name), 'locale' => 'hu', 'parent_id' => $parent, 'translation_group' => strtolower((string) Str::ulid())]);
    $clothes = $category('Ruhak');
    $category('Polok', $clothes->id);
    ($this->product)('Póló', ['S' => ['5000', 5]])->terms()->attach($clothes->id);
    ($this->product)('Cipő', ['42' => ['15000', 5]]);

    expect(($this->titles)('/termekkategoria/ruhak'))->toBe(['Póló']);
    $this->get('/termekkategoria/ruhak')->assertSee('value="s"', false)->assertDontSee('value="42"', false)->assertSee('href="/termekkategoria/polok"', false);
    $this->get('/termekek')->assertSee('value="42"', false)->assertSee('href="/termekkategoria/ruhak"', false)->assertDontSee('href="/termekkategoria/polok"', false);
});

test('drafts give nothing away in the filter', function (): void {
    $draft = ($this->product)('Titkos', ['XXL/Arany' => ['77777', 5]]);
    $draft->forceFill(['status' => EntryStatus::Draft])->save();
    ($this->product)('Póló', ['S/Fekete' => ['5000', 5], 'L/Fekete' => ['6000', 5]]);

    $this->get('/termekek')->assertOk()->assertDontSee('Arany')->assertDontSee('77')->assertDontSee('XXL');
});

test('each language has its own names and way of writing prices', function (): void {
    app(Settings::class)->set(['languages.others' => ['en'], 'shop.currency' => 'EUR']);
    $product = ($this->product)('Póló', ['S/Fekete' => ['1234.5', 5]]);
    $english = app(EntryService::class)->translate($product, 'en', $this->developer);
    $english->forceFill(['title' => 'T-shirt', 'status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save();
    $form = $this->actingAs($this->developer)->get("/admin/content/product/{$english->id}")->inertiaProps('panels')[0]['data']['values'];
    $form['options'][1]['name'] = 'Colour';
    $form['options'][1]['values'][0]['name'] = 'Black';
    $this->putJson("/admin/shop/products/{$english->id}", $form)->assertOk();

    $this->get('/en/termekek/'.$english->fresh()->slug)->assertOk()->assertSee('€1,234.50')->assertSee('S / Black')->assertSee('In stock')->assertDontSee('Fekete');
    $this->get($product->path)->assertSee("1\u{a0}234,50\u{a0}€")->assertSee('S / Fekete')->assertDontSee('Black');
    expect(($this->titles)('/en/termekek?t[colour][]=black'))->toBe(['T-shirt'])->and(($this->titles)('/termekek?t[szin][]=fekete'))->toBe(['Póló']);
});

test('search engines get the price of a product', function (): void {
    $graph = function (Entry $product): array {
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', (string) $this->get($product->path)->getContent(), $match);

        return collect(json_decode($match[1], true)['@graph'])->firstWhere('@type', 'Product');
    };
    $image = ($this->image)('bogre');
    $simple = $graph(($this->product)('Bögre', ['' => ['3000', 0, 'B-1']], fields: ['kepek' => [$image->id]]));
    expect($simple)->toMatchArray(['name' => 'Bögre', 'sku' => 'B-1'])->and($simple['image'][0])->toStartWith('http')
        ->and($simple['offers'])->toMatchArray(['@type' => 'Offer', 'price' => '3000', 'priceCurrency' => 'HUF', 'availability' => 'https://schema.org/OutOfStock']);

    expect($graph(($this->product)('Póló', ['S' => ['5000', 1], 'L' => ['6000', 0]]))['offers'])
        ->toMatchArray(['@type' => 'AggregateOffer', 'lowPrice' => '5000', 'highPrice' => '6000', 'offerCount' => 2, 'availability' => 'https://schema.org/InStock']);
});

test('a template shows the parts of the product, a list template its filter', function (): void {
    $template = function (array $fields, array $blocks): void {
        $entry = app(EntryService::class)->create(($this->type)('type_template'), 'Sablon', $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'fields' => $fields, 'blocks' => $blocks])->save();
    };
    $node = fn (string $id, string $type, array $settings = [], array $children = []): array => ['id' => $id, 'type' => $type, 'settings' => $settings, 'style' => [], 'children' => $children];
    $template(['for_type' => 'product', 'kind' => 'single'], [$node('price1', 'product-price'), $node('buy001', 'product-buy'), $node('text01', 'text', ['text' => ['dynamic' => 'shop.stock']])]);
    $template(['for_type' => 'product', 'kind' => 'archive'], [$node('filt01', 'product-filter'), $node('list01', 'query-loop', ['query' => ['source' => 'current', 'limit' => 1, 'paginate' => true], 'empty' => 'Nincs'], [
        $node('head01', 'heading', ['text' => ['dynamic' => 'title']]), $node('price2', 'product-price'), $node('buy002', 'product-buy'),
    ])]);
    $product = ($this->product)('Póló', ['S' => ['5000', 9], 'L' => ['6000', 9]]);
    ($this->product)('Bögre', ['' => ['3000', 9]]);

    $html = (string) $this->get($product->path)->assertOk()->getContent();
    expect($html)->toContain('<p class="b-product-price e-price1"><span class="b-product-amount"')->toContain('name="variant"')->toContain('>Raktáron<')->toContain('data-cms-product][data-variants]');

    $list = (string) $this->get('/termekek?rendezes=olcso')->assertOk()->getContent();
    expect($list)->toContain('b-product-filter-form')->toContain('>Bögre</h2>')->toContain(">3\u{a0}000\u{a0}Ft</span>")->not->toContain('>Póló</h2>')->toContain('href="/termekek/oldal/2?rendezes=olcso"')->not->toContain('name="variant"');

    // On the canvas with the same data.
    $builder = $this->actingAs($this->developer)->get('/admin/builder/type_template/'.Entry::query()->where('type', 'type_template')->where('fields->kind', 'archive')->value('id'))->assertOk();
    expect($builder->inertiaProps('template')['data']['shop.filter']['kind'])->toBe('module')
        ->and(collect($builder->inertiaProps('typeSources')['product'])->pluck('key'))->toContain('shop.price_box')->not->toContain('shop.buy');
});

test('the list of products asks the database as often for many as for few', function (): void {
    $count = function (): int {
        File::deleteDirectory(config()->string('cms.page_cache'));
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/termekek')->assertOk();

        return count(DB::getQueryLog());
    };
    ($this->product)('Egy', ['S' => ['5000', 9]]);
    $one = $count();

    foreach (range(2, 8) as $number) {
        ($this->product)("Termék {$number}", ['S' => ['5000', 9]]);
    }

    expect($count())->toBe($one);
});

test('the names of the options follow the languages of the site', function (): void {
    ($this->product)('Póló', ['S/Fekete' => ['5000', 5]]);
    expect(DB::table('shop_variant_choices')->distinct()->pluck('locale')->all())->toBe(['hu']);

    app(Settings::class)->set(['languages.others' => ['de']]);
    expect(app(Locales::class)->all())->toBe(['hu', 'de'])->and(DB::table('shop_variant_choices')->where('locale', 'de')->pluck('value_slug')->sort()->values()->all())->toBe(['fekete', 's']);
});

test('the API tells what a visitor sees, not how many there are', function (): void {
    $product = ($this->product)('Póló', ['S' => ['5000', 37], 'L' => ['6000', 0], 'XL' => ['1', 5, 'TITOK', null, false]]);
    $answer = app(EntryPresenter::class)->full($product, ($this->type)('product'));

    expect($answer['product'])->toMatchArray(['currency' => 'HUF', 'options' => ['Méret']])
        ->and(array_map(fn (array $variant): array => [$variant['values'], $variant['price'], $variant['in_stock']], $answer['product']['variants']))->toBe([[['S'], '5000', true], [['L'], '6000', false]])
        ->and(array_keys($answer['product']['variants'][0]))->toBe(['id', 'values', 'sku', 'price', 'in_stock']);
});

test('an option can be chosen by buttons or swatches', function (): void {
    $entry = ($this->product)('Póló', ['M/Kék' => ['1000', 5]]);
    $form = app(ProductForm::class)->data($entry)['values'];
    expect($form['options'][1])->toMatchArray(['look' => 'list'])->and($form['options'][1]['values'][0])->toMatchArray(['color' => null, 'image' => null]);
    $form['options'][1]['look'] = 'swatches';
    $form['options'][1]['values'][0]['color'] = '#1155cc';
    $this->actingAs($this->developer)->putJson("/admin/shop/products/{$entry->id}", $form)->assertOk();
    $html = (string) $this->get($entry->fresh()->path)->getContent();
    expect($html)->toContain('data-looks=\'{"1":{"look":"swatches","values":{"Kék":{"color":"#1155cc","image":null}}}}\'')->toContain('data-options=\'["Méret","Szín"]\'');

    $form['options'][1]['values'][0]['color'] = 'red;background:url(x)';
    $this->putJson("/admin/shop/products/{$entry->id}", $form)->assertJsonValidationErrors('options.1.values.0.color');
    $form['options'][1]['values'][0] = [...$form['options'][1]['values'][0], 'color' => null, 'image' => 'nincs'];
    $this->putJson("/admin/shop/products/{$entry->id}", $form)->assertJsonValidationErrors('options.1.values');
});
