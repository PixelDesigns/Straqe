<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\System\MaintenanceRan;
use App\Rendering\Redirects\NotFoundLog;
use App\Rendering\Redirects\Redirect;
use App\Rendering\Redirects\RedirectCsv;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $title, array $changes = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes]);
        $entry->save();

        return $entry->fresh();
    };
    $this->rule = fn (string $source, string $target, int $status = 301, bool $prefix = false): Redirect => Redirect::query()->forceCreate(['source' => $source, 'target' => $target, 'status' => $status, 'prefix' => $prefix]);
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a rule leads its address away, even from a page that still exists, the visitor\'s query going along', function (): void {
    ($this->make)('Régi ajánlat');
    $rule = ($this->rule)('/regi-ajanlat', '/ajanlat');
    ($this->rule)('/akcio', 'https://bolt.pelda.hu/akcio', 302);

    $this->get('/regi-ajanlat?utm_source=fb')->assertStatus(301)->assertRedirect('/ajanlat?utm_source=fb');
    $this->get('/akcio')->assertStatus(302)->assertRedirect('https://bolt.pelda.hu/akcio');

    expect($rule->fresh()->hits)->toBe(1)->and($rule->fresh()->last_hit_at)->not->toBeNull();
});

test('a prefix rule leads everything below it, the longest one wins', function (): void {
    ($this->rule)('/regi-blog', '/blog', prefix: true);
    ($this->rule)('/regi-blog/archiv', '/archivum', prefix: true);

    $this->get('/regi-blog/elso-bejegyzes')->assertRedirect('/blog/elso-bejegyzes');
    $this->get('/regi-blog')->assertRedirect('/blog');
    $this->get('/regi-blog/archiv/2019')->assertRedirect('/archivum/2019');
    $this->get('/regi-blogger')->assertNotFound();
});

test('an entry\'s old address leads to its current one', function (): void {
    $page = ($this->make)('Rólunk');
    $old = $page->path;
    $this->actingAs($this->developer)->put("/admin/content/page/{$page->id}", [
        'title' => 'Rólunk', 'slug' => 'csapatunk', 'parent_id' => null, 'status' => 'published', 'published_at' => null, 'terms' => [], 'fields' => [],
    ])->assertSessionHasNoErrors();

    $this->get($old)->assertStatus(301)->assertRedirect('/csapatunk');
});

test('an unknown address is logged, a redirect made of it takes it off the log', function (): void {
    $this->get('/elveszett-oldal', ['referer' => 'https://google.hu/'])->assertNotFound();
    $this->get('/elveszett-oldal')->assertNotFound();

    $row = DB::table('not_found_log')->where('path', '/elveszett-oldal')->first();
    expect($row->hits)->toBe(2)->and($row->referer)->toBe('https://google.hu/');

    $this->actingAs($this->developer)->post('/admin/site/redirects', ['source' => 'elveszett-oldal/', 'target' => '/megtalalt', 'status' => 301])->assertSessionHasNoErrors();

    expect(Redirect::query()->sole()->source)->toBe('/elveszett-oldal')
        ->and(DB::table('not_found_log')->count())->toBe(0);
    $this->get('/elveszett-oldal')->assertRedirect('/megtalalt');
});

test('missing pictures, styles and scripts are not logged', function (): void {
    $this->get('/favicon.ico')->assertNotFound();
    $this->get('/regi/kep.jpg')->assertNotFound();
    $this->get('/regi-oldal.html')->assertNotFound();

    expect(DB::table('not_found_log')->pluck('path')->all())->toBe(['/regi-oldal.html']);
});

test('the 404 log keeps 90 days and at most so many addresses', function (): void {
    DB::table('not_found_log')->insert(['path' => '/regi', 'hits' => 1, 'first_seen_at' => now()->subDays(100), 'last_seen_at' => now()->subDays(91)]);
    DB::table('not_found_log')->insert(['path' => '/friss', 'hits' => 1, 'first_seen_at' => now(), 'last_seen_at' => now()]);

    event(new MaintenanceRan);

    expect(DB::table('not_found_log')->pluck('path')->all())->toBe(['/friss']);
    expect(NotFoundLog::MAX_ROWS)->toBe(10_000);
});

test('a rule is checked on save: plain addresses, no loop, no duplicate', function (array $input, string $error): void {
    ($this->rule)('/foglalt', '/valami');

    $this->actingAs($this->developer)->post('/admin/site/redirects', [...['source' => '/a', 'target' => '/b', 'status' => 301], ...$input])->assertSessionHasErrors($error);
})->with([
    'same address' => [['source' => '/a', 'target' => '/a'], 'target'],
    'duplicate' => [['source' => '/foglalt'], 'source'],
    'the home page' => [['source' => '/'], 'source'],
    'javascript' => [['target' => 'javascript:alert(1)'], 'target'],
    'odd status' => [['status' => 307], 'status'],
]);

test('a new rule empties the cache, a stored page cannot hide it', function (): void {
    $page = ($this->make)('Régi ajánlat');
    $this->get($page->path)->assertOk();
    app()->terminate();

    expect(File::exists(config()->string('cms.page_cache').'/pages'.$page->path.'/index.html'))->toBeTrue();

    ($this->rule)($page->path, '/ajanlat');
    app()->terminate();

    expect(File::exists(config()->string('cms.page_cache').'/pages'.$page->path.'/index.html'))->toBeFalse();
});

test('administrators manage the redirects, editors cannot', function (): void {
    $rule = ($this->rule)('/a', '/b');

    $this->actingAs(User::factory()->admin()->create())->get('/admin/site/redirects')->assertOk()
        ->assertInertia(fn ($inertia) => $inertia->where('rules.0.source', '/a'));

    $editor = User::factory()->role(Role::EDITOR)->create();
    $this->actingAs($editor)->get('/admin/site/redirects')->assertForbidden();
    $this->actingAs($editor)->delete("/admin/site/redirects/{$rule->id}")->assertForbidden();
    $this->actingAs($editor)->delete('/admin/site/not-found')->assertForbidden();
});

test('a list saved by a Hungarian Excel can be imported, a binary file cannot', function (): void {
    $text = "Régi cím;Új cím\n/őszi-ajánlat;/ajanlat\n";

    expect(RedirectCsv::rows((string) iconv('UTF-8', 'CP1250', $text)))->toEqual(RedirectCsv::rows($text))->not->toBeNull()
        ->and(RedirectCsv::rows("PK\x03\x04\x00\x00"))->toBeNull();
});
