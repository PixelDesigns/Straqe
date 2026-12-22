<?php

declare(strict_types=1);

use App\Content\Entries\EntryLock;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryRevision;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use App\Media\Models\MediaStatus;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    File::delete(config()->string('cms.robots_file'));
    config(['app.url' => 'https://pelda.hu']);
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $type, string $title, array $changes = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes]);
        $entry->save();

        return $entry->fresh();
    };
    $this->image = fn (): Media => Media::query()->forceCreate([
        'path' => '2026/12/kep.jpg', 'filename' => 'kep.jpg', 'original_name' => 'kep.jpg', 'extension' => 'jpg',
        'mime' => 'image/jpeg', 'kind' => MediaKind::Image, 'size' => 10, 'width' => 1200, 'height' => 630,
        'checksum' => str_repeat('b', 64), 'status' => MediaStatus::Ready, 'variants' => [], 'alt' => ['hu' => 'Csapatkép'],
    ]);
    // Like the editor: everything is sent, with a few changes.
    $this->save = fn (Entry $entry, array $changes = []) => $this->put("/admin/content/{$entry->type}/{$entry->id}", [
        'title' => $entry->title, 'slug' => $entry->slug, 'parent_id' => $entry->parent_id,
        'status' => 'published', 'published_at' => null, 'terms' => [], 'fields' => [], ...$changes,
    ]);
});

afterEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    File::delete(config()->string('cms.robots_file'));
});

test('the SEO panel is saved with the entry, kept in its history, the canonical address is the developer\'s', function (): void {
    $page = ($this->make)('page', 'Rólunk');
    $image = ($this->image)();
    $this->actingAs($this->developer);

    ($this->save)($page, ['seo' => ['title' => '  Kik  vagyunk ', 'description' => 'Pék csapat', 'image' => $image->id, 'noindex' => true, 'canonical' => 'https://masik.hu/rolunk']])
        ->assertSessionHasNoErrors();
    expect($page->fresh()->seo)->toBe(['title' => 'Kik vagyunk', 'description' => 'Pék csapat', 'image' => $image->id, 'noindex' => true, 'canonical' => 'https://masik.hu/rolunk'])
        ->and(EntryRevision::query()->where('entry_id', $page->id)->latest('id')->first()->snapshot['seo']['title'])->toBe('Kik vagyunk');

    app(EntryLock::class)->release($page->fresh(), $this->developer);
    $this->actingAs(User::factory()->create());
    ($this->save)($page->fresh(), ['seo' => ['title' => 'Ügyfél címe', 'canonical' => 'https://rossz.hu']])->assertSessionHasNoErrors();
    expect($page->fresh()->seo)->toBe(['title' => 'Ügyfél címe', 'canonical' => 'https://masik.hu/rolunk']);

    $this->actingAs($this->developer)->get("/admin/content/page/{$page->id}")
        ->assertInertia(fn ($inertia) => $inertia->where('entry.values.seo.title', 'Ügyfél címe')->where('site.url', 'https://pelda.hu'));
});

test('a page tells search engines and shares about itself', function (): void {
    app(Settings::class)->set(['site.name' => 'Pixel Pékség']);
    $image = ($this->image)();
    $page = ($this->make)('page', 'Rólunk', ['seo' => ['description' => 'Kenyér hajnali háromtól.', 'image' => $image->id]]);

    $html = $this->get($page->path)->assertOk()->getContent();

    expect($html)->toContain('<title>Rólunk – Pixel Pékség</title>')
        ->toContain('<meta name="description" content="Kenyér hajnali háromtól.">')
        ->toContain('<link rel="canonical" href="https://pelda.hu/rolunk">')
        ->toContain('<meta property="og:image" content="https://pelda.hu/media/2026/12/kep.jpg">')
        ->toContain('<meta property="og:image:width" content="1200">')
        ->toContain('<meta property="og:locale" content="hu_HU">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">')
        ->not->toContain('name="robots"');

    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);
    $graph = collect(json_decode($match[1], true)['@graph'])->keyBy('@type');
    expect($graph['WebSite']['name'])->toBe('Pixel Pékség')
        ->and($graph['WebPage']['url'])->toBe('https://pelda.hu/rolunk')
        ->and($graph['BreadcrumbList']['itemListElement'][1]['name'])->toBe('Rólunk');
});

