<?php

declare(strict_types=1);

use App\Builder\Providers\BuilderServiceProvider;
use App\Content\Embeds\Embeds;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Modules\Modules;
use App\Core\Modules\ModuleState;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use App\Media\Models\MediaStatus;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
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
    expect(app(Modules::class)->providers())->toHaveCount(7)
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

test('only developers manage the modules', function (): void {
    foreach ([User::factory()->admin()->create(), User::factory()->create()] as $user) {
        $this->actingAs($user);
        $this->get('/admin/system/modules')->assertForbidden();
        $this->put('/admin/system/modules/blog', ['enabled' => false])->assertForbidden();
        $this->put('/admin/system/modules/types/referencia', ['enabled' => false])->assertForbidden();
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
