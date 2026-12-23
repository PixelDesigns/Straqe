<?php

declare(strict_types=1);

use App\Builder\Templates\QueryRunner;
use App\Content\Entries\EntryIndexer;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Content\Terms\TermService;
use App\Core\Models\User;
use App\Core\Settings\SiteTime;
use Carbon\CarbonImmutable;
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

test('a list of related entries shares a term with the entry shown, which is left out', function (): void {
    $term = app(TermService::class)->save(null, app(SchemaRepository::class)->get()->taxonomy('iparag'), 'Építőipar', 'epitoipar', null, '', []);
    $shown = ($this->make)('referencia', 'Alma Bt.');
    $other = ($this->make)('referencia', 'Bábel Kft.');
    $alone = ($this->make)('referencia', 'Cékla Zrt.');
    $shown->terms()->attach($term->id);
    $other->terms()->attach($term->id);
    $titles = fn (array $query, ?Entry $entry): array => array_map(
        fn (array $item): string => $item['title']['value'],
        app(QueryRunner::class)->run([($this->loop)(['source' => 'referencia', 'order' => 'title', 'limit' => 10, ...$query])], null, $entry)['loop01']['items'],
    );

    expect($titles(['related' => true], $shown->fresh()))->toBe(['Bábel Kft.'])
        ->and($titles(['exclude_current' => true], $shown->fresh()))->toBe(['Bábel Kft.', 'Cékla Zrt.'])
        // One without terms has nothing related; without an entry shown the setting says nothing.
        ->and($titles(['related' => true], $alone->fresh()))->toBe([])
        ->and($titles(['related' => true], null))->toBe(['Alma Bt.', 'Bábel Kft.', 'Cékla Zrt.']);

    // On the entry's own page, through its template.
    ($this->make)('type_template', 'Referencia', [
        'fields' => ['kind' => 'single', 'for_type' => 'referencia'],
        'blocks' => [($this->loop)(['source' => 'referencia', 'order' => 'title', 'limit' => 10, 'related' => true])],
    ]);

    $this->get($shown->path)->assertOk()->assertSee('e-item01">Bábel Kft.<', false)->assertDontSee('e-item01">Alma Bt.<', false)->assertDontSee('Cékla Zrt.');
});

test('a list of picked entries shows only those, in the order they were picked', function (): void {
    $a = ($this->make)('referencia', 'Alma Bt.');
    ($this->make)('referencia', 'Bábel Kft.');
    $c = ($this->make)('referencia', 'Cékla Zrt.');
    $draft = ($this->make)('referencia', 'Piszkozat', ['status' => EntryStatus::Draft]);
    $titles = fn (array $query): array => array_map(
        fn (array $item): string => $item['title']['value'],
        app(QueryRunner::class)->run([($this->loop)(['source' => 'referencia', 'limit' => 10, ...$query])])['loop01']['items'],
    );

    expect($titles(['order' => 'picked', 'pick' => [$c->id, $draft->id, $a->id]]))->toBe(['Cékla Zrt.', 'Alma Bt.'])
        ->and($titles(['order' => 'title', 'pick' => [$c->id, $a->id]]))->toBe(['Alma Bt.', 'Cékla Zrt.']);

    // The editor shows their titles by their ids.
    $this->actingAs($this->developer)->getJson('/admin/content-lookup?ids[]='.$c->id.'&ids[]='.$a->id)
        ->assertOk()->assertJsonCount(2, 'entries')->assertJsonFragment(['id' => $c->id, 'title' => 'Cékla Zrt.']);
});

