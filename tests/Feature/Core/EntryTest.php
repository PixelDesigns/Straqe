<?php

declare(strict_types=1);

use App\Content\Entries\EntryPaths;
use App\Content\Entries\EntryService;
use App\Content\Entries\Revisions;
use App\Content\Jobs\ReindexContent;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\MaintenanceRan;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->developer = User::factory()->developer()->create();
    $this->editor = User::factory()->create();

    $this->make = fn (string $type, string $title, ?Entry $parent = null, ?User $author = null): Entry => app(EntryService::class)->create(
        app(SchemaRepository::class)->get()->type($type),
        $title,
        $author ?? $this->developer,
        $parent,
    );
    // Like the editor: everything is sent, with a few changes.
    $this->save = fn (Entry $entry, array $changes = []): TestResponse => $this->put("/admin/content/{$entry->type}/{$entry->id}", [
        'title' => $entry->title, 'slug' => $entry->slug, 'parent_id' => $entry->parent_id,
        'status' => 'draft', 'published_at' => null, 'terms' => [], 'fields' => [], ...$changes,
    ]);
});

// --- Paths --------------------------------------------------------------------

test('slugs', function (string $title, string $slug): void {
    expect(EntryPaths::slug($title))->toBe($slug);
})->with([
    ['Árvíztűrő tükörfúrógép', 'arvizturo-tukorfurogep'],
    ['  10 tipp: hogyan? & miért!  ', '10-tipp-hogyan-miert'],
    ['ŐŰÓÜÖÚÉÁÍ', 'ouououeai'],
    ['!!!', 'nevtelen'],
]);

test('paths come from the prefix, the parents and the slug, and stay unique', function (): void {
    $parent = ($this->make)('page', 'Szolgáltatások');
    $child = ($this->make)('page', 'Weboldal készítés', $parent);

    expect($parent->path)->toBe('/szolgaltatasok')
        ->and($child->path)->toBe('/szolgaltatasok/weboldal-keszites')
        ->and(($this->make)('page', 'Weboldal készítés', $parent)->path)->toBe('/szolgaltatasok/weboldal-keszites-2')
        ->and(($this->make)('post', 'Hír')->path)->toBe('/blog/hir')
        // Addresses of the system itself.
        ->and(($this->make)('page', 'Admin')->path)->toBe('/admin-2')
        ->and(($this->make)('page', 'Media')->path)->toBe('/media-2');
});

test('a new slug moves the descendants, and old public addresses are kept', function (): void {
    $this->actingAs($this->developer);
    $parent = ($this->make)('page', 'Rólunk');
    $child = ($this->make)('page', 'Csapat', $parent);
    $draft = ($this->make)('page', 'Vázlat', $parent);
    ($this->save)($parent, ['status' => 'published']);
    ($this->save)($child, ['status' => 'published']);

    ($this->save)($parent->refresh(), ['status' => 'published', 'slug' => 'Cégünk'])->assertSessionHasNoErrors();

    expect($parent->refresh()->path)->toBe('/cegunk')
        ->and($child->refresh()->path)->toBe('/cegunk/csapat')
        ->and($draft->refresh()->path)->toBe('/cegunk/vazlat')
        ->and(DB::table('entry_path_history')->orderBy('old_path')->pluck('entry_id', 'old_path')->all())
        ->toBe(['/rolunk' => $parent->id, '/rolunk/csapat' => $child->id]);

    // Back again: the old address is a real one, not a redirect to itself.
    ($this->save)($parent, ['status' => 'published', 'slug' => 'rolunk']);
    expect(DB::table('entry_path_history')->orderBy('old_path')->pluck('old_path')->all())->toBe(['/cegunk', '/cegunk/csapat']);
});

test('an entry cannot get below itself or another type', function (): void {
    $this->actingAs($this->developer);
    $parent = ($this->make)('page', 'A');
    $child = ($this->make)('page', 'B', $parent);

    ($this->save)($parent, ['parent_id' => $child->id])->assertSessionHasErrors('parent_id');
    ($this->save)($parent, ['parent_id' => $parent->id])->assertSessionHasErrors('parent_id');
    ($this->save)($parent, ['parent_id' => ($this->make)('szolgaltatas', 'C')->id])->assertSessionHasErrors('parent_id');
});