test('a post is an article with its author and date, its description comes from its text', function (): void {
    $post = ($this->make)('post', 'Új kemence', ['search_text' => str_repeat('Ropogós kenyér minden reggel. ', 10)]);

    $html = $this->get($post->path)->assertOk()->getContent();
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);
    $article = collect(json_decode($match[1], true)['@graph'])->firstWhere('@type', 'Article');
    preg_match('#<meta name="description" content="([^"]*)">#', $html, $description);

    expect($article['headline'])->toBe('Új kemence')
        ->and($article['author']['name'])->toBe($this->developer->name)
        ->and(mb_strlen(html_entity_decode($description[1])))->toBeLessThanOrEqual(160)
        ->and($html)->toContain('<meta property="og:type" content="article">')
        ->toContain('<link rel="alternate" type="application/rss+xml"');
});

test('noindex keeps a page out of search engines and the sitemap', function (): void {
    $kept = ($this->make)('page', 'Kapcsolat');
    $hidden = ($this->make)('page', 'Köszönjük', ['seo' => ['noindex' => true]]);
    ($this->make)('page', 'Piszkozat', ['status' => EntryStatus::Draft]);
    ($this->make)('page', 'Védett', ['password' => Hash::make('titok')]);
    ($this->make)('referencia', 'Pék Kft.');

    $this->get($hidden->path)->assertSee('<meta name="robots" content="noindex">', false);

    $sitemap = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
    expect($sitemap)->toContain('<loc>https://pelda.hu/kapcsolat</loc>')
        ->toContain('<loc>https://pelda.hu/referenciak</loc>')
        ->toContain('<loc>https://pelda.hu/referenciak/pek-kft</loc>')
        ->not->toContain('koszonjuk')->not->toContain('piszkozat')->not->toContain('vedett');
    expect(simplexml_load_string($sitemap))->not->toBeFalse();
});

test('hiding the site from search engines changes every page, the sitemap and robots.txt', function (): void {
    $page = ($this->make)('page', 'Kapcsolat');
    Artisan::call('migrate', ['--force' => true]);

    expect(File::get(config()->string('cms.robots_file')))->toBe("User-agent: *\nDisallow:\n\nSitemap: https://pelda.hu/sitemap.xml\n");

    app(Settings::class)->set(['seo.hidden' => true]);

    expect(File::get(config()->string('cms.robots_file')))->toBe("User-agent: *\nDisallow: /\n");
    $this->get($page->path)->assertSee('<meta name="robots" content="noindex">', false);
    $this->get('/sitemap.xml')->assertNotFound();
});

test('AI models can be kept from learning, the AI search engines still read the site', function (): void {
    Artisan::call('migrate', ['--force' => true]);
    app(Settings::class)->set(['seo.ai_training' => false]);
    $robots = File::get(config()->string('cms.robots_file'));

    expect($robots)->toStartWith("User-agent: *\nDisallow:\n")
        ->toContain("User-agent: GPTBot\nDisallow: /\n")
        ->toContain("User-agent: ClaudeBot\nDisallow: /\n")
        ->toContain("User-agent: Google-Extended\nDisallow: /\n")
        ->not->toContain('OAI-SearchBot')->not->toContain('Claude-SearchBot')
        ->toEndWith("Sitemap: https://pelda.hu/sitemap.xml\n");

    app(Settings::class)->set(['seo.ai_training' => true]);
    expect(File::get(config()->string('cms.robots_file')))->not->toContain('GPTBot');
});