test('a list filters and orders by indexed fields; a date can be compared with today', function (): void {
    $type = app(SchemaRepository::class)->get()->type('referencia');
    $today = substr(app(SiteTime::class)->toInput(now()), 0, 10);
    $day = fn (int $days): string => CarbonImmutable::parse($today)->addDays($days)->format('Y-m-d');

    foreach ([['Alma Bt.', 2024, $day(-1)], ['Bábel Kft.', 2020, $day(0)], ['Cékla Zrt.', 2022, $day(1)], ['Dió Kkt.', null, null]] as [$title, $year, $date]) {
        $entry = ($this->make)('referencia', $title, ['fields' => array_filter(['ugyfel' => $title, 'ev' => $year, 'atadas' => $date], fn (mixed $value): bool => $value !== null)]);
        app(EntryIndexer::class)->sync($entry, $type, null);
    }

    $titles = fn (array $query): array => array_map(
        fn (array $item): string => $item['title']['value'],
        app(QueryRunner::class)->run([($this->loop)(['source' => 'referencia', 'order' => 'title', 'limit' => 10, ...$query])])['loop01']['items'],
    );
    $by = fn (string $field, string $op, string $value): array => $titles(['filters' => [['field' => $field, 'op' => $op, 'value' => $value]]]);

    expect($by('ev', 'gte', '2022'))->toBe(['Alma Bt.', 'Cékla Zrt.'])
        ->and($by('ev', 'is', '2020'))->toBe(['Bábel Kft.'])
        ->and($by('ev', 'lt', '2022'))->toBe(['Bábel Kft.'])
        // "Not" also lets through the one that has no value at all.
        ->and($by('ev', 'not', '2022'))->toBe(['Alma Bt.', 'Bábel Kft.', 'Dió Kkt.'])
        ->and($by('ugyfel', 'is', 'Cékla Zrt.'))->toBe(['Cékla Zrt.'])
        ->and($by('atadas', 'gte', 'today'))->toBe(['Bábel Kft.', 'Cékla Zrt.'])
        ->and($by('atadas', 'is', 'today'))->toBe(['Bábel Kft.'])
        ->and($by('atadas', 'lt', 'today'))->toBe(['Alma Bt.'])
        ->and($by('atadas', 'gt', $day(0)))->toBe(['Cékla Zrt.'])
        // Two filters both count; a field that is not indexed, or a value that is no number, filters nothing.
        ->and($titles(['filters' => [['field' => 'ev', 'op' => 'gte', 'value' => '2022'], ['field' => 'atadas', 'op' => 'gte', 'value' => 'today']]]))->toBe(['Cékla Zrt.'])
        ->and($by('leiras', 'is', 'x'))->toHaveCount(4)
        ->and($by('ev', 'gt', 'sok'))->toHaveCount(4)
        ->and($titles(['order' => 'field', 'order_field' => 'ev', 'filters' => [['field' => 'ev', 'op' => 'gt', 'value' => '0']]]))->toBe(['Bábel Kft.', 'Cékla Zrt.', 'Alma Bt.'])
        ->and($titles(['order' => 'field_desc', 'order_field' => 'ev', 'limit' => 2]))->toBe(['Alma Bt.', 'Cékla Zrt.']);

    // A list by "today" shows something else tomorrow: the stored page goes at midnight.
    $runner = app(QueryRunner::class);

    expect($runner->nextChange([($this->loop)(['source' => 'referencia', 'filters' => [['field' => 'atadas', 'op' => 'gte', 'value' => 'today']]])]))->toBe($day(1).'T00:00')
        ->and($runner->nextChange([($this->loop)(['source' => 'referencia', 'filters' => [['field' => 'ev', 'op' => 'gte', 'value' => '2022']]])]))->toBeNull();
});

test('a list on any page can have pages of its own, with numbered addresses', function (): void {
    foreach (range(1, 5) as $number) {
        ($this->make)('referencia', "Munka {$number}", ['published_at' => now()->subMinutes(10 - $number)]);
    }

    $page = ($this->make)('page', 'Munkáink', ['blocks' => [($this->loop)(['source' => 'referencia', 'order' => 'oldest', 'limit' => 2, 'paginate' => true])]]);
    $plain = ($this->make)('page', 'Rólunk', ['blocks' => [($this->loop)(['source' => 'referencia', 'order' => 'oldest', 'limit' => 2])]]);

    $this->get($page->path)->assertOk()
        ->assertSee('Munka 1')->assertSee('Munka 2')->assertDontSee('Munka 3')
        ->assertSee('<nav class="b-pagination" aria-label="Lapozás"><span aria-current="page">1</span><a href="/munkaink/oldal/2">2</a><a href="/munkaink/oldal/3">3</a></nav>', false);
    $this->get('/munkaink/oldal/2')->assertOk()
        ->assertSee('Munka 3')->assertSee('Munka 4')->assertDontSee('Munka 1')
        ->assertSee('<title>Munkáink (2.)', false)
        ->assertSee('<link rel="canonical" href="'.url('/munkaink/oldal/2').'">', false);
    $this->get('/munkaink/oldal/3')->assertOk()->assertSee('Munka 5');
    $this->get('/munkaink/oldal/1')->assertRedirect('/munkaink')->assertStatus(301);
    $this->get('/munkaink/oldal/4')->assertNotFound();
    // A list without pages has none, and neither has a page that is not there.
    $this->get($plain->path)->assertOk()->assertDontSee('<nav class="b-pagination"', false);
    $this->get($plain->path.'/oldal/2')->assertNotFound();
    $this->get('/nincs-ilyen/oldal/2')->assertNotFound();

    expect(File::exists(config()->string('cms.page_cache').'/pages/munkaink/oldal/2/index.html'))->toBeTrue();
});

