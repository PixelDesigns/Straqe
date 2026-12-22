<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\ListPrefixes;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    app(Settings::class)->set(['languages.others' => ['en']]);
    $this->admin = User::factory()->admin()->create();
    $publish = fn (Entry $entry, array $changes = []): Entry => tap($entry, fn (Entry $entry) => $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes])->save())->fresh();
    $this->post = $publish(app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('post'), 'Első bejegyzés', $this->admin));
    $this->english = $publish(app(EntryService::class)->translate($this->post, 'en', $this->admin), ['title' => 'First post', 'slug' => 'first-post', 'path' => '/blog/first-post']);
    $this->save = fn (array $prefixes, ?User $user = null) => $this->actingAs($user ?? $this->admin)->put('/admin/site/languages/prefixes', ['prefixes' => $prefixes]);
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a list gets its own address in a language, its entries move along and the old addresses lead on', function (): void {
    ($this->save)(['type:post' => ['en' => 'news'], 'taxonomy:category' => ['en' => 'category']])->assertSessionHasNoErrors()->assertRedirect();

    expect(app(ListPrefixes::class)->all())->toBe(['type:post' => ['en' => 'news'], 'taxonomy:category' => ['en' => 'category']])
        ->and($this->english->fresh()->path)->toBe('/news/first-post')
        ->and($this->post->fresh()->path)->toBe('/blog/elso-bejegyzes')
        ->and(app(PublicUrls::class)->term(app(SchemaRepository::class)->get()->taxonomy('category'), 'hirek', 'en'))->toBe('/en/category/hirek');

    $this->get('/en/news')->assertOk()->assertSee('First post');
    $this->get('/en/news/first-post')->assertOk();
    $this->get('/en/blog')->assertStatus(301)->assertRedirect('/en/news');
    $this->get('/en/blog/first-post')->assertRedirect('/en/news/first-post');
    $this->get('/blog')->assertOk()->assertSee('Első bejegyzés');
    $this->get('/sitemap.xml')->assertSee('/en/news</loc>', false)->assertSee('/en/news/first-post</loc>', false);
});

test('going back to the default address, the old rule goes and the other one leads back', function (): void {
    ($this->save)(['type:post' => ['en' => 'news']]);
    ($this->save)(['type:post' => ['en' => '']])->assertSessionHasNoErrors();

    expect($this->english->fresh()->path)->toBe('/blog/first-post');
    $this->get('/en/blog')->assertOk()->assertSee('First post');
    $this->get('/en/news')->assertRedirect('/en/blog');
});

test('two lists or a list and a page cannot share an address, and only lower case words are taken', function (): void {
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'News', $this->admin, locale: 'en');
    $page->forceFill(['path' => '/hirek-oldal'])->save();

    ($this->save)(['type:post' => ['en' => 'kategoria']])->assertSessionHasErrors('prefixes.taxonomy:category.en');
    ($this->save)(['type:post' => ['en' => 'hirek-oldal']])->assertSessionHasErrors('prefixes.type:post.en');
    ($this->save)(['type:post' => ['en' => 'Hírek!']])->assertSessionHasErrors('prefixes.type:post.en');
    expect(app(ListPrefixes::class)->all())->toBe([]);

    ($this->save)(['type:post' => ['en' => 'news']], User::factory()->role(Role::EDITOR)->create())->assertForbidden();
});