// --- Fields ---------------------------------------------------------------------

$fields = [
    'ugyfel' => ' Minta Kft. ', 'ev' => '2024', 'leiras' => '<p onclick="x()">Szép <strong>munka</strong><script>alert(1)</script></p>',
    'atadas' => '2024-05-01', 'bemutato' => '2024-07-01T10:30', 'allapot' => 'kesz',
    'weboldal' => ['url' => 'https://example.com', 'label' => 'Megnézem', 'target' => '_blank'],
    'kapcsolat' => ['nev' => 'Őrsi Ödön', 'email' => 'orsi@example.com'],
    'eredmenyek' => [['szam' => '+40%', 'szoveg' => 'több érdeklődő'], ['szam' => '2×', 'szoveg' => null]],
    'kapcsolodo' => [], 'hatterszin' => '#AABBCC', 'galeria' => [], 'ismeretlen' => 'x',
];

test('every field is cleaned, stored, indexed and searchable', function () use ($fields): void {
    $this->actingAs($this->developer);
    $service = ($this->make)('szolgaltatas', 'Webdesign');
    $entry = ($this->make)('referencia', 'Minta');

    ($this->save)($entry, ['status' => 'published', 'fields' => [...$fields, 'kapcsolodo' => [$service->id]]])->assertSessionHasNoErrors();

    expect($entry->refresh()->fields)->toEqual([
        'ugyfel' => 'Minta Kft.', 'ev' => 2024, 'leiras' => '<p>Szép <strong>munka</strong></p>', 'galeria' => [],
        'atadas' => '2024-05-01', 'bemutato' => '2024-07-01T08:30:00Z', 'allapot' => 'kesz',
        'weboldal' => ['url' => 'https://example.com', 'label' => 'Megnézem', 'target' => '_blank'],
        'kapcsolat' => ['nev' => 'Őrsi Ödön', 'email' => 'orsi@example.com'],
        'eredmenyek' => [['szam' => '+40%', 'szoveg' => 'több érdeklődő'], ['szam' => '2×', 'szoveg' => null]],
        'kapcsolodo' => [$service->id], 'hatterszin' => '#aabbcc',
    ])
        ->and($entry->search_text)->toContain('Minta Kft.', 'Szép munka', 'több érdeklődő', 'Őrsi Ödön')->not->toContain('alert')
        ->and(DB::table('entry_field_index')->where('entry_id', $entry->id)->orderBy('field_key')->get(['field_key', 'value_string', 'value_number', 'value_date'])->map(fn (stdClass $row): array => array_values((array) $row))->all())
        ->toEqual([
            ['allapot', 'kesz', null, null],
            ['atadas', null, null, '2024-05-01 00:00:00'],
            ['ev', null, '2024.000000', null],
            ['ugyfel', 'Minta Kft.', null, null],
        ])
        // Relations work in both directions.
        ->and($entry->relatedEntries()->pluck('title')->all())->toBe(['Webdesign'])
        ->and($service->referencingEntries()->pluck('title')->all())->toBe(['Minta']);
});

test('wrong values are refused with the label of the field', function (array $change, string $key, string $message) use ($fields): void {
    $this->actingAs($this->developer);

    ($this->save)(($this->make)('referencia', 'Minta'), ['status' => 'published', 'fields' => [...$fields, ...$change]])
        ->assertSessionHasErrors([$key => $message]);
})->with([
    [['ugyfel' => ''], 'fields.ugyfel', 'A(z) Ügyfél neve megadása kötelező.'],
    [['ev' => 1900], 'fields.ev', 'A(z) Év legalább 1990 legyen.'],
    [['ev' => 2000.5], 'fields.ev', 'A(z) Év a(z) 1 többszöröse legyen.'],
    [['allapot' => 'mas'], 'fields.allapot', 'A kiválasztott Projekt állapota érvénytelen.'],
    [['atadas' => '2024-02-31'], 'fields.atadas', 'A(z) Átadás napja formátuma ez legyen: Y-m-d.'],
    [['hatterszin' => 'red'], 'fields.hatterszin', 'A(z) Háttérszín formátuma érvénytelen.'],
    [['weboldal' => ['url' => 'javascript:alert(1)']], 'fields.weboldal.url', 'A(z) Weboldal formátuma érvénytelen.'],
    [['kapcsolat' => ['email' => 'nem']], 'fields.kapcsolat.email', 'A(z) E-mail-cím nem érvényes e-mail-cím.'],
    [['eredmenyek' => [['szam' => '1'], ['szam' => '']]], 'fields.eredmenyek.1.szam', 'A(z) Szám megadása kötelező.'],
    [['eredmenyek' => array_fill(0, 7, ['szam' => '1'])], 'fields.eredmenyek', 'A(z) Eredmények legfeljebb 6 elemet tartalmazhat.'],
]);

