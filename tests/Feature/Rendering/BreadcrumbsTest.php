<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->crumbs = ['id' => 'crumb1', 'type' => 'breadcrumbs', 'settings' => [], 'style' => []];
    $this->make = function (string $type, string $title, array $changes = [], ?Entry $parent = null): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer, $parent);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'blocks' => [$this->crumbs], ...$changes]);
        $entry->save();

        return $entry->fresh();
    };
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a page shows the way to it: the home page, the pages above it, then itself', function (): void {
    $parent = ($this->make)('page', 'Rólunk');
    $draft = ($this->make)('page', 'Titkos rész', ['status' => EntryStatus::Draft], $parent);
    $child = ($this->make)('page', 'Csapat & társak', [], $draft);

    $this->get($child->path)->assertOk()->assertSee(
        '<nav class="b-breadcrumbs e-crumb1" data-separator="slash" aria-label="Morzsamenü"><ol class="b-crumbs">'
        .'<li><a href="/">Kezdőlap</a></li><li><a href="/rolunk">Rólunk</a></li><li><span aria-current="page">Csapat &amp; társak</span></li></ol></nav>',
        false,
    );

    // What a search engine is told is the same way.
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', (string) $this->get($child->path)->getContent(), $match);
    $list = collect(json_decode($match[1], true)['@graph'])->firstWhere('@type', 'BreadcrumbList');

    expect(array_column($list['itemListElement'], 'name'))->toBe([app(Settings::class)->string('site.name'), 'Rólunk', 'Csapat & társak'])
        ->and($list['itemListElement'][1]['item'])->toBe(url('/rolunk'));
});

test('an entry of a type with an archive goes through it; the home page has no way to show', function (): void {
    $reference = ($this->make)('referencia', 'Pék Kft.');
    // A reference has no builder content of its own: its template draws it.
    ($this->make)('type_template', 'Referencia', ['fields' => ['kind' => 'single', 'for_type' => 'referencia']]);
    $home = ($this->make)('page', 'Nyitólap');
    app(Settings::class)->set(['content.home' => $home->id]);

    $this->get($reference->path)->assertOk()
        ->assertSee('<li><a href="/">Kezdőlap</a></li><li><a href="/referenciak">Referenciák</a></li><li><span aria-current="page">Pék Kft.</span></li>', false);
    $this->get('/')->assertOk()->assertSee('Nyitólap')->assertDontSee('<nav class="b-breadcrumbs', false);
});

test('a list shows its own name; the home item can be renamed or left out', function (): void {
    ($this->make)('referencia', 'Pék Kft.');
    ($this->make)('type_template', 'Referenciák listája', [
        'fields' => ['kind' => 'archive', 'for_type' => 'referencia'],
        'blocks' => [
            ['id' => 'crumb1', 'type' => 'breadcrumbs', 'settings' => ['home' => 'Főoldal', 'separator' => 'chevron'], 'style' => []],
            ['id' => 'crumb2', 'type' => 'breadcrumbs', 'settings' => ['show_home' => false], 'style' => []],
        ],
    ]);

    $this->get('/referenciak')->assertOk()
        ->assertSee('data-separator="chevron" aria-label="Morzsamenü"><ol class="b-crumbs"><li><a href="/">Főoldal</a></li><li><span aria-current="page">Referenciák</span></li></ol>', false)
        ->assertSee('e-crumb2" data-separator="slash" aria-label="Morzsamenü"><ol class="b-crumbs"><li><span aria-current="page">Referenciák</span></li></ol>', false);
});

test('the canvas shows the way to the page edited, and a sample where there is no page', function (): void {
    $parent = ($this->make)('page', 'Rólunk');
    $child = ($this->make)('page', 'Csapat', [], $parent);
    $header = ($this->make)('header', 'Fejléc');
    $this->actingAs($this->developer);

    $this->get("/admin/builder/page/{$child->id}")->assertInertia(fn ($inertia) => $inertia
        ->where('breadcrumbs', '<li><a href="/rolunk">Rólunk</a></li><li><span aria-current="page">Csapat</span></li>'));
    $this->get("/admin/builder/header/{$header->id}")->assertInertia(fn ($inertia) => $inertia
        ->where('breadcrumbs', '<li><a href="#">Szülőoldal</a></li><li><span aria-current="page">Oldal címe</span></li>'));
});
