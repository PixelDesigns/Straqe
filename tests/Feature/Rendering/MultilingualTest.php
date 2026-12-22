<?php

declare(strict_types=1);

use App\Content\Entries\EntryInput;
use App\Content\Entries\EntryService;
use App\Content\Locales;
use App\Content\Menus\MenuService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Rendering\Cache\PageCache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    app(Settings::class)->set(['languages.others' => ['en']]);
    $this->developer = User::factory()->developer()->create();
    $this->heading = fn (string $id, string $text): array => ['id' => $id, 'type' => 'heading', 'settings' => ['text' => $text], 'style' => []];
    $this->publish = fn (Entry $entry, array $changes = []): Entry => tap($entry, fn (Entry $entry) => $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes])->save())->fresh();
    $this->make = fn (string $type, string $title, array $changes = []): Entry => ($this->publish)(app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer), $changes);
    $this->translate = fn (Entry $entry, array $changes = []): Entry => ($this->publish)(app(EntryService::class)->translate($entry, 'en', $this->developer), $changes);
    $this->about = ($this->make)('page', 'Rólunk', ['blocks' => [($this->heading)('hu0001', 'Kik vagyunk')]]);
    $this->english = ($this->translate)($this->about, ['title' => 'About us', 'slug' => 'about-us', 'path' => '/about-us', 'blocks' => [($this->heading)('en0001', 'Who we are')]]);
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('each language has its own addresses, the default one without a prefix', function (): void {
    $this->get('/rolunk')->assertOk()->assertSee('Kik vagyunk')->assertSee('<html lang="hu">', false);
    $this->get('/en/about-us')->assertOk()->assertSee('Who we are')->assertSee('<html lang="en">', false)->assertSee('og:locale" content="en_US"', false);
    $this->get('/about-us')->assertNotFound();
    $this->get('/en/rolunk')->assertNotFound();
});

test('the head names every translation for search engines', function (): void {
    $base = rtrim(config()->string('app.url'), '/');

    $this->get('/en/about-us')
        ->assertSee('<link rel="canonical" href="'.$base.'/en/about-us">', false)
        ->assertSee('<link rel="alternate" hreflang="x-default" href="'.$base.'/rolunk">', false)
        ->assertSee('<link rel="alternate" hreflang="hu" href="'.$base.'/rolunk">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="'.$base.'/en/about-us">', false);
});

test('the home page is translated at the root of its language', function (): void {
    $home = ($this->make)('page', 'Főoldal', ['blocks' => [($this->heading)('home01', 'Üdv nálunk')]]);
    app(Settings::class)->set(['content.home' => $home->id]);

    $this->get('/en')->assertNotFound();

    $english = ($this->translate)($home, ['title' => 'Home', 'slug' => 'home', 'path' => '/home', 'blocks' => [($this->heading)('home02', 'Welcome')]]);

    $this->get('/')->assertOk()->assertSee('Üdv nálunk');
    $this->get('/en')->assertOk()->assertSee('Welcome');
    $this->get('/en/home')->assertRedirect('/en');
    expect(app(PublicUrls::class)->entry($english))->toBe('/en');
});

test('the language switcher leads to the translation, or else to that language\'s home', function (): void {
    $only = ($this->make)('page', 'Csak magyar', ['blocks' => [($this->heading)('only01', 'Magyarul')]]);
    ($this->make)('header', 'Fejléc', ['blocks' => [['id' => 'lang01', 'type' => 'language-switcher', 'settings' => ['show' => 'both'], 'style' => []]]]);

    $html = $this->get('/rolunk')->getContent();
    expect($html)->toContain('<a class="b-lang-link" href="/rolunk" hreflang="hu" lang="hu" aria-current="true"><span class="b-lang-code">HU</span><span class="b-lang-name">Magyar</span></a>')
        ->toContain('<a class="b-lang-link" href="/en/about-us" hreflang="en" lang="en"><span class="b-lang-code">EN</span><span class="b-lang-name">English</span></a>');

    expect($this->get($only->path)->getContent())->toContain('href="/en" hreflang="en"');
});

test('a menu shows the translation of its pages in the language drawn', function (): void {
    $menu = app(MenuService::class)->create('Fő menü', $this->developer);
    app(MenuService::class)->save($menu, [['kind' => 'entry', 'entry_id' => $this->about->id], ['kind' => 'archive', 'type_key' => 'post']], $this->developer);
    ($this->make)('header', 'Fejléc', ['blocks' => [['id' => 'nav001', 'type' => 'menu', 'settings' => ['menu' => $menu->id, 'collapse' => 'never'], 'style' => []]]]);

    expect($this->get('/en/about-us')->getContent())
        ->toContain('<a class="b-menu-link" href="/en/about-us" aria-current="page">About us</a>')
        ->toContain('<a class="b-menu-link" href="/en/blog">');
    expect($this->get('/rolunk')->getContent())->toContain('<a class="b-menu-link" href="/rolunk" aria-current="page">Rólunk</a>');
});

