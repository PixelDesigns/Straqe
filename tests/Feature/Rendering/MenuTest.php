<?php

declare(strict_types=1);

use App\Builder\Templates\MenuMarkup;
use App\Content\Entries\EntryService;
use App\Content\Menus\Menu;
use App\Content\Menus\MenuItem;
use App\Content\Menus\MenuService;
use App\Content\Menus\MenuTree;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Rendering\Cache\PageCache;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $type, string $title, array $changes = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes]);
        $entry->save();

        return $entry->fresh();
    };
    $this->menu = fn (string $name = 'Fő menü'): Menu => app(MenuService::class)->create($name, $this->developer);
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a menu is saved as a tree and shown with addresses, hiding what a visitor cannot see', function (): void {
    $about = ($this->make)('page', 'Rólunk');
    $team = ($this->make)('page', 'Csapat', ['parent_id' => $about->id]);
    $draft = ($this->make)('page', 'Készülő', ['status' => EntryStatus::Draft]);
    $home = ($this->make)('page', 'Főoldal');
    app(Settings::class)->set(['content.home' => $home->id]);
    $menu = ($this->menu)();

    app(MenuService::class)->save($menu, [
        ['kind' => 'entry', 'entry_id' => $home->id],
        ['kind' => 'entry', 'entry_id' => $about->id, 'label' => 'Kik vagyunk', 'children' => [
            ['kind' => 'entry', 'entry_id' => $team->id],
            ['kind' => 'entry', 'entry_id' => $draft->id],
        ]],
        ['kind' => 'archive', 'type_key' => 'post'],
        ['kind' => 'url', 'url' => 'https://pelda.hu', 'label' => 'Partner', 'new_tab' => true],
        ['kind' => 'label', 'label' => 'Továbbiak', 'css_class' => 'kiemelt'],
    ], $this->developer);

    $tree = app(MenuTree::class)->resolve($menu->id);

    expect(MenuItem::query()->count())->toBe(7)
        ->and(array_column($tree['items'], 'label'))->toBe(['Főoldal', 'Kik vagyunk', 'Bejegyzések', 'Partner', 'Továbbiak'])
        ->and(array_column($tree['items'], 'url'))->toBe(['/', $about->path, '/blog', 'https://pelda.hu', null])
        ->and(array_column($tree['items'][1]['children'], 'label'))->toBe(['Csapat'])
        ->and($tree['items'][3]['new_tab'])->toBeTrue()
        ->and($tree['items'][4]['class'])->toBe('kiemelt');
});

test('a menu refuses unsafe addresses, missing targets and a fourth level', function (array $tree): void {
    expect(fn () => app(MenuService::class)->save(($this->menu)(), $tree, $this->developer))->toThrow(ValidationException::class);
})->with([
    'javascript address' => [[['kind' => 'url', 'url' => 'javascript:alert(1)', 'label' => 'X']]],
    'link without label' => [[['kind' => 'url', 'url' => '/x']]],
    'missing entry' => [[['kind' => 'entry', 'entry_id' => '01jf0000000000000000000000']]],
    'unknown kind' => [[['kind' => 'php', 'label' => 'X']]],
    'four levels' => [[['kind' => 'label', 'label' => '1', 'children' => [['kind' => 'label', 'label' => '2', 'children' => [['kind' => 'label', 'label' => '3', 'children' => [['kind' => 'label', 'label' => '4']]]]]]]]],
]);

test('the menu element shows the menu on the public page, marking the current page', function (): void {
    $about = ($this->make)('page', 'Rólunk');
    $contact = ($this->make)('page', 'Kapcsolat');
    $menu = ($this->menu)();
    app(MenuService::class)->save($menu, [
        ['kind' => 'entry', 'entry_id' => $about->id, 'children' => [['kind' => 'entry', 'entry_id' => $contact->id]]],
    ], $this->developer);
    ($this->make)('header', 'Fejléc', ['blocks' => [['id' => 'nav001', 'type' => 'menu', 'settings' => ['menu' => $menu->id], 'style' => []]]]);
    $contact->forceFill(['blocks' => [['id' => 'body01', 'type' => 'heading', 'settings' => ['text' => 'Írj nekünk'], 'style' => []]]])->save();

    $html = $this->get($contact->path)->assertOk()->getContent();

    expect($html)->toContain('<nav class="b-menu e-nav001" aria-label="Főmenü" data-direction="horizontal" data-collapse="mobile_landscape" data-dropdown="list" data-mobile="dropdown">')
        ->toContain('<li class="b-menu-item has-children is-current-parent"><a class="b-menu-link" href="'.$about->path.'">Rólunk</a>')
        ->toContain('<a class="b-menu-link" href="'.$contact->path.'" aria-current="page">Kapcsolat</a>');
});

test('a label over a submenu can take the focus, a lone label cannot', function (): void {
    $menu = ($this->menu)();
    app(MenuService::class)->save($menu, [
        ['kind' => 'label', 'label' => 'Csoport', 'children' => [['kind' => 'url', 'url' => '/a', 'label' => 'A']]],
        ['kind' => 'label', 'label' => 'Magában'],
    ], $this->developer);

    $html = app(MenuMarkup::class)->forTree([['id' => 'nav001', 'type' => 'menu', 'settings' => ['menu' => $menu->id]]], '/');

    expect($html[$menu->id])->toContain('<button class="b-menu-link" type="button">Csoport</button>')
        ->toContain('<span class="b-menu-link">Magában</span>');
});

test('saving or deleting a menu empties the page cache', function (): void {
    $menu = ($this->menu)();
    $cache = app(PageCache::class);
    $cache->store('/rolunk', '<p>régi</p>');
    app(MenuService::class)->save($menu, [['kind' => 'label', 'label' => 'Új']], $this->developer);
    expect($cache->count())->toBe(0);

    $cache->store('/rolunk', '<p>régi</p>');
    app(MenuService::class)->delete($menu, $this->developer);
    expect($cache->count())->toBe(0);
});

test('menus are managed by admins; editors get 403', function (): void {
    $menu = ($this->menu)();
    $editor = User::factory()->role(Role::EDITOR)->create();

    $this->actingAs($editor)->get('/admin/site/menus')->assertForbidden();
    $this->actingAs($editor)->put("/admin/site/menus/{$menu->id}", ['name' => 'X', 'items' => []])->assertForbidden();
    $this->actingAs($editor)->delete("/admin/site/menus/{$menu->id}")->assertForbidden();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get('/admin/site/menus')->assertOk();
    $this->actingAs($admin)->put("/admin/site/menus/{$menu->id}", ['name' => 'Lábléc', 'items' => [['kind' => 'url', 'url' => '/adatvedelem', 'label' => 'Adatvédelem']]])
        ->assertSessionHasNoErrors();

    expect($menu->fresh()->name)->toBe('Lábléc')->and(MenuItem::query()->value('url'))->toBe('/adatvedelem');
});
