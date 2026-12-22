<?php

declare(strict_types=1);

use App\Builder\Blocks\BlockValidator;
use App\Builder\Blocks\ClientTree;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteTime;
use App\Rendering\Cache\PageCache;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->page = fn (array $blocks): Entry => tap(
        app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Akció', User::factory()->developer()->create()),
        fn (Entry $entry) => $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'slug' => 'akcio', 'path' => '/akcio', 'blocks' => $blocks])->save(),
    );
    $this->text = fn (string $id, string $text, array $conditions): array => ['id' => $id, 'type' => 'text', 'settings' => ['text' => $text], 'conditions' => $conditions, 'children' => []];
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('only well-formed conditions are kept', function (): void {
    $clean = app(BlockValidator::class)->validate([
        ($this->text)('cnd001', 'A', [
            ['kind' => 'language', 'locales' => ['hu', 'HU', '<x>']],
            ['kind' => 'date', 'from' => '2026-12-24T00:00', 'to' => 'holnap'],
            ['kind' => 'field', 'key' => 'fields.price', 'op' => 'weird'],
            ['kind' => 'script'],
        ]),
    ]);

    expect($clean[0]['conditions'])->toBe([
        ['kind' => 'language', 'locales' => ['hu']],
        ['kind' => 'date', 'from' => '2026-12-24T00:00', 'to' => ''],
        ['kind' => 'field', 'key' => 'fields.price', 'op' => 'filled'],
    ]);
});

test('a date condition hides the element outside its time, and the stored page goes when it flips', function (): void {
    $this->travelTo(now()->startOfMinute());
    $time = app(SiteTime::class);
    $later = $time->toInput(now()->addHours(2));
    ($this->page)([
        ($this->text)('cnd001', 'Karácsonyi akció', [['kind' => 'date', 'from' => $later, 'to' => '']]),
        ($this->text)('cnd002', 'Mindig', []),
    ]);

    expect($this->get('/akcio')->getContent())->toContain('Mindig')->not->toContain('Karácsonyi akció');
    $cache = app(PageCache::class);
    expect($cache->count())->toBe(1)
        ->and($cache->clearIfExpired($time->toInput(now())))->toBeFalse();

    $this->travel(2)->hours();
    expect($cache->clearIfExpired($time->toInput(now())))->toBeTrue()
        ->and($cache->count())->toBe(0)
        ->and($this->get('/akcio')->getContent())->toContain('Karácsonyi akció');
});

test('a language condition shows the element only in its languages', function (): void {
    app(Settings::class)->set(['languages.others' => ['en']]);
    ($this->page)([
        ($this->text)('cnd001', 'Magyar ajánlat', [['kind' => 'language', 'locales' => ['hu']]]),
        ($this->text)('cnd002', 'English offer', [['kind' => 'language', 'locales' => ['en']]]),
    ]);

    expect($this->get('/akcio')->getContent())->toContain('Magyar ajánlat')->not->toContain('English offer');
});

test('a client cannot change or remove the conditions', function (): void {
    $stored = [($this->text)('cnd001', 'Régi', [['kind' => 'language', 'locales' => ['hu']]])];
    $sent = [['id' => 'cnd001', 'type' => 'text', 'settings' => ['text' => 'Új'], 'children' => []]];

    $merged = app(ClientTree::class)->merge($stored, $sent, []);

    expect($merged[0]['conditions'])->toBe([['kind' => 'language', 'locales' => ['hu']]])
        ->and($merged[0]['settings']['text'])->toBe('Új');
});

test('an animation is kept only with known values, and the page gets its script and early mark only then', function (): void {
    $clean = app(BlockValidator::class)->validate([
        ['id' => 'anm001', 'type' => 'text', 'settings' => ['text' => 'A'], 'animation' => ['type' => 'slide-up', 'duration' => '5000', 'repeat' => 'yes'], 'children' => []],
        ['id' => 'anm002', 'type' => 'text', 'settings' => ['text' => 'B'], 'animation' => ['type' => 'explode'], 'children' => []],
    ]);
    expect($clean[0]['animation'])->toBe(['type' => 'slide-up', 'duration' => '600', 'delay' => '0', 'repeat' => false, 'stagger' => '0', 'strength' => '2'])
        ->and($clean[1])->not->toHaveKey('animation');

    ($this->page)([['id' => 'anm001', 'type' => 'text', 'settings' => ['text' => 'Beúszik'], 'animation' => ['type' => 'fade'], 'children' => []]]);
    $html = $this->get('/akcio')->getContent();
    expect($html)->toContain("classList.add('cms-anim')")
        ->toContain("querySelectorAll('[data-cms-animate]')")
        ->toContain('data-cms-animate="fade" data-cms-duration="600" data-cms-delay="0"');

    Entry::query()->first()?->forceFill(['blocks' => [($this->text)('txt001', 'Nyugodt', [])]])->save();
    File::deleteDirectory(config()->string('cms.page_cache'));
    expect($this->get('/akcio')->getContent())->not->toContain("classList.add('cms-anim')");
});
