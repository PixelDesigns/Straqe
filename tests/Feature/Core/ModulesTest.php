<?php

declare(strict_types=1);

use App\Builder\Blocks\BuilderSections;
use App\Builder\Elements\ElementRegistry;
use App\Builder\Providers\BuilderServiceProvider;
use App\Content\Embeds\Embeds;
use App\Content\Entries\EntryService;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaFolders;
use App\Content\Schema\SchemaRepository;
use App\Content\Schema\SchemaValidator;
use App\Core\Models\User;
use App\Core\Modules\Modules;
use App\Core\Modules\ModuleState;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use App\Media\Models\MediaStatus;
use App\Popups\Providers\PopupsServiceProvider;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::delete(config()->string('cms.modules_file'));
    $this->developer = User::factory()->developer()->create();
    $this->actingAs($this->developer);
    $this->titles = fn (): array => collect($this->get('/admin')->inertiaProps('navigation'))
        ->flatMap(fn (array $group): array => array_column($group['items'], 'title'))->all();
});

afterEach(fn () => File::delete(config()->string('cms.modules_file')));

/** A new application, like the next request after switching. */
function freshApplication(): Application
{
    /** @var Application $app */
    $app = require base_path('bootstrap/app.php');
    $app->make(Kernel::class)->bootstrap();

    return $app;
}

test('everything is on until it is switched off', function (): void {
    expect(app(Modules::class)->providers())->toHaveCount(12)
        ->and(array_keys(app(SchemaRepository::class)->get()->types))->toContain('page', 'post', 'referencia');
});

test('a switched-off module is not loaded at all', function (): void {
    app(ModuleState::class)->setModule('blog', false);
    app(ModuleState::class)->setModule('builder', false);

    $app = freshApplication();
    $schema = $app->make(SchemaRepository::class)->get();

    expect($app['router']->has('builder.edit'))->toBeFalse()
        ->and(array_keys($schema->types))->not->toContain('post')
        ->and(array_keys($schema->taxonomies))->not->toContain('category', 'tag')
        ->and($app->getLoadedProviders())->not->toHaveKey(BuilderServiceProvider::class);

    app(ModuleState::class)->setModule('builder', true);
    expect(freshApplication()['router']->has('builder.edit'))->toBeTrue();
});

test('with the forms module off there is nothing to embed and no form route', function (): void {
    app(ModuleState::class)->setModule('forms', false);
    $app = freshApplication();

    expect($app->make(Embeds::class)->kinds())->not->toContain('form')
        ->and($app['router']->has('forms.index'))->toBeFalse();

    app(ModuleState::class)->setModule('forms', true);
    expect(freshApplication()->make(Embeds::class)->kinds())->toContain('form');
});

test('with the API module off neither the endpoints nor the keys page exist', function (): void {
    app(ModuleState::class)->setModule('api', false);
    $app = freshApplication();

    expect($app['router']->has('api.entries'))->toBeFalse()
        ->and($app['router']->has('site.api'))->toBeFalse();

    app(ModuleState::class)->setModule('api', true);
    expect(freshApplication()['router']->has('api.entries'))->toBeTrue();
});

test('switching a content type off hides it, its entries stay', function (): void {
    // The Projects module would step in at the same address.
    app(ModuleState::class)->setType('project', false);
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('referencia'), 'Projekt', $this->developer);

    $this->put('/admin/system/modules/types/referencia', ['enabled' => false])->assertRedirect();

    expect(($this->titles)())->not->toContain('Referenciák')
        // Its taxonomy is used by nothing else.
        ->not->toContain('Iparágak')
        ->and(Entry::query()->whereKey($entry->id)->exists())->toBeTrue();
    $this->get('/admin/content/referencia')->assertNotFound();
    $this->get("/admin/content/referencia/{$entry->id}")->assertNotFound();
    $this->getJson('/admin/content-lookup?types[]=referencia')->assertOk()->assertJsonCount(0, 'entries');

    $this->put('/admin/system/modules/types/referencia', ['enabled' => true])->assertRedirect();
    $this->get("/admin/content/referencia/{$entry->id}")->assertOk();
});

test('the modules page lists modules and the types of the site', function (): void {
    $this->get('/admin/system/modules')->assertOk()->assertInertia(fn ($page) => $page
        ->component('system/Modules')
        ->where('modules.0.key', 'api')
        ->where('modules.1.key', 'blog')
        ->where('modules.1.enabled', true)
        // Pages belong to the system, posts to the blog: neither is listed.
        ->where('types', fn ($types): bool => collect($types)->pluck('key')->sort()->values()->all() === ['referencia', 'szolgaltatas']));

    $this->put('/admin/system/modules/blog', ['enabled' => false])->assertRedirect();
    expect(app(Modules::class)->isEnabled('blog'))->toBeFalse()
        ->and(DB::table('activity_log')->where('action', 'module.disabled')->exists())->toBeTrue();

    $this->put('/admin/system/modules/nincs', ['enabled' => false])->assertNotFound();
    $this->put('/admin/system/modules/types/page', ['enabled' => false])->assertNotFound();
});