test('dangerous HTML never gets stored', function (string $html, ?string $clean): void {
    $this->actingAs($this->developer);
    $entry = ($this->make)('page', 'XSS');
    ($this->save)($entry, ['fields' => ['tartalom' => $html]]);

    expect($entry->refresh()->fields['tartalom'])->toBe($clean);
})->with([
    ['<p><a href="javascript:alert(1)">x</a></p>', '<p><a rel="noopener">x</a></p>'],
    ['<p><a href="/kapcsolat" target="_blank">x</a></p>', '<p><a href="/kapcsolat" target="_blank" rel="noopener">x</a></p>'],
    ['<img src=x onerror=alert(1)>', null],
    ['<iframe src="https://example.com"></iframe><p>ő</p>', '<p>ő</p>'],
    ['<p></p>', null],
]);

test('a draft can be unfinished, but not published', function (): void {
    $this->actingAs($this->developer);
    $entry = ($this->make)('referencia', 'Félkész');

    ($this->save)($entry, ['fields' => ['ev' => 2020]])->assertSessionHasNoErrors();
    ($this->save)($entry, ['status' => 'published'])->assertSessionHasErrors('fields.ugyfel');
    $this->post('/admin/content/referencia/bulk', ['action' => 'publish', 'ids' => [$entry->id]])->assertSessionHasErrors('bulk');
    expect($entry->refresh()->status)->toBe(EntryStatus::Draft);
});

test('an editor can neither see nor change the fields of the developer', function () use ($fields): void {
    $service = ($this->make)('szolgaltatas', 'Webdesign');
    $entry = ($this->make)('referencia', 'Minta');
    $this->actingAs($this->developer);
    ($this->save)($entry, ['status' => 'published', 'fields' => [...$fields, 'kapcsolodo' => [$service->id]]]);

    $this->travel(5)->minutes();
    $this->actingAs($this->editor);
    $page = $this->get("/admin/content/referencia/{$entry->id}")->assertOk();
    expect(array_column($page->inertiaProps('type.fields'), 'key'))->not->toContain('hatterszin', 'kapcsolodo')
        ->and($page->inertiaProps('entry.values.fields'))->not->toHaveKeys(['hatterszin', 'kapcsolodo']);

    ($this->save)($entry, ['status' => 'published', 'fields' => [...$fields, 'ugyfel' => 'Új Kft.', 'hatterszin' => '#000000', 'kapcsolodo' => []]])
        ->assertSessionHasNoErrors();

    expect($entry->refresh()->fields)->toMatchArray(['ugyfel' => 'Új Kft.', 'hatterszin' => '#aabbcc', 'kapcsolodo' => [$service->id]]);
});

// --- Status -----------------------------------------------------------------------

test('a scheduled entry is published by the scheduler', function (): void {
    $this->travelTo('2026-12-17 09:00:00');
    $this->actingAs($this->developer);
    $entry = ($this->make)('post', 'Holnapi hír');

    ($this->save)($entry, ['status' => 'published', 'published_at' => '2026-12-18T08:00']);
    expect($entry->refresh())->status->toBe(EntryStatus::Scheduled)
        ->and($entry->published_at?->toDateTimeString())->toBe('2026-12-18 07:00:00');

    $this->travelTo('2026-12-18 06:59:00');
    Artisan::call('schedule:run');
    expect($entry->refresh()->status)->toBe(EntryStatus::Scheduled);

    $this->travelTo('2026-12-18 07:04:00');
    Artisan::call('schedule:run');
    expect($entry->refresh()->status)->toBe(EntryStatus::Published)
        ->and($entry->published_at?->toDateTimeString())->toBe('2026-12-18 07:00:00');
});