test('llms.txt sums up the site in Markdown when switched on', function (): void {
    app(Settings::class)->set(['site.name' => 'Pixel [Pékség]', 'seo.description' => 'Kenyér hajnalban.']);
    ($this->make)('page', 'Kapcsolat', ['seo' => ['description' => 'Írj nekünk.']]);
    ($this->make)('page', 'Köszönjük', ['seo' => ['noindex' => true]]);
    ($this->make)('referencia', 'Pék Kft.', ['search_text' => 'Új kemence a pékségben.']);

    $this->get('/llms.txt')->assertNotFound();

    app(Settings::class)->set(['seo.llms_txt' => true]);
    $text = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

    expect($text)->toStartWith("# Pixel (Pékség)\n\n> Kenyér hajnalban.\n")
        ->toContain("## Oldalak\n\n- [Kapcsolat](https://pelda.hu/kapcsolat): Írj nekünk.")
        ->toContain('- [Pék Kft.](https://pelda.hu/referenciak/pek-kft): Új kemence a pékségben.')
        ->not->toContain('Köszönjük');

    app(Settings::class)->set(['seo.hidden' => true]);
    $this->get('/llms.txt')->assertNotFound();
});

test('the blog has an RSS feed of its latest posts', function (): void {
    ($this->make)('post', 'Régi hír', ['published_at' => now()->subDays(2), 'search_text' => 'Régi szöveg']);
    ($this->make)('post', 'Friss & ropogós', ['published_at' => now()->subDay(), 'search_text' => 'Új szöveg']);
    ($this->make)('post', 'Piszkozat', ['status' => EntryStatus::Draft]);

    $feed = $this->get('/blog/feed')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')->getContent();
    $rss = simplexml_load_string($feed);

    expect($rss)->not->toBeFalse()
        ->and((string) $rss->channel->item[0]->title)->toBe('Friss & ropogós')
        ->and((string) $rss->channel->item[0]->link)->toBe('https://pelda.hu/blog/friss-ropogos')
        ->and(count($rss->channel->item))->toBe(2);
});

test('the SEO settings are for those who change the general settings', function (): void {
    $image = ($this->image)();
    $this->actingAs($this->developer)->put('/admin/site/seo', ['description' => 'Pékség Pesten', 'image' => $image->id, 'logo' => strtolower((string) Str::ulid()), 'hidden' => false])
        ->assertSessionHasNoErrors();

    expect(app(Settings::class)->string('seo.description'))->toBe('Pékség Pesten')
        ->and(app(Settings::class)->string('seo.image'))->toBe($image->id)
        ->and(app(Settings::class)->string('seo.logo'))->toBe('');

    $this->actingAs(User::factory()->role(Role::EDITOR)->create())->get('/admin/site/seo')->assertForbidden();
});

test('a page whose original is elsewhere is not in the sitemap', function (): void {
    ($this->make)('page', 'Átvett', ['seo' => ['canonical' => 'https://masik.hu/eredeti']]);
    ($this->make)('page', 'Saját', ['seo' => ['canonical' => 'https://pelda.hu/sajat']]);

    expect($this->get('/sitemap.xml')->getContent())->toContain('/sajat</loc>')->not->toContain('/atvett</loc>');
});

test('the icon of the site is in the head of every page', function (): void {
    $page = ($this->make)('page', 'Rólunk');
    $this->get($page->path)->assertSee('<link rel="icon" href="data:,">', false);

    $image = ($this->image)();
    $this->actingAs($this->developer)->put('/admin/site/seo', ['description' => '', 'image' => null, 'logo' => null, 'icon' => $image->id, 'hidden' => false])->assertSessionHasNoErrors();
    app()->terminate();
    $this->get($page->path)->assertSee('/media/2026/12/kep.jpg', false)->assertDontSee('href="data:,"', false);
});