test('switching off takes the modules built on it along, switching on brings what it needs', function (): void {
    config(['modules' => [
        'shop' => ['provider' => 'X', 'requires' => []],
        'invoices' => ['provider' => 'Y', 'requires' => ['shop']],
    ]]);
    $modules = app(Modules::class);

    $modules->set('shop', false, $this->developer);
    expect($modules->isEnabled('invoices'))->toBeFalse();

    $modules->set('invoices', true, $this->developer);
    expect($modules->isEnabled('shop'))->toBeTrue()->and($modules->isEnabled('invoices'))->toBeTrue();
});

test('the dashboard offers what is off, and switches it on', function (): void {
    $offers = fn (): array => array_column($this->get('/admin')->inertiaProps('offers'), 'key');
    // The box of the popups stays while they are on, to switch them off there too.
    expect($offers())->toBe(['popups'])->and($this->get('/admin')->inertiaProps('offers.0.enabled'))->toBeTrue();
    $this->put('/admin/system/modules/popups', ['enabled' => false])->assertRedirect();
    expect($offers())->toBe(['popups'])->and($this->get('/admin')->inertiaProps('offers.0.enabled'))->toBeFalse();
    $this->put('/admin/system/modules/popups', ['enabled' => true])->assertRedirect();
    $this->delete('/admin/system/modules/popups/offer')->assertRedirect();
    expect($offers())->toBe([]);

    app(ModuleState::class)->setModule('blog', false);
    app(ModuleState::class)->setModule('comments', false);
    app(ModuleState::class)->setModule('languages', false);
    expect($offers())->toBe(['languages', 'comments', 'blog'])
        ->and($this->get('/admin')->inertiaProps('offers.1'))->toMatchArray(['name' => 'Hozzászólások', 'icon' => 'message', 'requires' => ['Blog']]);

    // Comments bring the blog they need.
    $this->put('/admin/system/modules/comments', ['enabled' => true])->assertRedirect();
    expect($offers())->toBe(['languages']);

    // Waved away: not offered again, but still on the Modules page.
    $this->delete('/admin/system/modules/languages/offer')->assertRedirect();
    expect($offers())->toBe([])
        ->and(app(Modules::class)->isEnabled('languages'))->toBeFalse()
        ->and(array_column($this->get('/admin/system/modules')->inertiaProps('modules'), 'key'))->toContain('languages');

    $this->delete('/admin/system/modules/nothing/offer')->assertNotFound();
});

test('a new site begins without languages and comments, a running one keeps them', function (): void {
    expect(app(Modules::class)->isEnabled('languages'))->toBeTrue()->and(app(Modules::class)->isEnabled('comments'))->toBeTrue();

    app(Modules::class)->startNewSite();

    expect(app(Modules::class)->isEnabled('languages'))->toBeFalse()
        ->and(app(Modules::class)->isEnabled('comments'))->toBeFalse()
        ->and(app(Modules::class)->isEnabled('blog'))->toBeTrue()
        ->and(app(Modules::class)->isEnabled('forms'))->toBeTrue();
});

test('whichever module is off, the definitions of the others stay flawless', function (string $module): void {
    app(ModuleState::class)->setModule($module, false);

    expect(freshApplication()->make(SchemaRepository::class)->get()->problems)->toBe([]);
})->with(['api', 'blog', 'comments', 'forms', 'languages', 'popups', 'projects', 'services', 'shop']);

test('a new site, with everything that starts off switched off, has flawless definitions', function (): void {
    foreach (['shop', 'languages', 'comments', 'projects', 'services', 'blog'] as $module) {
        app(ModuleState::class)->setModule($module, false);
    }

    $schema = freshApplication()->make(SchemaRepository::class)->get();

    expect($schema->problems)->toBe([])
        ->and(collect($schema->type('popup')?->fields)->firstWhere('key', 'pages')?->strings('to'))->toBe(['page']);

    // And with the popups off too, as a new site has them.
    app(ModuleState::class)->setModule('popups', false);
    $schema = freshApplication()->make(SchemaRepository::class)->get();

    expect($schema->problems)->toBe([])->and($schema->type('popup'))->toBeNull();
});

