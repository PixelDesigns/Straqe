<?php

declare(strict_types=1);

use App\Builder\Templates\QueryRunner;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Content\Terms\TermService;
use App\Core\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $type, string $title, array $changes = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes]);
        $entry->save();

        return $entry->fresh();
    };
    $this->loop = fn (array $query, string $empty = ''): array => [
        'id' => 'loop01', 'type' => 'query-loop', 'settings' => ['query' => $query, 'empty' => $empty], 'style' => [],
        'children' => [['id' => 'item01', 'type' => 'heading', 'settings' => ['text' => ['dynamic' => 'title']], 'style' => []]],
    ];
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a list shows the published entries of its type in its order, as many as asked', function (): void {
    ($this->make)('referencia', 'Bábel Kft.', ['published_at' => now()->subDays(3)]);
    ($this->make)('referencia', 'Alma Bt.', ['published_at' => now()->subDays(2)]);
    ($this->make)('referencia', 'Cékla Zrt.', ['published_at' => now()->subDay()]);
    ($this->make)('referencia', 'Piszkozat', ['status' => EntryStatus::Draft]);
    ($this->make)('referencia', 'Jelszavas', ['password' => Hash::make('titok')]);
    ($this->make)('post', 'Hír');
    $titles = fn (array $query): array => array_map(fn (array $item): string => $item['title']['value'], app(QueryRunner::class)->run([($this->loop)($query)])['loop01']['items']);

    expect($titles(['source' => 'referencia', 'order' => 'newest', 'limit' => 10]))->toBe(['Cékla Zrt.', 'Alma Bt.', 'Bábel Kft.'])
        ->and($titles(['source' => 'referencia', 'order' => 'title', 'limit' => 2]))->toBe(['Alma Bt.', 'Bábel Kft.'])
        ->and($titles(['source' => 'header', 'order' => 'title', 'limit' => 2]))->toBe([])
        ->and($titles(['source' => 'current', 'order' => 'title', 'limit' => 2]))->toBe([]);
});

test('a page shows its list with each entry\'s data, or the note when there is none', function (): void {
    ($this->make)('referencia', 'Pék Kft.');
    $page = ($this->make)('page', 'Munkáink', ['blocks' => [($this->loop)(['source' => 'referencia', 'order' => 'newest', 'limit' => 5])]]);
    $empty = ($this->make)('page', 'Hírek', ['blocks' => [($this->loop)(['source' => 'post', 'order' => 'newest', 'limit' => 5], 'Még nincs hír')]]);

    $this->get($page->path)->assertOk()->assertSee('<h2 class="b-heading e-item01">Pék Kft.</h2>', false);
    $this->get($empty->path)->assertOk()->assertSee('<p class="b-query-empty">Még nincs hír</p>', false);
});

test('the archive of a type lists its entries ten a page, and is stored', function (): void {
    foreach (range(1, 12) as $number) {
        ($this->make)('referencia', sprintf('Munka %02d', $number), ['published_at' => now()->subMinutes(100 - $number)]);
    }

    $this->get('/referenciak')->assertOk()
        ->assertSee('<h1>Referenciák</h1>', false)
        ->assertSee('Munka 12')->assertDontSee('Munka 02')
        ->assertSee('<a href="/referenciak/oldal/2">2</a>', false);
    $this->get('/referenciak/oldal/2')->assertOk()->assertSee('Munka 01')->assertDontSee('Munka 12');
    $this->get('/referenciak/oldal/1')->assertRedirect('/referenciak')->assertStatus(301);
    $this->get('/referenciak/oldal/9')->assertNotFound();

    expect(File::exists(config()->string('cms.page_cache').'/pages/referenciak/oldal/2/index.html'))->toBeTrue();
});

