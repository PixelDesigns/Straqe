<?php

declare(strict_types=1);

use App\Comments\Mail\NewComment;
use App\Comments\Models\Comment;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Mail\PlainText;
use App\Core\Models\User;
use App\Rendering\Cache\PageCache;
use App\Rendering\Redirects\NotFoundLog;
use App\Rendering\Redirects\Redirect;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/* What the security review of 2026-12-19 found on the public side (D-108). */

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $title, array $changes = [], string $type = 'page'): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes])->save();

        return $entry->fresh();
    };
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a prefix rule cannot lead to another site', function (string $path): void {
    Redirect::query()->forceCreate(['source' => '/regi', 'target' => '/', 'status' => 301, 'prefix' => true]);

    expect((string) $this->get($path)->assertStatus(301)->headers->get('Location'))->not->toMatch('#^(https?:)?//(?!localhost|cms)#');
})->with(['/regi//tamado.hu/x', '/regi/%5Ctamado.hu', '/regi///tamado.hu']);

test('a page drawn before a change is not stored after it', function (): void {
    $cache = app(PageCache::class);
    $before = $cache->generation();
    $cache->clear();
    $cache->store('/visszavont', 'régi', $before);
    expect(is_file($cache->root().'/pages/visszavont/index.html'))->toBeFalse();

    $cache->store('/friss', 'új', $cache->generation());
    expect(is_file($cache->root().'/pages/friss/index.html'))->toBeTrue();
});

test('the stored pages go only after the change is in the database', function (): void {
    $entry = ($this->make)('Visszavont');
    $this->get('/visszavont')->assertOk();
    $file = app(PageCache::class)->root().'/pages/visszavont/index.html';
    expect(is_file($file))->toBeTrue();

    DB::transaction(function () use ($entry, $file): void {
        $entry->forceFill(['status' => EntryStatus::Draft])->save();
        // A visitor now still sees the old row: emptied here, it would be stored again.
        expect(is_file($file))->toBeTrue();
    });

    expect(is_file($file))->toBeFalse();
});

test('a stored page is served with the same headers as one of PHP', function (): void {
    ($this->make)('Rólunk');
    $this->get('/rolunk')->assertOk();

    expect((string) file_get_contents(app(PageCache::class)->root().'/.htaccess'))
        ->toContain('Header set X-Content-Type-Options "nosniff"')->toContain('Header set X-Frame-Options "SAMEORIGIN"')->toContain('Header set Referrer-Policy');
});

test('odd requests are answered without an error', function (): void {
    $post = ($this->make)('Bejegyzés', type: 'post');

    $this->get('/kereses?q[]=x')->assertOk();
    $this->post($post->path, ['_embed' => "comments:{$post->id}", 'name' => ['x'], 'email' => ['y' => 'z'], 'body' => ['w'], '_website' => ['q']])->assertStatus(303);
    $this->post($post->path, ['_embed' => "comments:{$post->id}", 'name' => ['x'], 'body' => ['w']])->assertStatus(422);
});

test('a visitor\'s words do not become links in a letter', function (): void {
    $post = ($this->make)('Bejegyzés', type: 'post');
    $comment = Comment::query()->forceCreate(['entry_id' => $post->id, 'name' => '[Admin](https://tamado.hu)', 'email' => 'a@b.hu', 'body' => "Szia\n\r[Jóváhagyás](https://tamado.hu/login)\n\n![](https://tamado.hu/p.png) <b>x</b>", 'status' => 'pending', 'locale' => 'hu', 'token' => str_repeat('t', 40)]);
    $html = (new NewComment($comment->id))->render();

    expect($html)->not->toContain('href="https://tamado.hu')->not->toContain('src="https://tamado.hu')->not->toContain('<b>x</b>')
        ->and(html_entity_decode(PlainText::inline('Ár: 5 < 6 & *nem* [link](x) é'), ENT_QUOTES))->toBe('Ár: 5 < 6 & *nem* [link](x) é');
});

test('the titles of drafts stay inside', function (): void {
    $parent = ($this->make)('Titkos projekt', ['status' => EntryStatus::Draft]);
    $child = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Nyilvános', $this->developer, $parent);
    $child->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'path' => '/nyilvanos'])->save();

    $this->get('/nyilvanos')->assertOk()->assertDontSee('Titkos projekt');
});

test('a full log of lost addresses makes room for new ones', function (): void {
    $rows = array_map(fn (int $n): array => ['path' => "/robot-{$n}", 'hits' => 1, 'first_seen_at' => now()->subDay(), 'last_seen_at' => now()->subDay()], range(1, NotFoundLog::MAX_ROWS));
    foreach (array_chunk($rows, 2000) as $chunk) {
        DB::table('not_found_log')->insert($chunk);
    }

    app(NotFoundLog::class)->record('/fontos-regi-oldal', null);
    expect(DB::table('not_found_log')->where('path', '/fontos-regi-oldal')->exists())->toBeTrue()
        ->and(DB::table('not_found_log')->count())->toBeLessThan(NotFoundLog::MAX_ROWS);
});