test('a "load more" button stands for the page numbers, which stay for those without scripts', function (): void {
    foreach (range(1, 3) as $number) {
        ($this->make)('referencia', "Munka {$number}");
    }

    $page = ($this->make)('page', 'Munkáink', ['blocks' => [($this->loop)(['source' => 'referencia', 'order' => 'title', 'limit' => 2, 'paginate' => true, 'more' => true])]]);
    $numbers = ($this->make)('page', 'Számozva', ['blocks' => [($this->loop)(['source' => 'referencia', 'order' => 'title', 'limit' => 2, 'paginate' => true])]]);

    $this->get($page->path)->assertOk()
        ->assertSee('<nav class="b-pagination" aria-label="Lapozás" data-cms-more="Több betöltése"><span aria-current="page">1</span><a href="/munkaink/oldal/2">2</a></nav>', false)
        ->assertSee("querySelectorAll('nav[data-cms-more]')", false);
    $this->get($numbers->path)->assertOk()->assertDontSee('data-cms-more')->assertDontSee("querySelectorAll('nav[data-cms-more]')", false);
});

test('the new settings of a list are cleaned on save, and kept only where they say something', function (): void {
    $page = ($this->make)('page', 'Munkáink');
    $picked = ($this->make)('referencia', 'Pék Kft.');
    $this->actingAs($this->developer);
    $save = function (array $query) use ($page): array {
        $this->putJson("/admin/builder/page/{$page->id}", ['blocks' => [($this->loop)(['source' => 'referencia', 'limit' => 5, ...$query])]])->assertOk();

        return $page->fresh()->blocks[0]['settings']['query'];
    };
    $base = ['source' => 'referencia', 'order' => 'newest', 'limit' => 5, 'paginate' => false];

    expect($save(['more' => true, 'related' => 'yes', 'exclude_current' => false, 'pick' => ['nem-ulid'], 'filters' => [['field' => '../x', 'value' => '1'], ['field' => 'ev', 'value' => '']], 'order' => 'field']))->toBe($base)
        ->and($save(['order' => 'picked']))->toBe($base)
        ->and($save(['paginate' => true, 'more' => true, 'related' => true, 'exclude_current' => true, 'pick' => [$picked->id, $picked->id], 'order' => 'field_desc', 'order_field' => 'ev',
            'filters' => [['field' => 'ev', 'op' => 'drop table', 'value' => ' 2022 '], ['field' => 'atadas', 'op' => 'gte', 'value' => 'today']]]))
        ->toBe(['source' => 'referencia', 'order' => 'field_desc', 'limit' => 5, 'paginate' => true, 'more' => true, 'exclude_current' => true, 'related' => true, 'pick' => [$picked->id],
            'filters' => [['field' => 'ev', 'op' => 'is', 'value' => '2022'], ['field' => 'atadas', 'op' => 'gte', 'value' => 'today']], 'order_field' => 'ev']);
});