test('the password is hashed, kept, and can be removed', function (): void {
    $this->actingAs($this->developer);
    $entry = ($this->make)('page', 'Titkos');

    ($this->save)($entry, ['password' => 'szezám']);
    expect(Hash::check('szezám', (string) $entry->refresh()->password))->toBeTrue()
        ->and($this->get("/admin/content/page/{$entry->id}")->getContent())->not->toContain((string) $entry->password);

    ($this->save)($entry, []);
    expect($entry->refresh()->password)->not->toBeNull();

    ($this->save)($entry, ['remove_password' => true]);
    expect($entry->refresh()->password)->toBeNull();
});

test('the trash frees the address, and gives the entry back as a draft', function (): void {
    $this->actingAs($this->developer);
    $entry = ($this->make)('page', 'Kapcsolat');
    ($this->save)($entry, ['status' => 'published']);

    $this->delete("/admin/content/page/{$entry->id}")->assertRedirect('/admin/content/page');
    expect($entry->refresh())->status->toBe(EntryStatus::Trash)->path->toBeNull()
        ->and(($this->make)('page', 'Kapcsolat')->path)->toBe('/kapcsolat');

    $this->post('/admin/content/page/bulk', ['action' => 'restore', 'ids' => [$entry->id]]);
    expect($entry->refresh())->status->toBe(EntryStatus::Draft)->path->toBe('/kapcsolat-2');
});

test('a whole branch can go to the trash and be deleted', function (): void {
    $this->actingAs($this->developer);
    $parent = ($this->make)('page', 'Szülő');
    $child = ($this->make)('page', 'Gyerek', $parent);

    $this->post('/admin/content/page/bulk', ['action' => 'trash', 'ids' => [$parent->id]])
        ->assertSessionHasErrors(['bulk' => 'A(z) „Szülő” alatt más oldalak is vannak. Előbb helyezd át vagy töröld azokat.']);
    $this->post('/admin/content/page/bulk', ['action' => 'trash', 'ids' => [$parent->id, $child->id]])->assertSessionHasNoErrors();
    $this->post('/admin/content/page/bulk', ['action' => 'delete', 'ids' => [$parent->id, $child->id]])->assertSessionHasNoErrors();

    expect(Entry::query()->count())->toBe(0);
});

test('a live entry cannot be deleted without the trash', function (): void {
    $this->actingAs($this->developer);
    $entry = ($this->make)('page', 'Élő');

    $this->post('/admin/content/page/bulk', ['action' => 'delete', 'ids' => [$entry->id]]);

    expect($entry->refresh()->exists)->toBeTrue();
});

test('the trash empties itself after 30 days', function (): void {
    $old = ($this->make)('page', 'Régi');
    $new = ($this->make)('page', 'Új');
    $this->travelTo('2026-11-01 12:00:00');
    app(EntryService::class)->trash($old, $this->developer);
    $this->travelTo('2026-11-20 12:00:00');
    app(EntryService::class)->trash($new, $this->developer);

    $this->travelTo('2026-12-02 12:00:00');
    event(new MaintenanceRan);

    expect(Entry::query()->pluck('title')->all())->toBe(['Új']);
});

// --- Revisions ------------------------------------------------------------------------

test('restoring a revision brings back exactly the old content', function () use ($fields): void {
    $this->actingAs($this->developer);
    $term = new Term;
    $term->forceFill(['taxonomy' => 'iparag', 'locale' => 'hu', 'translation_group' => strtolower((string) Str::ulid()), 'name' => 'Építőipar', 'slug' => 'epitoipar'])->save();
    $service = ($this->make)('szolgaltatas', 'Webdesign');
    $entry = ($this->make)('referencia', 'Első cím');
    ($this->save)($entry, ['status' => 'published', 'fields' => [...$fields, 'kapcsolodo' => [$service->id]], 'terms' => ['iparag' => [$term->id]]]);
    $before = app(Revisions::class)->snapshot($entry->refresh());
    $index = DB::table('entry_field_index')->where('entry_id', $entry->id)->orderBy('field_key')->get();

    ($this->save)($entry, ['title' => 'Második cím', 'slug' => 'masodik', 'status' => 'published', 'fields' => ['ugyfel' => 'Más', 'ev' => 2000], 'terms' => []]);
    expect($entry->refresh()->terms)->toHaveCount(0);

    $first = $entry->revisions()->get()->last();
    $this->post("/admin/content/referencia/{$entry->id}/revisions/{$first->id}/restore")->assertSessionHasNoErrors();

    expect(app(Revisions::class)->snapshot($entry->refresh()))->toEqual($before)
        ->and(DB::table('entry_field_index')->where('entry_id', $entry->id)->orderBy('field_key')->get())->toEqual($index)
        ->and($entry->relatedEntries()->count())->toBe(1)
        ->and($entry->path)->toBe('/referenciak/elso-cim')
        ->and($entry->revisions()->get()->map->kind->map->value->all())->toBe(['restore', 'manual', 'publish']);
});

