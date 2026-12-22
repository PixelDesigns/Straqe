<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\SiteTime;
use App\Rendering\Redirects\Redirect;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->admin = User::factory()->admin()->create();
    $this->page = function (string $title, array $changes = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), $title, $this->admin);
        $entry->forceFill($changes)->save();

        return $entry->fresh();
    };
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a copy is a draft with the same content, its own address and language group', function (): void {
    $source = ($this->page)('Árak', [
        'status' => EntryStatus::Published,
        'published_at' => now()->subDay(),
        'blocks' => [['id' => 'a1b2c3', 'type' => 'heading', 'settings' => ['text' => 'Csomagok']]],
        'seo' => ['description' => 'Az áraink'],
        'expires_at' => now()->addMonth(),
    ]);

    $response = $this->actingAs($this->admin)->post("/admin/content/page/{$source->id}/duplicate");
    $copy = Entry::query()->whereKeyNot($source->id)->sole();

    $response->assertRedirect("/admin/content/page/{$copy->id}");
    expect($copy->title)->toBe('Árak (másolat)')
        ->and($copy->status)->toBe(EntryStatus::Draft)
        ->and($copy->blocks)->toBe($source->blocks)
        ->and($copy->seo)->toBe(['description' => 'Az áraink'])
        ->and($copy->expires_at)->toBeNull()
        ->and($copy->translation_group)->not->toBe($source->translation_group)
        ->and($copy->path)->not->toBe($source->path);
});

test('copying needs the right to create that type', function (): void {
    $source = ($this->page)('Rólunk');
    $role = Role::query()->forceCreate(['key' => 'olvaso', 'name' => 'Olvasó', 'capabilities' => ['entries.page.edit']]);
    $reader = User::factory()->create(['role_id' => $role->id]);

    $this->actingAs($reader)->post("/admin/content/page/{$source->id}/duplicate")->assertForbidden();
    expect(Entry::query()->count())->toBe(1);
});

test('the editor stores an expiry date, not one in the past', function (): void {
    $page = ($this->page)('Nyári akció');
    $time = app(SiteTime::class);
    $save = fn (array $data) => $this->actingAs($this->admin)->put("/admin/content/page/{$page->id}", [
        'title' => 'Nyári akció', 'slug' => 'nyari-akcio', 'status' => 'published', 'fields' => [], 'terms' => [], ...$data,
    ]);

    $save(['expires_at' => $time->toInput(now()->subHour())])->assertSessionHasErrors('expires_at');
    $save(['expires_at' => $time->toInput(now()->addWeek()), 'expiry_redirect' => '/akciok'])->assertSessionHasNoErrors();

    expect($page->fresh()->expires_at?->isFuture())->toBeTrue()
        ->and($page->fresh()->expiry_redirect)->toBe('/akciok');

    // Emptied, the expiry and its target go.
    $save(['expires_at' => '', 'expiry_redirect' => '/akciok']);
    expect($page->fresh()->expires_at)->toBeNull()->and($page->fresh()->expiry_redirect)->toBeNull();
});

test('past its expiry an entry goes back to draft and its address leads on, until it is published again', function (): void {
    $promo = ($this->page)('Nyári akció', ['status' => EntryStatus::Published, 'published_at' => now()->subWeek(), 'expires_at' => now()->subMinute(), 'expiry_redirect' => '/akciok']);
    $other = ($this->page)('Rólunk', ['status' => EntryStatus::Published, 'published_at' => now()->subWeek(), 'expires_at' => now()->addDay()]);

    expect(app(EntryService::class)->expireDue())->toBe(1);
    expect($promo->fresh()->status)->toBe(EntryStatus::Draft)
        ->and($promo->fresh()->expires_at)->toBeNull()
        ->and($other->fresh()->status)->toBe(EntryStatus::Published);

    $this->get('/nyari-akcio')->assertStatus(301)->assertRedirect('/akciok');

    // Published again, it is its own page; a rule someone made is kept.
    app(EntryService::class)->setStatus($promo->fresh(), EntryStatus::Published, $this->admin);
    expect(Redirect::query()->where('source', '/nyari-akcio')->exists())->toBeFalse();
    $this->get('/nyari-akcio')->assertOk();
});

test('redirects come from a CSV file, each row checked, the bad ones listed', function (): void {
    Redirect::query()->forceCreate(['source' => '/mar-van', 'target' => '/cel', 'status' => 301, 'prefix' => false]);
    $csv = "\u{FEFF}Régi cím;Új cím;Típus\n/regi-oldal;/uj-oldal;\n/regi-blog/*;/blog;302\n/mar-van;/masik;\nnem-cim;/x;\n/rossz;/jo;307\n";

    $this->actingAs($this->admin)
        ->post('/admin/site/redirects/import', ['file' => UploadedFile::fake()->createWithContent('atiranyitasok.csv', $csv)])
        ->assertRedirect()
        ->assertInertiaFlash('redirectImport', ['4. sor: Ez a(z) régi cím már foglalt.', '6. sor: A kiválasztott típus érvénytelen.']);

    expect(Redirect::query()->where('source', '/regi-oldal')->value('status'))->toBe(301)
        ->and(Redirect::query()->where('source', '/regi-blog')->first()?->only(['prefix', 'status']))->toBe(['prefix' => true, 'status' => 302])
        ->and(Redirect::query()->where('source', '/mar-van')->value('target'))->toBe('/cel')
        // Without the leading slash it is still an address of the site.
        ->and(Redirect::query()->where('source', '/nem-cim')->exists())->toBeTrue()
        ->and(Redirect::query()->count())->toBe(4);
});

