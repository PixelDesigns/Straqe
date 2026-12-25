<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use App\Media\Models\MediaStatus;
use Illuminate\Support\Facades\File;

/*
 * What a header is made of (D-144): the logo with another one on certain
 * pages, the reading time and progress, and a background video in any box.
 * The markup itself is in the shared samples (85 and 86).
 */
beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $type, string $title, array $blocks, ?Entry $parent = null): Entry {
        $service = app(EntryService::class);
        $entry = $service->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer, $parent);
        $service->saveBlocks($entry, $blocks, $this->developer);
        $service->setStatus($entry->fresh(), EntryStatus::Published, $this->developer);

        return $entry->fresh();
    };
    $this->picture = fn (string $name, MediaKind $kind = MediaKind::Image): Media => Media::query()->forceCreate([
        'path' => "2026/12/{$name}", 'filename' => $name, 'original_name' => $name, 'extension' => pathinfo($name, PATHINFO_EXTENSION),
        'mime' => $kind === MediaKind::Image ? 'image/png' : 'video/mp4', 'kind' => $kind, 'size' => 1, 'checksum' => hash('sha256', $name),
        'status' => MediaStatus::Ready, 'variants' => [], 'alt' => [],
    ]);
    $this->text = fn (int $words): array => [['id' => 'body01', 'type' => 'text', 'settings' => ['text' => trim(str_repeat('szó ', $words))], 'style' => []]];
});

test('one logo element shows another logo on the pages named, and on those under them', function (): void {
    [$main, $service, $all] = [($this->picture)('fo.png'), ($this->picture)('szolgaltatas.png'), ($this->picture)('bejegyzes.png')];
    $home = ($this->make)('page', 'Kapcsolat', ($this->text)(3));
    $parent = ($this->make)('page', 'Szolgáltatás', ($this->text)(3));
    $child = ($this->make)('page', 'Részlet', ($this->text)(3), $parent);
    $post = ($this->make)('post', 'Hír', ($this->text)(3));
    ($this->make)('header', 'Fejléc', [['id' => 'logo01', 'type' => 'logo', 'style' => [], 'settings' => [
        'image' => $main->id,
        'logos' => [
            ['image' => $service->id, 'pages' => [$parent->id], 'below' => true, 'alt' => 'Szolgáltatás logó'],
            ['image' => $all->id, 'types' => ['post']],
            ['image' => 'nem-fajl', 'pages' => [$home->id]],
        ],
    ]]]);

    $this->get("/{$home->path}")->assertOk()->assertSee('fo.png')->assertDontSee('szolgaltatas.png')->assertSee('href="/"', false);
    $this->get("/{$parent->path}")->assertOk()->assertSee('szolgaltatas.png')->assertSee('alt="Szolgáltatás logó"', false)->assertDontSee('fo.png');
    $this->get("/{$child->path}")->assertOk()->assertSee('szolgaltatas.png');
    $this->get('/'.ltrim((string) app(PublicUrls::class)->entry($post), '/'))->assertOk()->assertSee('bejegyzes.png');
});

test('a logo whose file is gone is not kept', function (): void {
    $picture = ($this->picture)('fo.png');
    $header = ($this->make)('header', 'Fejléc', []);
    $this->actingAs($this->developer)->putJson(route('builder.update', ['header', $header]), [
        'version' => $header->updated_at?->toIso8601String(),
        'blocks' => [['id' => 'logo01', 'type' => 'logo', 'style' => [], 'settings' => ['image' => $picture->id, 'logos' => [
            ['image' => '01jfmedka00000000000000009', 'types' => ['page']],
            ['image' => $picture->id, 'scrolled' => '01jfmedka00000000000000009', 'types' => ['page', 'Rossz kulcs'], 'below' => 'igen'],
        ]]]],
    ])->assertSuccessful();

    expect($header->fresh()->blocks[0]['settings']['logos'])->toBe([
        ['image' => $picture->id, 'scrolled' => '', 'alt' => '', 'url' => '', 'pages' => [], 'below' => false, 'types' => ['page']],
    ]);
});

test('the reading time is that of the content, not of the header and the footer', function (): void {
    $page = ($this->make)('page', 'Hosszú', ($this->text)(1000));
    $short = ($this->make)('page', 'Rövid', ($this->text)(5));
    ($this->make)('header', 'Fejléc', [
        ['id' => 'read01', 'type' => 'reading-time', 'settings' => [], 'style' => []],
        ['id' => 'prog01', 'type' => 'reading-progress', 'settings' => [], 'style' => []],
        ...array_map(fn (array $node): array => [...$node, 'id' => 'head01'], ($this->text)(900)),
    ]);

    $this->get("/{$page->path}")->assertOk()->assertSee('5 perc olvasás')->assertSee('data-cms-reading="content"', false)->assertSee('[data-cms-reading]', false);
    $this->get("/{$short->path}")->assertOk()->assertSee('1 perc olvasás');
});

test('a video can stand behind a section, a container or a block, with its pause button outside of it', function (): void {
    $film = ($this->picture)('film.mp4', MediaKind::Video);
    $box = fn (string $id, string $type, array $children = []): array => ['id' => $id, 'type' => $type, 'settings' => ['video' => $film->id], 'style' => ['base' => ['background-overlay' => 'linear-gradient(90deg, #00000080 0%, #00000000 100%)']], 'children' => $children];
    $page = ($this->make)('page', 'Videós', [$box('sec001', 'section', [$box('con001', 'container', [$box('blo001', 'block')])])]);
    $html = (string) $this->get("/{$page->path}")->assertOk()->getContent();

    expect(substr_count($html, 'class="b-bg-video"'))->toBe(3)
        ->and($html)->toContain("(v.closest('.b-bg')||v).parentNode")
        ->and($html)->toContain('--b-overlay:linear-gradient(90deg, #00000080 0%, #00000000 100%)');
});
