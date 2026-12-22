<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Menus\Menu;
use App\Content\Menus\MenuService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->admin()->create(['name' => 'Kiss Admin']);
    $this->page = fn (string $title): Entry => app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), $title, $this->admin);
    $this->titles = fn (array $query): array => collect($this->actingAs($this->admin)->get('/admin/content/page?'.http_build_query($query))->inertiaProps('entries.data'))->pluck('title')->sort()->values()->all();
});

test('the list filters what is in no menu and what is hidden from search engines', function (): void {
    $about = ($this->page)('Rólunk');
    ($this->page)('Árva oldal');
    $menu = app(MenuService::class)->create('Fő menü', $this->admin);
    app(MenuService::class)->append($menu, $about, null, $this->admin);

    expect(($this->titles)(['show' => 'not_in_menu']))->toBe(['Árva oldal']);

    $this->actingAs($this->admin)->post('/admin/content/page/bulk', ['action' => 'noindex', 'ids' => [$about->id]])->assertRedirect();
    expect($about->fresh()->noindex)->toBeTrue()
        ->and($about->fresh()->seo['noindex'] ?? null)->toBeTrue()
        ->and(($this->titles)(['show' => 'noindex']))->toBe(['Rólunk']);

    $this->actingAs($this->admin)->post('/admin/content/page/bulk', ['action' => 'index', 'ids' => [$about->id]]);
    expect($about->fresh()->noindex)->toBeFalse()->and(($this->titles)(['show' => 'noindex']))->toBe([]);
});

test('the list shows who changed an entry last', function (): void {
    $page = ($this->page)('Kapcsolat');
    $editor = User::factory()->create(['name' => 'Nagy Szerkesztő']);
    app(EntryService::class)->setStatus($page, EntryStatus::Published, $editor);

    $row = collect($this->actingAs($this->admin)->get('/admin/content/page')->inertiaProps('entries.data'))->firstWhere('id', $page->id);
    expect($row['editor'])->toBe('Nagy Szerkesztő');
});

test('the editor puts the entry into a menu, at the end or under an item', function (): void {
    $about = ($this->page)('Rólunk');
    $team = ($this->page)('Csapat');
    $menu = app(MenuService::class)->create('Fő menü', $this->admin);

    $this->actingAs($this->admin)->post("/admin/site/menus/{$menu->id}/entries", ['entry_id' => $about->id])->assertRedirect();
    $parent = $menu->items()->sole();
    $this->actingAs($this->admin)->post("/admin/site/menus/{$menu->id}/entries", ['entry_id' => $team->id, 'parent_id' => $parent->id])->assertRedirect();

    expect($menu->items()->where('entry_id', $team->id)->value('parent_id'))->toBe($parent->id);
    $menus = $this->actingAs($this->admin)->get("/admin/content/page/{$team->id}")->inertiaProps('menus');
    expect($menus[0]['contains'])->toBeTrue()->and($menus[0]['items'][1])->toMatchArray(['label' => 'Csapat', 'depth' => 2]);

    // Without the right to change menus there is neither the panel nor the route.
    $editor = User::factory()->create();
    expect($this->actingAs($editor)->get("/admin/content/page/{$team->id}")->inertiaProps('menus'))->toBeNull();
    $this->actingAs($editor)->post("/admin/site/menus/{$menu->id}/entries", ['entry_id' => $team->id])->assertForbidden();
    expect(Menu::query()->sole()->items()->count())->toBe(2);
});