test('popups are a module of their own: switched off none shows and their type is gone, what was made stays', function (): void {
    $popup = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('popup'), 'Akció', $this->developer);
    $popup->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'blocks' => [['id' => 'ptx001', 'type' => 'text', 'settings' => ['text' => 'Ablak'], 'children' => []]]])->save();
    $shown = fn (BuilderSections $sections): int => count($sections->popupsFor('page', true, fn (string $moment): string => $moment));

    $this->get('/admin/content/popup')->assertOk();
    expect($shown(app(BuilderSections::class)))->toBe(1)
        // It needs the builder, and a new site starts without it.
        ->and(config('modules.popups'))->toMatchArray(['requires' => ['builder'], 'starts_off' => true]);

    // Without its content type nothing is drawn, though the popup is still stored.
    $folders = new SchemaFolders;
    $folders->add(app_path('Builder/Definitions'));
    $without = new SchemaRepository(Cache::store('array'), app(SchemaValidator::class), storage_path('framework/testing/no-site'), $folders);
    $sections = new BuilderSections(app(ElementRegistry::class), app(Locales::class), $without);

    expect($without->get()->type('popup'))->toBeNull()->and($without->get()->type('page'))->not->toBeNull()
        ->and($shown($sections))->toBe(0)
        ->and(Entry::query()->whereKey($popup->id)->exists())->toBeTrue();

    // Switched off, the module is not loaded and its type is gone; switched on, it is back.
    app(ModuleState::class)->setModule('popups', false);
    $off = freshApplication();

    expect($off->make(SchemaRepository::class)->get()->type('popup'))->toBeNull()
        ->and($off->getLoadedProviders())->not->toHaveKey(PopupsServiceProvider::class);

    app(ModuleState::class)->setModule('popups', true);
    expect(freshApplication()->make(SchemaRepository::class)->get()->type('popup'))->not->toBeNull();
});

test('projects and services are modules, but the types of the site go first', function (): void {
    $types = fn (Application $app): array => array_keys($app->make(SchemaRepository::class)->get()->types);
    $offers = fn (): array => array_values(array_diff(array_column($this->get('/admin')->inertiaProps('offers'), 'key'), ['popups']));

    // site.example has its own at both addresses: no second one, and nothing to offer.
    expect($types(app()))->toContain('referencia', 'szolgaltatas')->not->toContain('project', 'service');
    app(ModuleState::class)->setModule('projects', false);
    app(ModuleState::class)->setModule('services', false);
    expect($offers())->toBe([]);

    // Without them the modules are offered, and bring theirs.
    app(Modules::class)->setType('referencia', false, $this->developer);
    app(Modules::class)->setType('szolgaltatas', false, $this->developer);
    expect($offers())->toBe(['projects', 'services']);

    app(ModuleState::class)->setModule('projects', true);
    app(ModuleState::class)->setModule('services', true);
    $schema = freshApplication()->make(SchemaRepository::class)->get();
    expect(array_keys($schema->types))->toContain('project', 'service')
        ->and(array_keys($schema->taxonomies))->toContain('industry')->not->toContain('iparag')
        ->and($schema->problems)->toBe([]);
});

test('only developers manage the modules', function (): void {
    foreach ([User::factory()->admin()->create(), User::factory()->create()] as $user) {
        $this->actingAs($user);
        $this->get('/admin/system/modules')->assertForbidden();
        $this->put('/admin/system/modules/blog', ['enabled' => false])->assertForbidden();
        $this->put('/admin/system/modules/types/referencia', ['enabled' => false])->assertForbidden();
        $this->delete('/admin/system/modules/blog/offer')->assertForbidden();
    }

    expect(app(Modules::class)->isEnabled('blog'))->toBeTrue();
});

test('files in the elements of a page stay protected even with the builder off', function (): void {
    $image = Media::query()->forceCreate([
        'path' => '2026/12/a.jpg', 'filename' => 'a.jpg', 'original_name' => 'a.jpg', 'extension' => 'jpg', 'mime' => 'image/jpeg',
        'kind' => MediaKind::Image, 'size' => 1, 'checksum' => str_repeat('b', 64), 'status' => MediaStatus::Ready, 'variants' => [],
    ]);
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Oldal', $this->developer);
    $page->blocks = [['id' => 'img001', 'type' => 'image', 'settings' => ['image' => $image->id], 'style' => []]];
    $page->save();

    // Saved in the field editor, which knows nothing of the elements.
    $this->put("/admin/content/page/{$page->id}", [
        'title' => 'Oldal', 'slug' => 'oldal', 'parent_id' => null, 'status' => 'draft', 'published_at' => null, 'terms' => [], 'fields' => [],
    ])->assertSessionHasNoErrors();

    expect(DB::table('media_usages')->where('media_id', $image->id)->value('field_key'))->toBe('blocks');
});