test('the comparison shows what has changed, field by field', function () use ($fields): void {
    $this->actingAs($this->developer);
    $entry = ($this->make)('referencia', 'Cím');
    ($this->save)($entry, ['status' => 'published', 'fields' => $fields]);
    ($this->save)($entry->refresh(), ['status' => 'published', 'fields' => [...$fields, 'ev' => 2025, 'hatterszin' => '#000000']]);
    $first = $entry->revisions()->get()->last();
    $changes = fn (): array => $this->get("/admin/content/referencia/{$entry->id}/revisions?revision={$first->id}")->inertiaProps('changes');

    expect($changes())->toBe([
        ['key' => 'fields.ev', 'label' => 'Év', 'old' => '2024', 'new' => '2025'],
        ['key' => 'fields.hatterszin', 'label' => 'Háttérszín', 'old' => '#aabbcc', 'new' => '#000000'],
    ]);

    // The developer's field stays hidden here as well.
    $this->actingAs($this->editor);
    expect(array_column($changes(), 'key'))->toBe(['fields.ev']);
});

test('only the last revisions are kept, and saving without a change makes none', function (): void {
    app(Settings::class)->set(['content.revisions' => 3]);
    $this->actingAs($this->developer);
    $entry = ($this->make)('page', 'Sok mentés');

    foreach (range(1, 5) as $i) {
        ($this->save)($entry->refresh(), ['title' => "Cím {$i}"]);
    }

    ($this->save)($entry->refresh(), []);

    expect($entry->revisions()->get()->map->snapshot->pluck('title')->all())->toBe(['Cím 5', 'Cím 4', 'Cím 3']);
});

test('the autosave leaves the published version alone, and a real save removes it', function (): void {
    $this->actingAs($this->developer);
    $entry = ($this->make)('page', 'Élő');
    ($this->save)($entry, ['status' => 'published', 'fields' => ['tartalom' => '<p>élő</p>']]);
    $autosave = fn (string $text) => $this->postJson("/admin/content/page/{$entry->id}/autosave", [
        'title' => 'Élő', 'slug' => '', 'status' => 'published', 'terms' => [], 'fields' => ['tartalom' => "<p>{$text}</p>"],
    ])->assertOk();

    $autosave('egy');
    $autosave('kettő');

    expect($entry->refresh()->fields['tartalom'])->toBe('<p>élő</p>')
        ->and($entry->revisions()->where('kind', 'autosave')->count())->toBe(1)
        ->and($this->get("/admin/content/page/{$entry->id}")->inertiaProps('autosave.values.fields.tartalom'))->toBe('<p>kettő</p>');

    ($this->save)($entry, ['status' => 'published', 'fields' => ['tartalom' => '<p>kettő</p>']]);
    expect($entry->revisions()->where('kind', 'autosave')->count())->toBe(0);
});

// --- Locking ------------------------------------------------------------------------------

test('a second editor is warned, cannot save, and can take over', function (): void {
    $entry = ($this->make)('page', 'Közös');
    $this->actingAs($this->developer)->get("/admin/content/page/{$entry->id}");

    $this->actingAs($this->editor);
    expect($this->get("/admin/content/page/{$entry->id}")->inertiaProps('lockedBy'))->toBe($this->developer->name);
    ($this->save)($entry, ['title' => 'Felülírva'])->assertSessionHasErrors('lock');

    $this->postJson("/admin/content/page/{$entry->id}/lock", ['force' => true])->assertJson(['locked_by' => null]);
    ($this->save)($entry->refresh(), ['title' => 'Átvéve'])->assertSessionHasNoErrors();

    // Now the first one is locked out, until the second one leaves.
    $this->actingAs($this->developer);
    ($this->save)($entry->refresh(), ['title' => 'Vissza'])->assertSessionHasErrors('lock');
    $this->travel(3)->minutes();
    ($this->save)($entry->refresh(), ['title' => 'Vissza'])->assertSessionHasNoErrors();
});