test('the import takes text only, and only from those who manage redirects', function (): void {
    $this->actingAs($this->admin)
        ->post('/admin/site/redirects/import', ['file' => UploadedFile::fake()->createWithContent('kep.csv', "\x89PNG\r\n\x1a\n\0\0\0")])
        ->assertSessionHasErrors('file');

    $editor = User::factory()->role(Role::EDITOR)->create();
    $this->actingAs($editor)
        ->post('/admin/site/redirects/import', ['file' => UploadedFile::fake()->createWithContent('a.csv', "/a,/b\n")])
        ->assertForbidden();
    expect(Redirect::query()->count())->toBe(0);
});

test('search finds the words in the title, the fields, the builder content and the SEO data', function (): void {
    $page = ($this->page)('A Régi Kft. bemutatkozik', [
        'fields' => ['tartalom' => '<p>A régi kft. 1999 óta működik.</p>'],
        'blocks' => [['id' => 'h1h1h1', 'type' => 'heading', 'settings' => ['text' => 'Régi Kft.']], ['id' => 'b2b2b2', 'type' => 'button', 'settings' => ['text' => 'Ajánlat', 'link' => ['url' => 'https://regi-kft.hu', 'target' => '_self']]]],
        'seo' => ['description' => 'A Régi Kft. oldala'],
    ]);
    ($this->page)('Rólunk');

    $result = $this->actingAs($this->admin)->postJson('/admin/content-replace/search', [
        'search' => 'régi kft', 'replace' => 'Új Kft', 'types' => ['page'], 'parts' => ['title', 'fields', 'blocks', 'seo'],
    ])->assertOk()->json();

    expect($result['entries'])->toHaveCount(1)
        ->and($result['entries'][0]['id'])->toBe($page->id)
        ->and($result['total'])->toBe(4)
        ->and(array_column($result['entries'][0]['places'], 'where'))->toBe([
            ['part' => 'title'],
            ['part' => 'fields', 'label' => 'Tartalom'],
            ['part' => 'seo', 'setting' => 'description'],
            ['part' => 'blocks', 'element' => 'heading', 'setting' => 'text'],
        ])
        ->and($result['entries'][0]['places'][0]['snippets'][0])->toBe(['before' => 'A ', 'match' => 'Régi Kft', 'after' => '. bemutatkozik']);

    // Upper and lower case count when asked; only the parts asked for.
    $exact = $this->actingAs($this->admin)->postJson('/admin/content-replace/search', [
        'search' => 'régi kft', 'case_sensitive' => true, 'types' => ['page'], 'parts' => ['fields'],
    ])->json();
    expect($exact['total'])->toBe(1);
});

test('the replacement changes only the entries picked, keeps a revision before and after, and cleans HTML', function (): void {
    $page = ($this->page)('Régi Kft.', [
        'fields' => ['tartalom' => '<p>Régi Kft.</p>'],
        'blocks' => [['id' => 'h1h1h1', 'type' => 'heading', 'settings' => ['text' => 'Régi Kft.']]],
    ]);
    $other = ($this->page)('Régi Kft. referenciák');

    $this->actingAs($this->admin)->post('/admin/content-replace', [
        'search' => 'Régi Kft.', 'replace' => 'Új Kft.<script>alert(1)</script>', 'types' => ['page'], 'parts' => ['title', 'fields', 'blocks', 'seo'], 'ids' => [$page->id],
    ])->assertRedirect();

    $page = $page->fresh();
    expect($page->title)->toBe('Új Kft.<script>alert(1)</script>')
        ->and($page->fields['tartalom'])->toBe('<p>Új Kft.</p>')
        ->and($page->blocks[0]['settings']['text'])->toBe('Új Kft.<script>alert(1)</script>')
        ->and($other->fresh()->title)->toBe('Régi Kft. referenciák')
        ->and($page->revisions()->count())->toBe(2)
        ->and($page->revisions()->get()->map(fn ($revision) => $revision->snapshot['title'])->sort()->values()->all())->toBe(['Régi Kft.', 'Új Kft.<script>alert(1)</script>']);
});

test('an entry somebody has open is left out of the replacement', function (): void {
    $page = ($this->page)('Régi név');
    $page->forceFill(['locked_by' => User::factory()->create()->id, 'locked_at' => now()])->save();

    $this->actingAs($this->admin)->post('/admin/content-replace', [
        'search' => 'Régi', 'replace' => 'Új', 'types' => ['page'], 'parts' => ['title'], 'ids' => [$page->id],
    ])->assertRedirect();

    expect($page->fresh()->title)->toBe('Régi név');
});

test('search and replace is for administrators and developers', function (): void {
    $editor = User::factory()->role(Role::EDITOR)->create();

    $this->actingAs($editor)->get('/admin/content-replace')->assertForbidden();
    $this->actingAs($editor)->postJson('/admin/content-replace/search', ['search' => 'ab', 'types' => ['page'], 'parts' => ['title']])->assertForbidden();
    $this->actingAs($editor)->post('/admin/content-replace', ['search' => 'ab', 'types' => ['page'], 'parts' => ['title'], 'ids' => []])->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/content-replace')->assertOk()->assertInertia(fn ($page) => $page->component('content/Replace')->where('parts', ['title', 'fields', 'seo', 'blocks']));
});