test('archives, search and feeds list the language of the address', function (): void {
    $post = ($this->make)('post', 'Magyar hír', ['search_text' => 'magyar hír']);
    ($this->translate)($post, ['title' => 'English news', 'slug' => 'english-news', 'path' => '/blog/english-news', 'search_text' => 'english news']);

    $this->get('/en/blog')->assertOk()->assertSee('English news')->assertDontSee('Magyar hír')->assertSee('href="/en/blog/english-news"', false);
    $this->get('/blog')->assertOk()->assertSee('Magyar hír')->assertDontSee('English news');
    // The words themselves are found by FULLTEXT, which sees no rows of an open transaction (tests/Feature/Update).
    $this->get('/en/kereses?q=news')->assertOk()->assertSee('Results for', false)->assertSee('<html lang="en">', false);

    $this->get('/en/blog/feed')->assertOk()->assertSee('/en/blog/english-news', false)->assertDontSee('Magyar hír')->assertSee('<language>en</language>', false);
    $this->get('/de/blog/feed')->assertNotFound();
});

test('the sitemap holds every language with its alternates', function (): void {
    $base = rtrim(config()->string('app.url'), '/');
    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

    expect($xml)->toContain('<loc>'.$base.'/rolunk</loc>')
        ->toContain('<loc>'.$base.'/en/about-us</loc>')
        ->toContain('<xhtml:link rel="alternate" hreflang="en" href="'.$base.'/en/about-us"/>')
        ->and(simplexml_load_string($xml))->not->toBeFalse();
});

test('the visitor reads the texts of the page in its language', function (): void {
    $this->english->forceFill(['password' => Hash::make('titok')])->save();

    $this->get('/en/about-us')->assertOk()->assertSee('This content is protected by a password.');
    $this->get('/en/nincs-ilyen')->assertNotFound()->assertSee('Page not found');
});

test('each language is stored apart in the page cache', function (): void {
    $this->get('/rolunk')->assertOk();
    $this->get('/en/about-us')->assertOk();

    expect(app(PageCache::class)->count())->toBe(2);
});

test('an old address leads to the new one within its language', function (): void {
    app(EntryService::class)->update($this->english, new EntryInput('About us', 'about-the-team', $this->english->fields, [], null, EntryStatus::Published, $this->english->published_at), $this->developer);

    $this->get('/en/about-us')->assertRedirect('/en/about-the-team');
    $this->get('/about-us')->assertNotFound();
});

test('without the further language its addresses are gone, the translations stay', function (): void {
    app(Settings::class)->set(['languages.others' => []]);

    $this->get('/en/about-us')->assertNotFound();
    expect(Entry::query()->whereKey($this->english->id)->exists())->toBeTrue();
});

test('a list leads to its pair in the other language, when there is something in it', function (): void {
    $base = rtrim(config()->string('app.url'), '/');
    $post = ($this->make)('post', 'Magyar hír');
    ($this->make)('header', 'Fejléc', ['blocks' => [['id' => 'lang01', 'type' => 'language-switcher', 'settings' => ['show' => 'both'], 'style' => []]]]);

    $this->get('/blog')->assertOk()->assertDontSee('hreflang="en" href="', false)->assertSee('href="/en" hreflang="en"', false);

    ($this->translate)($post, ['title' => 'English news', 'slug' => 'english-news', 'path' => '/blog/english-news']);
    $this->get('/blog')->assertSee('<link rel="alternate" hreflang="en" href="'.$base.'/en/blog">', false)->assertSee('href="/en/blog" hreflang="en"', false);
    $this->get('/en/kereses?q=news')->assertSee('href="/kereses?q=news" hreflang="hu"', false)->assertDontSee('<link rel="alternate" hreflang', false);
});

test('a translation kept out of the search engines is no alternate of the others', function (): void {
    $this->english->forceFill(['seo' => ['noindex' => true]])->save();

    $this->get('/rolunk')->assertOk()->assertDontSee('hreflang="en"', false);
    $this->get('/en/about-us')->assertOk()->assertDontSee('rel="alternate" hreflang', false);
    expect($this->get('/sitemap.xml')->getContent())->not->toContain('/en/about-us');
});

test('the way back from an unknown address and the built-in search stay in the language', function (): void {
    $this->get('/en/nincs-ilyen')->assertNotFound()->assertSee('href="/en"', false);
    $this->get('/en/kereses')->assertOk()->assertSee('action="/en/kereses"', false);
});

test('the privacy notice is linked in the language of the page, a draft never', function (): void {
    app(Settings::class)->set(['consent.privacy_page' => $this->about->id]);
    app(Locales::class)->use('en');
    expect(app(PublicUrls::class)->page('consent.privacy_page'))->toBe('/en/about-us');
    $this->english->forceFill(['status' => EntryStatus::Draft])->save();
    expect(app(PublicUrls::class)->page('consent.privacy_page'))->toBe('/rolunk');
    $this->about->forceFill(['status' => EntryStatus::Draft])->save();
    expect(app(PublicUrls::class)->page('consent.privacy_page'))->toBeNull();
});