// --- Rights ----------------------------------------------------------------------------------

test('rights are checked per type and per author', function (): void {
    $role = new Role(['name' => 'Szerző', 'capabilities' => ['entries.post.view', 'entries.post.create', 'entries.post.edit'], 'requires_two_factor' => false]);
    $role->key = 'szerzo';
    $role->save();
    $author = User::factory()->role('szerzo')->create();
    $own = ($this->make)('post', 'Saját', null, $author);
    $other = ($this->make)('post', 'Másé');
    $page = ($this->make)('page', 'Oldal');
    $this->actingAs($author);

    $this->get('/admin/content/post')->assertOk();
    $this->get('/admin/content/page')->assertForbidden();
    $this->get("/admin/content/post/{$own->id}")->assertOk();
    $this->get("/admin/content/post/{$other->id}")->assertForbidden();
    // The type in the address has to be the real one.
    $this->get("/admin/content/post/{$page->id}")->assertNotFound();

    ($this->save)($own, ['title' => 'Új cím'])->assertSessionHasNoErrors();
    ($this->save)($own, ['status' => 'published'])->assertForbidden();
    ($this->save)($other, ['title' => 'X'])->assertForbidden();
    ($this->save)($page, ['title' => 'X'])->assertForbidden();
    $this->delete("/admin/content/post/{$own->id}")->assertForbidden();

    foreach (['publish', 'draft', 'trash', 'restore', 'delete'] as $action) {
        $this->post('/admin/content/post/bulk', ['action' => $action, 'ids' => [$own->id]])->assertForbidden();
    }

    $this->get('/admin/taxonomies/category')->assertForbidden();
    $this->post('/admin/taxonomies/category', ['name' => 'X'])->assertForbidden();
    $this->get('/admin/system/schema')->assertForbidden();
    $this->post('/admin/system/schema/reindex')->assertForbidden();
    $this->get('/admin/site/content')->assertForbidden();

    // What is already on the site needs the right to publish.
    $own->refresh()->forceFill(['status' => EntryStatus::Published])->save();
    ($this->save)($own, ['title' => 'Csendben átírva'])->assertForbidden();
    $this->postJson("/admin/content/post/{$own->id}/autosave", ['title' => 'x'])->assertForbidden();

    expect(array_column($this->getJson('/admin/content-lookup')->json('entries'), 'title'))->toEqualCanonicalizing(['Új cím', 'Másé']);
});

test('editors manage every type, also one that comes later', function (): void {
    expect($this->editor->hasCapability('entries.barmi.publish'))->toBeTrue()
        ->and($this->editor->hasCapability('terms.barmi.manage'))->toBeTrue()
        ->and($this->editor->hasCapability('users.view'))->toBeFalse()
        ->and($this->editor->hasCapability('developer.fields'))->toBeFalse();
});

// --- List, tree, terms -----------------------------------------------------------------------

test('the list filters and sorts', function (): void {
    $this->actingAs($this->developer);

    foreach (['Alfa' => 2020, 'Béta' => 2023, 'Gamma' => 2021] as $title => $year) {
        ($this->save)(($this->make)('referencia', $title), ['status' => $year === 2021 ? 'draft' : 'published', 'published_at' => "{$year}-06-01T00:30", 'fields' => ['ugyfel' => 'X', 'ev' => $year]]);
    }

    $titles = fn (string $query): array => array_column($this->get("/admin/content/referencia?{$query}")->assertOk()->inertiaProps('entries.data'), 'title');

    expect($titles('sort=ev&direction=desc'))->toBe(['Béta', 'Gamma', 'Alfa'])
        ->and($titles('sort=title&direction=asc'))->toBe(['Alfa', 'Béta', 'Gamma'])
        ->and($titles('status=draft'))->toBe(['Gamma'])
        // The days are those of the site's time zone.
        ->and($titles('from=2023-06-01&to=2023-06-01'))->toBe(['Béta'])
        ->and($titles('sort=nincs;drop'))->toHaveCount(3)
        ->and($this->get('/admin/content/referencia')->inertiaProps('entries.data.0.values'))->toHaveKeys(['ev', 'ugyfel']);
});

