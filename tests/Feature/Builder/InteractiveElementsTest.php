<?php

declare(strict_types=1);

use App\Builder\Blocks\BlockValidator;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->page = fn (array $blocks): Entry => tap(
        app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'GYIK', User::factory()->developer()->create()),
        fn (Entry $entry) => $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'slug' => 'gyik', 'path' => '/gyik', 'blocks' => $blocks])->save(),
    );
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('an icon is kept only if it is in the set', function (): void {
    $validator = app(BlockValidator::class);
    $clean = $validator->validate([
        ['id' => 'ico001', 'type' => 'icon', 'settings' => ['icon' => 'heart'], 'children' => []],
        ['id' => 'ico002', 'type' => 'icon', 'settings' => ['icon' => '<script>'], 'children' => []],
    ]);

    // Empty settings come back as an object (JSON {}).
    expect((array) $clean[0]['settings'])->toBe(['icon' => 'heart'])
        ->and((array) $clean[1]['settings'])->toBe([]);
});

test('a FAQ accordion tells search engines its questions; the tabs get their script only where they are', function (): void {
    ($this->page)([
        ['id' => 'acc001', 'type' => 'accordion', 'settings' => ['faq' => true], 'children' => [
            ['id' => 'acc002', 'type' => 'accordion-item', 'settings' => ['summary' => 'Mennyibe kerül?'], 'children' => [
                ['id' => 'acc003', 'type' => 'richtext', 'settings' => ['html' => '<p>Ajánlatot <strong>adunk</strong>.</p>'], 'children' => []],
            ]],
        ]],
        ['id' => 'tab001', 'type' => 'tabs', 'settings' => [], 'children' => [
            ['id' => 'tab002', 'type' => 'tab', 'settings' => ['name' => 'Leírás'], 'children' => []],
        ]],
    ]);

    $html = $this->get('/gyik')->assertOk()->getContent();

    expect($html)->toContain('"@type":"FAQPage"')
        ->toContain('"name":"Mennyibe kerül?"')
        ->toContain('"text":"Ajánlatot adunk."')
        ->toContain("querySelectorAll('[data-cms-tabs]')")
        ->toContain('<details class="b-accordion-item e-acc002">');

    Entry::query()->first()?->forceFill(['blocks' => [['id' => 'acc001', 'type' => 'accordion', 'settings' => [], 'children' => []]]])->save();
    File::deleteDirectory(config()->string('cms.page_cache'));
    $plain = $this->get('/gyik')->getContent();
    expect($plain)->not->toContain('FAQPage')->not->toContain('data-cms-tabs]');
});

test('a slider and a popup get their scripts only where they are', function (): void {
    ($this->page)([
        ['id' => 'sld001', 'type' => 'slider', 'settings' => ['autoplay' => '5s'], 'children' => [
            ['id' => 'sld002', 'type' => 'block', 'settings' => [], 'children' => []],
        ]],
        ['id' => 'pop001', 'type' => 'popup', 'settings' => ['trigger' => 'delay', 'delay' => '10s'], 'children' => []],
    ]);

    $html = $this->get('/gyik')->assertOk()->getContent();
    expect($html)->toContain("querySelectorAll('[data-cms-slider]')")
        ->toContain("querySelectorAll('dialog[data-cms-popup]')")
        ->toContain('<dialog class="b-popup e-pop001" data-cms-popup="pop001" data-trigger="delay" data-delay="10s" data-scroll="50%" data-frequency="once"')
        // The canvas-only rule shows a closed popup in the builder, not on the page.
        ->not->toContain('data-bid=');
});
