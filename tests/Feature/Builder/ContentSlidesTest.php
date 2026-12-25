<?php

declare(strict_types=1);

use App\Builder\Elements\ElementScripts;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Media\Models\Media;
use App\Media\Models\MediaFolder;
use App\Media\Models\MediaKind;
use App\Media\Models\MediaStatus;
use Illuminate\Support\Facades\File;

/*
 * The content slides element (D-143). What every layout draws is in the
 * shared samples (tests/fixtures/builder/83 and 84); here: where the server
 * takes the content from, and what is saved.
 */
beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $type, string $title, array $changes = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes])->save();

        return $entry->fresh();
    };
    $this->slides = fn (array $settings, array $children = []): array => ['id' => 'sld001', 'type' => 'content-slides', 'settings' => $settings, 'style' => [], 'children' => $children];
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('slides made of entries show the published ones, each linked, in any layout', function (): void {
    foreach (['Első hír' => 3, 'Második hír' => 2, 'Harmadik hír' => 1] as $title => $days) {
        ($this->make)('post', $title, ['published_at' => now()->subDays($days)]);
    }
    ($this->make)('post', 'Piszkozat', ['status' => EntryStatus::Draft]);
    ($this->make)('post', 'Jövőbeli', ['published_at' => now()->addDay()]);
    $page = ($this->make)('page', 'Diák', ['blocks' => [
        // A page number would hide the rest: slides have none, whatever the query says.
        ($this->slides)(['source' => 'query', 'layout' => 'steps', 'query' => ['source' => 'post', 'order' => 'newest', 'limit' => 2, 'paginate' => true]], [
            ['id' => 'own001', 'type' => 'content-slide', 'settings' => ['heading' => 'Kézi tétel'], 'style' => []],
        ]),
    ]]);

    $html = (string) $this->get($page->path)->assertOk()->getContent();

    expect(substr_count($html, 'b-content-slide e-sld001x'))->toBe(2)
        ->and(strpos($html, 'Harmadik hír'))->toBeLessThan(strpos($html, 'Második hír'))
        ->and($html)->toContain('data-cs="steps"')->toContain('aria-label="Elolvasom: Harmadik hír"')
        ->not->toContain('Első hír')->not->toContain('Piszkozat')->not->toContain('Jövőbeli')
        // Kept in the builder, but not shown while the entries are.
        ->not->toContain('Kézi tétel')->not->toContain('b-pagination')
        // The script comes with the element, without its comments.
        ->toContain('[data-cms-slides]')->not->toContain('// The content slides element');

    $plain = ($this->make)('page', 'Nélküle', ['blocks' => [['id' => 'txt001', 'type' => 'text', 'settings' => ['text' => 'Szöveg'], 'children' => []]]]);
    expect((string) $this->get($plain->path)->getContent())->not->toContain('[data-cms-slides]');
});

test('slides made of a folder show its pictures, never those of a protected one', function (): void {
    $folder = MediaFolder::query()->forceCreate(['name' => 'Partnerek']);
    $picture = fn (string $name, bool $protected = false): Media => Media::query()->forceCreate([
        'path' => "2026/12/{$name}.png", 'filename' => "{$name}.png", 'original_name' => "{$name}.png", 'extension' => 'png', 'mime' => 'image/png', 'kind' => MediaKind::Image,
        'size' => 1, 'checksum' => hash('sha256', $name), 'status' => MediaStatus::Ready, 'variants' => [], 'folder_id' => $folder->id, 'protected' => $protected, 'alt' => ['hu' => ucfirst($name)],
    ]);
    $picture('alma');
    $picture('barack');
    $picture('titkos', protected: true);
    $page = ($this->make)('page', 'Logók', ['blocks' => [($this->slides)(['source' => 'folder', 'folder' => $folder->id, 'order' => 'za', 'layout' => 'logo-wall'])]]);

    $html = (string) $this->get($page->path)->assertOk()->getContent();

    expect(substr_count($html, 'class="b-cs-logo"'))->toBe(2)
        ->and(strpos($html, 'alt="Barack"'))->toBeLessThan(strpos($html, 'alt="Alma"'))
        ->and($html)->not->toContain('titkos');
});

test('slides made of a repeater field show its rows in the template of the type', function (): void {
    $shown = ($this->make)('referencia', 'Pékség', ['fields' => ['eredmenyek' => [['szam' => '120 db', 'szoveg' => 'elégedett ügyfél'], ['szam' => '4 nap', 'szoveg' => 'átfutás']]]]);
    ($this->make)('type_template', 'Referencia', ['fields' => ['kind' => 'single', 'for_type' => 'referencia'], 'blocks' => [
        ($this->slides)(['source' => 'rows', 'rows' => ['dynamic' => 'fields.eredmenyek'], 'layout' => 'deck', 'level' => 'h2']),
    ]]);

    $this->get($shown->path)->assertOk()
        ->assertSee('<h2 class="b-cs-heading">120 db</h2><div class="b-cs-more"><div class="b-cs-text"><p>elégedett ügyfél</p></div>', false)
        ->assertSee('<h2 class="b-cs-heading">4 nap</h2>', false);
});

test('only a known part of the data can fill in a slide, and the canvas gets the entries and the pictures', function (): void {
    $this->actingAs($this->developer);
    ($this->make)('post', 'Hír');
    $page = ($this->make)('page', 'Mentés');
    $settings = ['source' => 'query', 'query' => ['source' => 'post', 'limit' => 3], 'layout' => 'tiles-bento', 'heading_from' => 'fields.alcim', 'text_from' => 'none', 'image_from' => '<script>', 'link_from' => ['x'], 'box_color' => 'red;}', 'level' => 'h1'];

    $this->putJson("/admin/builder/page/{$page->id}", ['blocks' => [($this->slides)($settings)]])->assertOk();
    $saved = $page->fresh()->blocks[0]['settings'];

    expect($saved)->toMatchArray(['source' => 'query', 'layout' => 'tiles-bento', 'heading_from' => 'fields.alcim', 'text_from' => 'none'])
        ->not->toHaveKeys(['image_from'])->not->toHaveKeys(['link_from'])->not->toHaveKeys(['box_color'])->not->toHaveKeys(['level']);

    $this->postJson('/admin/builder-queries', ['blocks' => $page->fresh()->blocks])->assertOk()
        ->assertJsonPath('queries.sld001.items.0.title.value', 'Hír');
});

test('the script of the slides is whole after its comments are taken out', function (): void {
    $script = ElementScripts::inline('content-slides');

    expect($script)->toStartWith('(function () {')->toEndWith('})();')->not->toMatch('/^\s*\/\//m')
        ->and(substr_count($script, '{'))->toBe(substr_count($script, '}'));
});
