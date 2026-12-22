<?php

declare(strict_types=1);

use App\Builder\Blocks\BuilderSections;
use App\Builder\Design\DesignSystem;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Shop\Products\ProductService;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('product'), 'Bögre', $this->developer);
    $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save();
    app(ProductService::class)->save($entry, ['kind' => 'physical', 'vat' => 'normal', 'track_stock' => false, 'options' => [],
        'variants' => [['id' => null, 'values' => [], 'sku' => null, 'price' => '1000', 'stock' => 0, 'stock_before' => 0, 'weight' => null, 'media' => null, 'enabled' => true]]], $this->developer);
    $this->variant = ProductService::of($entry)->variants->sole();
    $this->cookies = [];
    $this->visit = function (string $method, string $uri, array $data = []): TestResponse {
        $response = $this->call($method, $uri, $data, $this->cookies);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    };
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a page of the shop takes its builder template, with the texts it changes', function (): void {
    ($this->visit)('GET', '/kosar')->assertOk()->assertSee('A kosarad még üres.')->assertDontSee('Nálunk minden');

    // Made the first time, opened again after.
    $this->actingAs($this->developer)->get('/admin/module-pages/shop-page/cart')->assertRedirect();
    $template = Entry::query()->where('type', BuilderSections::MODULE_TEMPLATE)->sole();
    $this->get('/admin/module-pages/shop-page/cart')->assertRedirect("/admin/builder/module_template/{$template->id}");
    expect(Entry::query()->where('type', BuilderSections::MODULE_TEMPLATE)->count())->toBe(1)->and($template->title)->toBe('Kosár');
    $this->get('/admin/module-pages/shop-page/nincs')->assertNotFound();

    // Another page gets one of its own, which embeds that page (and so is not taken for the cart).
    $this->get('/admin/module-pages/shop-page/checkout')->assertRedirect();
    $checkout = Entry::query()->where('type', BuilderSections::MODULE_TEMPLATE)->where('title', 'Pénztár (adatok)')->sole();
    expect($checkout->blocks[0]['children'][0]['settings'])->toBe(['page' => 'checkout'])
        ->and(app(BuilderSections::class)->moduleTemplateFor('shop-page:cart', publishedOnly: false)?->id)->toBe($template->id)
        ->and(app(BuilderSections::class)->moduleTemplateFor('shop-page:checkout', publishedOnly: false)?->id)->toBe($checkout->id);

    // The canvas shows it from sample data.
    $this->get("/admin/builder/module_template/{$template->id}")->assertOk()->assertInertia(fn ($page) => $page
        ->where('embeds.shop-page.0.id', 'cart')
        ->where('embeds.shop-page.0.html', fn (string $html): bool => str_contains($html, 'Minta termék') && str_contains($html, 'b-button')));

    // A draft is not used yet.
    $section = $template->blocks[0];
    $section['children'] = [
        ['id' => 'head01', 'type' => 'heading', 'settings' => ['text' => 'Nálunk minden biztonságos'], 'style' => []],
        ['id' => 'shop01', 'type' => 'shop-page', 'settings' => ['page' => 'cart', 'message' => 'Még semmi <b>sincs</b> itt', 'button' => 'Fizetek'], 'style' => []],
    ];
    app(EntryService::class)->saveBlocks($template, [$section], $this->developer);
    ($this->visit)('GET', '/kosar')->assertDontSee('Nálunk minden');

    $template->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subMinute()])->save();
    ($this->visit)('GET', '/kosar')->assertOk()->assertSee('Nálunk minden biztonságos')->assertSee('Még semmi &lt;b&gt;sincs&lt;/b&gt; itt', false)->assertDontSee('A kosarad még üres.');
    ($this->visit)('POST', '/kosar', ['variant' => $this->variant->id]);
    ($this->visit)('GET', '/kosar')->assertSee('Bögre')->assertSee('>Fizetek</button>', false)->assertSee('class="b-shop-page', false);

    // Another page of the shop keeps its own look.
    ($this->visit)('GET', '/fiok/belepes')->assertOk()->assertDontSee('Nálunk minden');
});

test('the element shows nothing outside its own page', function (): void {
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Rólunk', $this->developer);
    app(EntryService::class)->saveBlocks($page, [['id' => 'shop01', 'type' => 'shop-page', 'settings' => ['page' => 'cart'], 'style' => []]], $this->developer);
    $page->refresh()->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subMinute()])->save();

    $this->get('/'.$page->refresh()->path)->assertOk()->assertDontSee('Minta termék')->assertDontSee('shop-lines');
});

test('the pages of the shop are listed, the templates are for the developers', function (): void {
    $this->actingAs($this->developer)->get('/admin/shop/pages')->assertOk()->assertInertia(fn ($page) => $page
        ->component('shop/Pages')->where('pages.0.id', 'cart')->where('pages.0.url', '/kosar')->where('pages.0.edit', '/admin/module-pages/shop-page/cart')->where('pages.3.url', null));

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get('/admin/shop/pages')->assertOk()->assertInertia(fn ($page) => $page->where('pages.0.edit', null));
    $this->get('/admin/module-pages/shop-page/cart')->assertForbidden();

    $role = Role::query()->forceCreate(['key' => 'rendelesek', 'name' => 'Rendelések', 'capabilities' => ['shop.orders']]);
    $this->actingAs(User::factory()->create(['role_id' => $role->id]))->get('/admin/shop/pages')->assertForbidden();
});

test('the buttons and fields of the shop follow the element styles of the Design page', function (): void {
    ($this->visit)('POST', '/kosar', ['variant' => $this->variant->id]);
    ($this->visit)('GET', '/kosar')->assertSee('class="b-button" type="submit" name="checkout"', false);
    ($this->visit)('GET', '/fiok/belepes')->assertSee('<input class="b-form-input" type="email"', false)->assertSee('<span class="b-form-label">', false);

    $this->actingAs($this->developer)->put('/admin/design', ['design' => [...app(DesignSystem::class)->get(), 'elements' => [
        'button' => ['base' => ['background-color' => '#116dff']],
        'form-input' => ['base' => ['border-radius' => '999px']],
    ]]])->assertSessionHasNoErrors();

    expect(app(DesignSystem::class)->css())->toContain('.b-button{background-color:#116dff}')->toContain('.b-form-input{border-radius:999px}');
    // The shop's own look is weak, so these win.
    expect((string) file_get_contents(resource_path('shop/checkout.css')))->toContain(':where(.shop button, .shop .shop-button)');
});
