<?php

declare(strict_types=1);

use App\Builder\Blocks\BlockValidator;
use App\Builder\Rendering\Animation;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->make = fn (string $type, string $title, array $attributes = []): Entry => tap(
        app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer),
        fn (Entry $entry) => $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$attributes])->save(),
    );
    $this->text = fn (string $id, string $text, array $more = []): array => ['id' => $id, 'type' => 'text', 'settings' => ['text' => $text], 'children' => [], ...$more];
    $this->page = fn (array $blocks = []): Entry => ($this->make)('page', 'Akció', ['slug' => 'akcio', 'path' => '/akcio', 'blocks' => $blocks === [] ? [($this->text)('txt001', 'Az oldal')] : $blocks]);
    $this->html = function (): string {
        File::deleteDirectory(config()->string('cms.page_cache'));

        return (string) $this->get('/akcio')->assertOk()->getContent();
    };
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a popup of the site comes after the footer of every page it is for, with its rules', function (): void {
    ($this->page)();
    $popup = ($this->make)('popup', 'Hírlevél', ['slug' => 'hirlevel', 'blocks' => [($this->text)('pop001', 'Iratkozz fel!')],
        'fields' => ['trigger' => 'scroll', 'scroll' => '75%', 'frequency' => 'week', 'position' => 'corner', 'device' => 'desktop']]);
    $html = ($this->html)();

    expect($html)->toContain('data-trigger="scroll" data-delay="5s" data-scroll="75%" data-frequency="week" data-position="corner" data-device="desktop" data-name="hirlevel" aria-label="Hírlevél"')
        ->toContain('Iratkozz fel!')
        ->toContain('a[href^="#popup-"]')
        // The element's own style and the content's come with it; never the element's own button.
        ->toContain('.b-popup{')
        ->not->toContain('class="b-popup-open"')
        ->and(strpos($html, 'Iratkozz fel!'))->toBeGreaterThan(strpos($html, '</main>'));

    // Only for posts: not on a page.
    $popup->forceFill(['fields' => [...$popup->fields, 'conditions' => ['post']]])->save();
    expect(($this->html)())->not->toContain('Iratkozz fel!');

    // A draft and an empty one stay out; without a trigger of its own it opens by itself.
    $popup->forceFill(['fields' => ['trigger' => 'button'], 'status' => EntryStatus::Draft])->save();
    expect(($this->html)())->not->toContain('<dialog');
    $popup->forceFill(['status' => EntryStatus::Published])->save();
    expect(($this->html)())->toContain('data-trigger="delay"');
    $popup->forceFill(['blocks' => []])->save();
    expect(($this->html)())->not->toContain('<dialog');
});

test('a popup can be for chosen pages, for chosen types, or for both', function (): void {
    $page = ($this->page)();
    $other = ($this->make)('page', 'Másik', ['slug' => 'masik', 'path' => '/masik', 'blocks' => [($this->text)('txt002', 'A másik oldal')]]);
    $see = fn (string $path): string => (string) $this->get($path)->assertOk()->getContent();
    $popup = ($this->make)('popup', 'Csak itt', ['slug' => 'csak-itt', 'blocks' => [($this->text)('pop001', 'Csak az akció oldalán')], 'fields' => ['pages' => [$page->id]]]);

    expect(($this->html)())->toContain('Csak az akció oldalán')
        ->and($see('/masik'))->not->toContain('Csak az akció oldalán');

    // With a type beside the pages: either is enough.
    $popup->forceFill(['fields' => ['pages' => [$other->id], 'conditions' => ['post']]])->save();
    File::deleteDirectory(config()->string('cms.page_cache'));
    $post = ($this->make)('post', 'Hír');

    expect($see('/masik'))->toContain('Csak az akció oldalán')
        ->and($see('/akcio'))->not->toContain('Csak az akció oldalán')
        ->and($see($post->fresh()->path))->toContain('Csak az akció oldalán');
});

test('a popup shows only in its time, and the stored pages go when the time comes', function (): void {
    ($this->page)();
    $stored = fn (int $hours): string => now()->addHours($hours)->utc()->format('Y-m-d\TH:i:s\Z');
    $popup = ($this->make)('popup', 'Karácsony', ['blocks' => [($this->text)('pop001', 'Ünnepi akció')], 'fields' => ['from' => $stored(2), 'until' => $stored(5)]]);

    expect(($this->html)())->not->toContain('Ünnepi akció')
        ->and(File::exists(config()->string('cms.page_cache').'/expires'))->toBeTrue();

    $popup->forceFill(['fields' => ['from' => $stored(-2), 'until' => $stored(5)]])->save();
    expect(($this->html)())->toContain('Ünnepi akció');

    $popup->forceFill(['fields' => ['from' => $stored(-5), 'until' => $stored(-2)]])->save();
    expect(($this->html)())->not->toContain('Ünnepi akció');
});