test('a term lists the entries that have it', function (): void {
    $term = app(TermService::class)->save(null, app(SchemaRepository::class)->get()->taxonomy('iparag'), 'Építőipar', 'epitoipar', null, 'Házak és hidak', []);
    ($this->make)('referencia', 'Híd Kft.')->terms()->attach($term->id);
    ($this->make)('referencia', 'Pék Kft.');

    $this->get('/iparag/epitoipar')->assertOk()
        ->assertSee('<h1>Építőipar</h1>', false)
        ->assertSee('Házak és hidak')
        ->assertSee('Híd Kft.')->assertDontSee('Pék Kft.');
    $this->get('/iparag/nincs-ilyen')->assertNotFound();
});

test('an archive with a list template draws it, the list paged by the page\'s own entries', function (): void {
    foreach (range(1, 3) as $number) {
        ($this->make)('referencia', "Munka {$number}", ['published_at' => now()->subMinutes(10 - $number)]);
    }

    ($this->make)('type_template', 'Referenciák listája', [
        'fields' => ['kind' => 'archive', 'for_type' => 'referencia'],
        'blocks' => [
            ['id' => 'ttl001', 'type' => 'heading', 'settings' => ['text' => ['dynamic' => 'title']], 'style' => []],
            ($this->loop)(['source' => 'current', 'order' => 'newest', 'limit' => 2, 'paginate' => true]),
        ],
    ]);

    $this->get('/referenciak')->assertOk()
        ->assertSee('<h2 class="b-heading e-ttl001">Referenciák</h2>', false)
        ->assertSee('Munka 3')->assertSee('Munka 2')->assertDontSee('Munka 1<', false)
        ->assertSee('<nav class="b-pagination" aria-label="Lapozás"><span aria-current="page">1</span><a href="/referenciak/oldal/2">2</a></nav>', false);
    $this->get('/referenciak/oldal/2')->assertOk()->assertSee('Munka 1');

    // The list template does not take over the entries' own pages.
    $this->get(Entry::query()->where('title', 'Munka 1')->firstOrFail()->path)->assertOk()->assertSee('<h1>Munka 1</h1>', false);
});

test('an empty search lists nothing and is never stored', function (): void {
    ($this->make)('referencia', 'Pék Kft.');

    $this->get('/kereses')->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertDontSee('Pék Kft.');

    expect(File::exists(config()->string('cms.page_cache').'/pages/kereses/index.html'))->toBeFalse();
});

test('the builder gets the lists of the page and asks again when they change', function (): void {
    ($this->make)('referencia', 'Pék Kft.');
    $page = ($this->make)('page', 'Munkáink', ['blocks' => [($this->loop)(['source' => 'referencia', 'order' => 'newest', 'limit' => 5])]]);
    $this->actingAs($this->developer);

    $this->get("/admin/builder/page/{$page->id}")->assertInertia(fn ($inertia) => $inertia
        ->where('queries.loop01.items.0.title.value', 'Pék Kft.')
        ->where('queryTypes', fn ($types): bool => collect($types)->pluck('key')->contains('referencia')));

    $this->postJson('/admin/builder-queries', ['blocks' => [($this->loop)(['source' => 'post', 'order' => 'newest', 'limit' => 5])]])
        ->assertOk()->assertJsonPath('queries.loop01.items', []);
});

test('a list\'s settings are cleaned on save', function (): void {
    $page = ($this->make)('page', 'Munkáink');
    $this->actingAs($this->developer);

    $this->putJson("/admin/builder/page/{$page->id}", ['blocks' => [
        ($this->loop)(['source' => 'referencia', 'order' => 'random()', 'limit' => 999, 'paginate' => 'yes', 'terms' => ['nem-ulid']]),
        ['id' => 'loop02', 'type' => 'query-loop', 'settings' => ['query' => ['source' => '../etc', 'order' => 'newest', 'limit' => 5]], 'style' => [], 'children' => []],
    ]])->assertOk();

    expect($page->fresh()->blocks[0]['settings']['query'])->toBe(['source' => 'referencia', 'order' => 'newest', 'limit' => 50, 'paginate' => false])
        ->and($page->fresh()->blocks[1]['settings'])->not->toHaveKey('query');
});