test('pages can be rearranged', function (): void {
    $this->actingAs($this->developer);
    [$a, $b, $c] = array_map(fn (string $title): Entry => ($this->make)('page', $title), ['A', 'B', 'C']);
    $tree = fn (): array => array_map(fn (array $row): string => str_repeat('-', $row['depth']).$row['title'], $this->get('/admin/content/page?view=tree')->inertiaProps('tree'));

    $this->post("/admin/content/page/{$c->id}/move", ['parent_id' => null, 'before_id' => $a->id])->assertSessionHasNoErrors();
    expect($tree())->toBe(['C', 'A', 'B']);

    $this->post("/admin/content/page/{$b->id}/move", ['parent_id' => $c->id, 'before_id' => null]);
    expect($tree())->toBe(['C', '-B', 'A'])
        ->and($b->refresh()->path)->toBe('/c/b');

    $this->post("/admin/content/page/{$c->id}/move", ['parent_id' => $b->id])->assertSessionHasErrors('move');
});

test('terms: nesting, unique slugs, fields, and deleting keeps the entries', function (): void {
    $this->actingAs($this->editor);
    $this->post('/admin/taxonomies/iparag', ['name' => 'Építőipar', 'fields' => ['szin' => '#FF0000']])->assertSessionHasNoErrors();
    $parent = Term::query()->sole();
    $this->post('/admin/taxonomies/iparag', ['name' => 'Építőipar', 'parent_id' => $parent->id]);
    $child = Term::query()->where('parent_id', $parent->id)->sole();

    expect($parent)->slug->toBe('epitoipar')->fields->toBe(['szin' => '#ff0000'])
        ->and($child->slug)->toBe('epitoipar-2');

    $this->put("/admin/taxonomies/iparag/{$parent->id}", ['name' => 'X', 'parent_id' => $child->id])->assertSessionHasErrors('parent_id');
    $this->put("/admin/taxonomies/category/{$parent->id}", ['name' => 'X'])->assertNotFound();

    $entry = ($this->make)('referencia', 'Ház');
    ($this->save)($entry, ['terms' => ['iparag' => [$parent->id, $child->id], 'category' => [$parent->id]]]);
    expect($entry->terms()->count())->toBe(2);

    $this->delete("/admin/taxonomies/iparag/{$parent->id}");
    expect($entry->terms()->pluck('terms.id')->all())->toBe([$child->id])
        ->and($child->refresh()->parent_id)->toBeNull();
});

test('a term of another taxonomy is ignored', function (): void {
    $this->actingAs($this->editor);
    $this->post('/admin/taxonomies/category', ['name' => 'Hírek']);
    $entry = ($this->make)('referencia', 'Ház');

    ($this->save)($entry, ['terms' => ['iparag' => [Term::query()->sole()->id]]])->assertSessionHasNoErrors();

    expect($entry->terms()->count())->toBe(0);
});

test('the rebuild repairs paths and search tables', function (): void {
    $this->actingAs($this->developer);
    $parent = ($this->make)('szolgaltatas', 'Web');
    $child = ($this->make)('szolgaltatas', 'Bolt', $parent);
    ($this->save)($child, ['status' => 'published', 'fields' => ['ar' => 5000]]);
    DB::table('entry_field_index')->delete();
    DB::table('entries')->where('id', $parent->id)->update(['path' => '/regi/web', 'search_text' => '']);
    DB::table('entries')->where('id', $child->id)->update(['path' => '/regi/web/bolt']);

    ReindexContent::dispatchSync();

    expect($child->refresh()->path)->toBe('/szolgaltatasok/web/bolt')
        ->and(DB::table('entry_field_index')->where('entry_id', $child->id)->where('field_key', 'ar')->value('value_number'))->toEqual(5000)
        ->and(DB::table('entry_path_history')->where('entry_id', $child->id)->value('old_path'))->toBe('/regi/web/bolt');
});