test('popups are for developers only', function (): void {
    $popup = ($this->make)('popup', 'Hírlevél');

    foreach ([Role::ADMIN, Role::EDITOR] as $role) {
        $this->actingAs(User::factory()->role($role)->withTwoFactor()->create());
        $this->get('/admin/content/popup')->assertForbidden();
        $this->get("/admin/content/popup/{$popup->id}")->assertForbidden();
        $this->get("/admin/builder/popup/{$popup->id}")->assertForbidden();
    }

    $this->actingAs($this->developer);
    $this->get('/admin/content/popup')->assertOk();
    $this->get("/admin/builder/popup/{$popup->id}")->assertOk();
});

test('a sticky header is wrapped, and the scroll script comes only where something needs it', function (): void {
    ($this->page)();
    $header = ($this->make)('header', 'Fejléc', ['blocks' => [($this->text)('hdr001', 'Logó')]]);
    $plain = ($this->html)();

    expect($plain)->toContain('Logó')->not->toContain('class="cms-header"')->not->toContain("toggle('cms-scrolled'");

    $header->forceFill(['fields' => ['sticky' => 'smart']])->save();
    expect(($this->html)())->toContain('<div class="cms-header" data-cms-sticky="smart"><p class="b-text e-hdr001">Logó</p></div>')
        ->toContain("toggle('cms-scrolled'");

    // The "after scrolling" state of a style alone asks for the script too.
    $header->forceFill(['fields' => ['sticky' => 'nonsense'], 'blocks' => [($this->text)('hdr001', 'Logó', ['style' => [':scrolled' => ['color' => '#000000']]])]])->save();
    expect(($this->html)())->not->toContain('class="cms-header"')
        ->toContain(':where(.cms-scrolled) .e-hdr001{color:#000000}')
        ->toContain("toggle('cms-scrolled'");
});

test('the scripts of the mobile panel, the slider and the animations come with their elements', function (): void {
    ($this->page)([
        ['id' => 'men001', 'type' => 'menu', 'settings' => ['mobile' => 'drawer-left', 'dropdown' => 'mega'], 'children' => []],
        ['id' => 'sld001', 'type' => 'slider', 'settings' => ['effect' => 'fade', 'endless' => true, 'thumbs' => true], 'children' => [($this->text)('sld002', 'Egy'), ($this->text)('sld003', 'Kettő')]],
        ($this->text)('anm001', 'Sorok', ['animation' => ['type' => 'lines']]),
        ($this->text)('anm002', 'Parallax', ['animation' => ['type' => 'scroll-parallax', 'strength' => '1']]),
    ]);
    $html = ($this->html)();

    expect($html)->toContain('data-dropdown="mega" data-mobile="drawer-left"')
        ->toContain("setAttribute('popover','manual')")
        ->toContain('data-effect="fade" data-loop data-thumbs')
        ->toContain('b-slider-thumb')
        ->toContain('data-cms-animate="lines"')
        ->toContain('window.cmsSplit = function')
        ->toContain('data-cms-scroll="parallax" data-cms-strength="1"')
        ->toContain('animation-timeline:view()');
});

test('an animation keeps only what its kind uses', function (): void {
    expect(Animation::attributes(['type' => 'zoom', 'stagger' => '200', 'repeat' => true]))->toBe(' data-cms-animate="zoom" data-cms-duration="600" data-cms-delay="0" data-cms-stagger="200" data-cms-repeat')
        ->and(Animation::attributes(['type' => 'lines', 'stagger' => '200']))->toBe(' data-cms-animate="lines" data-cms-duration="600" data-cms-delay="0"')
        ->and(Animation::attributes(['type' => 'scroll-fade', 'strength' => '7', 'delay' => '300']))->toBe(' data-cms-scroll="fade" data-cms-strength="2"')
        ->and(Animation::attributes(['type' => 'scroll', 'strength' => '1']))->toBe('');
});

test('a gallery keeps only files that exist, and a popup\'s text is no snippet', function (): void {
    $clean = app(BlockValidator::class)->validate([
        ['id' => 'gal001', 'type' => 'gallery', 'settings' => ['images' => ['01jfmedka00000000000000001', 'nonsense', 7, '01jfmedka00000000000000001', '01jfmedka00000000000000002'], 'columns' => '9'], 'children' => []],
        ['id' => 'gal002', 'type' => 'gallery', 'settings' => ['images' => ['dynamic' => 'fields.galeria']], 'children' => []],
        ['id' => 'sec001', 'type' => 'section', 'tag' => 'main', 'settings' => [], 'children' => []],
    ]);

    $settings = fn (int $index): array => (array) $clean[$index]['settings'];

    // None of these is in the media library: a deleted file leaves no hole in the gallery.
    expect($settings(0)['images'])->toBe([])
        ->and($settings(0))->not->toHaveKey('columns')
        ->and($settings(1)['images'])->toBe(['dynamic' => 'fields.galeria'])
        // The page has its <main> already: a second one may not be made.
        ->and($clean[2]['tag'] ?? 'section')->toBe('section');

    ($this->page)([['id' => 'pop001', 'type' => 'popup', 'settings' => [], 'children' => [($this->text)('pop002', 'Akció')]]]);
    expect(($this->html)())->toContain('<div class="b-popup-body" data-nosnippet>');
});
