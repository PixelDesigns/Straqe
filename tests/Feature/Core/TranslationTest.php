<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\Schema\SchemaRepository;
use App\Content\Terms\TermService;
use App\Core\Models\User;
use App\Core\Settings\Settings;

beforeEach(function (): void {
    $this->developer = User::factory()->developer()->create();
    $this->type = fn (string $key) => app(SchemaRepository::class)->get()->type($key);
    $this->make = fn (string $type, string $title, array $changes = []): Entry => tap(
        app(EntryService::class)->create(($this->type)($type), $title, $this->developer),
        fn (Entry $entry) => $entry->forceFill($changes)->save(),
    )->fresh();
    $this->languages = fn (array $others) => app(Settings::class)->set(['languages.others' => $others]);
});

test('without further languages the site has one, and nothing can be translated', function (): void {
    $page = ($this->make)('page', 'Rólunk');

    expect(app(Locales::class)->all())->toBe(['hu'])->and(app(Locales::class)->isMultilingual())->toBeFalse();
    $this->actingAs($this->developer)->post("/admin/content/page/{$page->id}/translate", ['locale' => 'en'])->assertSessionHasErrors('locale');
    $this->actingAs($this->developer)->get('/admin/content/page')->assertInertia(fn ($inertia) => $inertia->where('languages', []));
});

test('a translation is a draft copy in the same group, with the builder content and SEO', function (): void {
    ($this->languages)(['en', 'de']);
    $page = ($this->make)('page', 'Rólunk', [
        'status' => EntryStatus::Published, 'published_at' => now()->subDay(),
        'blocks' => [['id' => 'head01', 'type' => 'heading', 'settings' => ['text' => 'Kik vagyunk'], 'style' => []]],
        'seo' => ['title' => 'Rólunk – Pixel'],
    ]);

    $this->actingAs($this->developer)->post("/admin/content/page/{$page->id}/translate", ['locale' => 'en'])->assertRedirect();

    $english = Entry::query()->where('locale', 'en')->sole();
    expect($english->translation_group)->toBe($page->translation_group)
        ->and($english->status)->toBe(EntryStatus::Draft)
        ->and($english->blocks)->toBe($page->blocks)
        ->and($english->seo)->toBe(['title' => 'Rólunk – Pixel'])
        // Its own address in its own language, the same words for now.
        ->and($english->path)->toBe($page->path)
        ->and($page->fresh()->path)->toBe($page->path);

    // Asking again opens the same one.
    $this->actingAs($this->developer)->post("/admin/content/page/{$page->id}/translate", ['locale' => 'en'])
        ->assertRedirect("/admin/content/page/{$english->id}");
    expect(Entry::query()->where('locale', 'en')->count())->toBe(1);
});

test('the translation goes under the parent\'s translation and takes the translated terms', function (): void {
    ($this->languages)(['en']);
    $parent = ($this->make)('page', 'Szolgáltatások');
    $child = ($this->make)('page', 'Webdesign', ['parent_id' => $parent->id]);
    $englishParent = app(EntryService::class)->translate($parent, 'en', $this->developer);

    expect(app(EntryService::class)->translate($child, 'en', $this->developer)->parent_id)->toBe($englishParent->id);

    $category = app(TermService::class)->save(null, app(SchemaRepository::class)->get()->taxonomy('category'), 'Hírek', '', null, null, []);
    $other = app(TermService::class)->save(null, app(SchemaRepository::class)->get()->taxonomy('category'), 'Egyéb', '', null, null, []);
    $news = app(TermService::class)->translate($category, 'en');
    $post = ($this->make)('post', 'Új weboldal');
    $post->terms()->sync([$category->id, $other->id]);

    $english = app(EntryService::class)->translate($post->fresh(), 'en', $this->developer);

    expect($english->terms()->pluck('terms.id')->all())->toBe([$news->id])
        ->and($news->locale)->toBe('en')->and($news->translation_group)->toBe($category->translation_group);
});

test('the list shows one language at a time, with the state of the others', function (): void {
    ($this->languages)(['en']);
    $page = ($this->make)('page', 'Rólunk');
    ($this->make)('page', 'Kapcsolat');
    $english = app(EntryService::class)->translate($page, 'en', $this->developer);

    $this->actingAs($this->developer)->get('/admin/content/page')->assertInertia(fn ($inertia) => $inertia
        ->where('filters.locale', 'hu')
        ->where('entries.total', 2)
        ->where('languages.1.code', 'en')
        ->where('entries.data', fn ($rows) => collect($rows)->firstWhere('id', $page->id)['translations']['en']['id'] === $english->id));

    $this->actingAs($this->developer)->get('/admin/content/page?locale=en')->assertInertia(fn ($inertia) => $inertia
        ->where('entries.total', 1)
        ->where('entries.data.0.id', $english->id));

    // A new one from the English list is English.
    $this->actingAs($this->developer)->post('/admin/content/page', ['locale' => 'en']);
    expect(Entry::query()->withoutGlobalScope(Entry::SAVED)->where('is_new', true)->value('locale'))->toBe('en');
});

test('terms are translated and listed by language', function (): void {
    ($this->languages)(['en']);
    $taxonomy = app(SchemaRepository::class)->get()->taxonomy('category');
    $term = app(TermService::class)->save(null, $taxonomy, 'Hírek', '', null, null, []);

    $this->actingAs($this->developer)->post("/admin/taxonomies/category/{$term->id}/translate", ['locale' => 'en'])
        ->assertRedirect('/admin/taxonomies/category?locale=en');

    $this->actingAs($this->developer)->get('/admin/taxonomies/category?locale=en')->assertInertia(fn ($inertia) => $inertia
        ->where('locale', 'en')->has('terms', 1)->where('terms.0.translations.hu', $term->id));
    expect(Term::query()->where('locale', 'en')->value('slug'))->toBe('hirek');
});

test('a language code cannot be a page address', function (): void {
    ($this->languages)(['en']);

    expect(($this->make)('page', 'En')->path)->toBe('/en-2');
});

test('the languages are chosen on their settings page, by admins only', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin/site/languages')->assertOk();
    $this->actingAs($admin)->put('/admin/site/languages', ['others' => ['de', 'en']])->assertRedirect();
    expect(app(Locales::class)->all())->toBe(['hu', 'de', 'en']);

    $this->actingAs($admin)->put('/admin/site/languages', ['others' => ['xx']])->assertSessionHasErrors('others.0');
    $this->actingAs($admin)->put('/admin/site/languages', ['others' => ['hu']])->assertSessionHasErrors('others.0');

    $editor = User::factory()->create();
    $this->actingAs($editor)->get('/admin/site/languages')->assertForbidden();
    $this->actingAs($editor)->put('/admin/site/languages', ['others' => []])->assertForbidden();
});

test('a published translation does not take the place of the page on the public site', function (): void {
    ($this->languages)(['en']);
    $page = ($this->make)('page', 'Rólunk', ['status' => EntryStatus::Published, 'published_at' => now()->subDay(),
        'blocks' => [['id' => 'head01', 'type' => 'heading', 'settings' => ['text' => 'Magyar szöveg'], 'style' => []]]]);
    $english = app(EntryService::class)->translate($page, 'en', $this->developer);
    $english->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(),
        'blocks' => [['id' => 'head01', 'type' => 'heading', 'settings' => ['text' => 'English text'], 'style' => []]]])->save();

    $this->get($page->path)->assertOk()->assertSee('Magyar szöveg')->assertDontSee('English text');
});