test('the builder knows which fields a list can filter by and which entry the canvas shows', function (): void {
    $term = app(TermService::class)->save(null, app(SchemaRepository::class)->get()->taxonomy('iparag'), 'Építőipar', 'epitoipar', null, '', []);
    $shown = ($this->make)('referencia', 'Alma Bt.');
    $other = ($this->make)('referencia', 'Bábel Kft.');
    $shown->terms()->attach($term->id);
    $other->terms()->attach($term->id);
    $page = ($this->make)('page', 'Munkáink');
    $this->actingAs($this->developer);

    $this->get("/admin/builder/page/{$page->id}")->assertInertia(fn ($inertia) => $inertia
        ->where('shownEntry', $page->id)
        ->where('queryTypes', fn ($types): bool => collect(collect($types)->firstWhere('key', 'referencia')['fields'])->pluck('type', 'key')->all() === ['ugyfel' => 'text', 'ev' => 'number', 'atadas' => 'date', 'allapot' => 'select']));

    $this->postJson('/admin/builder-queries', ['entry' => $shown->id, 'blocks' => [($this->loop)(['source' => 'referencia', 'order' => 'title', 'limit' => 5, 'related' => true])]])
        ->assertOk()->assertJsonCount(1, 'queries.loop01.items')->assertJsonPath('queries.loop01.items.0.title.value', 'Bábel Kft.');
});

test('the rows of a repeater field repeat the elements inside the repeater element', function (): void {
    $reference = ($this->make)('referencia', 'Pék Kft.', ['fields' => ['ugyfel' => 'Pék Kft.', 'eredmenyek' => [
        ['szam' => '120 <db>', 'szoveg' => 'elégedett ügyfél'],
        ['szam' => '15 év', 'szoveg' => ''],
    ]]]);
    $bare = ($this->make)('referencia', 'Üres Bt.', ['fields' => ['ugyfel' => 'Üres Bt.']]);
    $template = ($this->make)('type_template', 'Referencia', [
        'fields' => ['kind' => 'single', 'for_type' => 'referencia'],
        'blocks' => [[
            'id' => 'rep001', 'type' => 'repeater', 'settings' => ['rows' => ['dynamic' => 'fields.eredmenyek'], 'empty' => 'Még nincs eredmény'], 'style' => [],
            'children' => [
                ['id' => 'num001', 'type' => 'heading', 'settings' => ['text' => ['dynamic' => 'row.szam']], 'style' => []],
                ['id' => 'txt001', 'type' => 'text', 'settings' => ['text' => '{row.szoveg} ({title})'], 'style' => []],
            ],
        ]],
    ]);

    $this->get($reference->path)->assertOk()->assertSee(
        '<div class="b-repeater e-rep001"><h2 class="b-heading e-num001">120 &lt;db&gt;</h2><p class="b-text e-txt001">elégedett ügyfél (Pék Kft.)</p>'
        .'<h2 class="b-heading e-num001">15 év</h2><p class="b-text e-txt001"> (Pék Kft.)</p></div>',
        false,
    );
    $this->get($bare->path)->assertOk()->assertSee('<div class="b-repeater e-rep001"><p class="b-query-empty">Még nincs eredmény</p></div>', false);

    // The builder offers the field, and inside the element what a row can show.
    $this->actingAs($this->developer)->get("/admin/builder/type_template/{$template->id}")->assertInertia(fn ($inertia) => $inertia
        ->where('template.sources', fn ($sources): bool => collect($sources)->firstWhere('key', 'fields.eredmenyek') == [
            'key' => 'fields.eredmenyek', 'label' => 'Eredmények', 'kind' => 'rows',
            'rows' => [['key' => 'row.szam', 'label' => 'Szám', 'kind' => 'text'], ['key' => 'row.szoveg', 'label' => 'Szöveg', 'kind' => 'text']],
        ]));

    // Saved as a binding only: a typed value says nothing.
    $this->putJson("/admin/builder/type_template/{$template->id}", ['blocks' => [
        ['id' => 'rep001', 'type' => 'repeater', 'settings' => ['rows' => 'fields.eredmenyek'], 'style' => [], 'children' => []],
        ['id' => 'rep002', 'type' => 'repeater', 'settings' => ['rows' => ['dynamic' => 'fields.eredmenyek']], 'style' => [], 'children' => [
            ['id' => 'num002', 'type' => 'heading', 'settings' => ['text' => ['dynamic' => 'row.szam']], 'style' => []],
        ]],
    ]])->assertOk();

    expect($template->fresh()->blocks[0]['settings'])->not->toHaveKey('rows')
        ->and($template->fresh()->blocks[1]['settings']['rows'])->toBe(['dynamic' => 'fields.eredmenyek'])
        ->and($template->fresh()->blocks[1]['children'][0]['settings']['text'])->toBe(['dynamic' => 'row.szam']);
});
