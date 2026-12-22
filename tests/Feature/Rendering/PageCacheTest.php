<?php

declare(strict_types=1);

use App\Builder\Models\StyleClass;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Rendering\Cache\PageCache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    $this->root = config()->string('cms.page_cache');
    File::deleteDirectory($this->root);
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $title, array $changes = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), $title, $this->developer);
        $entry->forceFill([
            'status' => EntryStatus::Published,
            'published_at' => now()->subMinute(),
            'blocks' => [['id' => 'body01', 'type' => 'heading', 'settings' => ['text' => $title], 'style' => []]],
            ...$changes,
        ]);
        $entry->save();

        return $entry->fresh();
    };
    $this->stored = fn (string $path): string => $this->root.'/pages'.rtrim($path, '/').'/index.html';
    // What the cache deletes after the answer has gone out.
    $this->settle = fn () => app()->terminate();
});

afterEach(fn () => File::deleteDirectory($this->root));

test('a page is stored as a file the way the visitor got it', function (): void {
    $page = ($this->make)('Rólunk');

    $html = $this->get($page->path)->assertOk()->getContent();

    expect(File::get(($this->stored)($page->path)))->toBe($html)
        ->and(File::get($this->root.'/.htaccess'))->toContain('X-CMS-Cache');
});

test('the home page is stored at the root of the cache', function (): void {
    $home = ($this->make)('Főoldal');
    app(Settings::class)->set(['content.home' => $home->id]);

    $this->get('/')->assertOk();

    expect(File::exists($this->root.'/pages/index.html'))->toBeTrue();
});

test('nothing personal or passing is stored', function (): void {
    $page = ($this->make)('Rólunk');
    $protected = ($this->make)('Ügyfélzóna', ['password' => Hash::make('titok')]);

    $this->get($page->path.'?utm_source=x')->assertOk();
    $this->get('/nincs-ilyen')->assertNotFound();
    $this->get($protected->path)->assertOk();
    $this->actingAs($this->developer)->get("/admin/preview/page/{$page->id}")->assertOk();

    expect(File::exists(($this->stored)($page->path)))->toBeFalse()
        ->and(File::exists(($this->stored)('/nincs-ilyen')))->toBeFalse()
        ->and(File::exists(($this->stored)($protected->path)))->toBeFalse();
});

test('any change empties the whole cache, opening the editor does not', function (Closure $change): void {
    $page = ($this->make)('Rólunk');
    $other = ($this->make)('Kapcsolat');
    $this->get($page->path);
    $this->get($other->path);
    ($this->settle)();

    $change->call($this, $page);
    ($this->settle)();

    expect(File::exists(($this->stored)($page->path)))->toBeFalse()
        ->and(File::exists(($this->stored)($other->path)))->toBeFalse();
})->with([
    'an entry' => [function (Entry $page): void {
        $page->title = 'Rólunk – új';
        $page->save();
    }],
    'a deleted entry' => [fn (Entry $page) => $page->delete()],
    'a setting' => [fn () => app(Settings::class)->set(['site.name' => 'Új név'])],
    'a global class' => [fn () => StyleClass::query()->forceCreate(['name' => 'uj', 'style' => []])],
    'the migrations of an update' => [fn () => Artisan::call('migrate', ['--force' => true])],
]);

test('a lock, the cron and other system bookkeeping keep the cache', function (): void {
    $page = ($this->make)('Rólunk');
    $this->get($page->path);
    ($this->settle)();

    $page->forceFill(['locked_by' => $this->developer->id, 'locked_at' => now()])->save();
    app(Settings::class)->set(['system.cron_last_run' => now()->toIso8601String()]);
    ($this->settle)();

    expect(File::exists(($this->stored)($page->path)))->toBeTrue();
});

test('a large design system goes to a shared file named after its content, a small one into the page', function (): void {
    $class = StyleClass::query()->forceCreate(['name' => 'kiemelt', 'style' => ['base' => ['color' => '#ff0000']]]);
    $page = ($this->make)('Rólunk');

    expect($this->get($page->path)->getContent())->toContain('.c-kiemelt{color:#ff0000}')->not->toContain('rel="stylesheet"');

    // One class may have 20 000 letters of its own CSS.
    foreach (['a', 'b', 'c'] as $name) {
        StyleClass::query()->forceCreate(['name' => "nagy-{$name}", 'style' => [], 'css' => '%root% b{color:#00ff00}'.str_repeat(' ', 15_000).'%root% i{color:#0000ff}']);
    }

    ($this->settle)();
    $html = $this->get($page->path)->getContent();
    preg_match('#<link rel="stylesheet" href="(/cache/assets/site-[0-9a-f]{16}\.css)">#', $html, $match);

    expect($match)->not->toBe([])
        ->and(File::get($this->root.str_replace('/cache', '', $match[1])))->toContain('.c-kiemelt{color:#ff0000}');
});

test('the cache page shows the count and empties it, for whoever sees the system health', function (): void {
    $page = ($this->make)('Rólunk');
    $this->get($page->path);
    ($this->settle)();

    $this->actingAs($this->developer)->get('/admin/system/cache')->assertOk()->assertInertia(fn ($inertia) => $inertia->where('pages', 1));
    $this->actingAs($this->developer)->delete('/admin/system/cache')->assertRedirect();
    ($this->settle)();

    expect(app(PageCache::class)->count())->toBe(0);

    $this->actingAs(User::factory()->role(Role::EDITOR)->create())->get('/admin/system/cache')->assertForbidden();
});

test('a builder page of 200 elements is made well within 300 ms without the cache', function (): void {
    ($this->make)('Fejléc', ['type' => 'header']);
    $sections = [];

    for ($section = 0; $section < 20; $section++) {
        $children = [];

        for ($item = 0; $item < 9; $item++) {
            $children[] = ['id' => "n{$section}x{$item}", 'type' => $item % 2 === 0 ? 'heading' : 'text', 'settings' => ['text' => "Szöveg {$section} {$item}"], 'style' => ['base' => ['color' => '#333'], '@mobile' => ['font-size' => '1rem']]];
        }

        $sections[] = ['id' => "s{$section}x", 'type' => 'section', 'settings' => [], 'style' => ['base' => ['padding-top' => '4rem']], 'children' => [['id' => "c{$section}x", 'type' => 'container', 'settings' => [], 'style' => [], 'children' => $children]]];
    }

    $page = ($this->make)('Nagy oldal', ['blocks' => $sections]);
    $this->get($page->path)->assertOk();
    File::deleteDirectory($this->root);

    $started = microtime(true);
    $this->get($page->path)->assertOk()->assertSee('Szöveg 19 8');

    expect((microtime(true) - $started) * 1000)->toBeLessThan(300);
});

test('a new name of an author empties the cache, another change of theirs does not', function (): void {
    $page = ($this->make)('Rólunk');
    $this->get($page->path)->assertOk();
    $this->developer->forceFill(['last_login_at' => now()])->save();
    ($this->settle)();
    expect(File::exists(($this->stored)($page->path)))->toBeTrue();

    $this->developer->forceFill(['name' => 'Új Név'])->save();
    ($this->settle)();
    expect(File::exists(($this->stored)($page->path)))->toBeFalse();
});
