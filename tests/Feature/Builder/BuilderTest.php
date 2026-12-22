<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryRevision;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use App\Media\Models\MediaStatus;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->developer = User::factory()->developer()->create();
    $this->page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Kezdőlap', $this->developer);
    $this->url = "/admin/builder/page/{$this->page->id}";
    $this->actingAs($this->developer);
});

function heading(string $id, string $text, array $style = []): array
{
    return ['id' => $id, 'type' => 'heading', 'settings' => ['text' => $text], 'style' => $style];
}

function builderImage(): Media
{
    return Media::query()->forceCreate([
        'path' => '2026/12/kep.jpg', 'filename' => 'kep.jpg', 'original_name' => 'kep.jpg', 'extension' => 'jpg',
        'mime' => 'image/jpeg', 'kind' => MediaKind::Image, 'size' => 10, 'width' => 800, 'height' => 600,
        'checksum' => str_repeat('a', 64), 'status' => MediaStatus::Ready, 'variants' => [], 'alt' => ['hu' => 'Kép'],
    ]);
}

test('the builder opens with the tree and the files it shows', function (): void {
    $image = builderImage();
    $this->page->blocks = [['id' => 'img001', 'type' => 'image', 'settings' => ['image' => $image->id], 'style' => []]];
    $this->page->save();

    $this->get($this->url)->assertOk()->assertInertia(fn ($page) => $page
        ->component('builder/Edit')
        ->where('entry.title', 'Kezdőlap')
        ->where('blocks.0.id', 'img001')
        ->where("media.{$image->id}.alt", 'Kép')
        ->where('lockedBy', null));
});

test('a saved tree is cleaned, stored and recorded in the history', function (): void {
    $tree = [[
        'id' => 'sect01', 'type' => 'section', 'tag' => 'header', 'label' => 'Hős', 'extra' => 'eldobjuk', 'settings' => [], 'style' => [],
        'children' => [
            heading('head01', 'Üdv', ['base' => ['color' => '#fff'], '@mobile' => ['font-size' => '2rem']]),
            ['id' => 'rich01', 'type' => 'richtext', 'settings' => ['html' => '<p onclick="x()">Szöveg<script>alert(1)</script></p>'], 'style' => []],
            ['id' => 'code01', 'type' => 'code', 'settings' => ['html' => '<div class="a">Kód<script>alert(1)</script><img src=x onerror=alert(2)></div>'], 'style' => []],
        ],
    ]];

    $this->putJson($this->url, ['blocks' => $tree])->assertOk();

    $stored = $this->page->refresh()->blocks;
    expect($stored[0])->not->toHaveKey('extra')
        ->and($stored[0]['tag'])->toBe('header')
        ->and($stored[0]['label'])->toBe('Hős')
        ->and($stored[0]['children'][0]['style'])->toBe(['base' => ['color' => '#fff'], '@mobile' => ['font-size' => '2rem']])
        ->and($stored[0]['children'][1]['settings']['html'])->toBe('<p>Szöveg</p>')
        ->and($stored[0]['children'][2]['settings']['html'])->not->toContain('script')->not->toContain('onerror')
        ->and(EntryRevision::query()->where('entry_id', $this->page->id)->where('kind', 'manual')->count())->toBe(1);
});

test('a style that would not work is reported, nothing is saved', function (array $node, string $message): void {
    $this->putJson($this->url, ['blocks' => [$node]])
        ->assertStatus(422)
        ->assertJsonPath('errors.blocks.0', fn (string $text): bool => str_contains($text, $message));

    expect($this->page->refresh()->blocks)->toBeNull();
})->with([
    'css injection' => [heading('head01', 'x', ['base' => ['color' => 'red;}body{display:none']]), 'color'],
    'outside image' => [heading('head01', 'x', ['base' => ['background-image' => 'url(https://evil.test/x.png)']]), 'background-image'],
    'unknown property' => [heading('head01', 'x', ['base' => ['behavior' => 'url(x.htc)']]), 'behavior'],
    'event attribute' => [[...heading('head01', 'x'), 'attributes' => [['name' => 'onmouseover', 'value' => 'alert(1)']]], 'onmouseover'],
    'loading css' => [[...heading('head01', 'x'), 'css' => '%root%{background:url(https://evil.test/a.png)}'], 'egyéni CSS'],
    'unknown element' => [['id' => 'abcd01', 'type' => 'script', 'settings' => [], 'style' => []], 'script'],
    'repeated id' => [['id' => 'same01', 'type' => 'section', 'settings' => [], 'style' => [], 'children' => [heading('same01', 'x')]], 'azonosító'],
]);

test('an administrator gets client mode, and only pages that support it open', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $this->get($this->url)->assertOk()->assertInertia(fn ($page) => $page->where('asDeveloper', false));

    $this->actingAs($this->developer);
    $post = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('post'), 'Hír', $this->developer);
    $this->get("/admin/builder/post/{$post->id}")->assertNotFound();
    $this->get("/admin/builder/post/{$this->page->id}")->assertNotFound();
});

test('somebody else holding the page blocks saving', function (): void {
    $other = User::factory()->developer()->create();
    Entry::query()->whereKey($this->page->id)->update(['locked_by' => $other->id, 'locked_at' => now()]);

    $this->putJson($this->url, ['blocks' => [heading('head01', 'x')]])->assertStatus(423);
    $this->postJson("{$this->url}/autosave", ['blocks' => [heading('head01', 'x')]])->assertStatus(423);
});

test('the autosave keeps the tree aside until it is saved, the field editor ignores it', function (): void {
    $this->postJson("{$this->url}/autosave", ['blocks' => [heading('head01', 'Piszkozat')]])->assertOk();

    expect($this->page->refresh()->blocks)->toBeNull();
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('autosave.blocks.0.settings.text', 'Piszkozat'));
    $this->get("/admin/content/page/{$this->page->id}")->assertInertia(fn ($page) => $page->where('autosave', null));

    $this->putJson($this->url, ['blocks' => [heading('head01', 'Kész')]])->assertOk();
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('autosave', null));
});

test('files of the elements are recorded as used, deleted ones are dropped', function (): void {
    $image = builderImage();
    $background = builderImage();
    $tree = [
        ['id' => 'img001', 'type' => 'image', 'settings' => ['image' => $image->id], 'style' => []],
        ['id' => 'sect01', 'type' => 'section', 'settings' => [], 'style' => ['base' => ['background-image' => "media:{$background->id}"]], 'children' => []],
        ['id' => 'img002', 'type' => 'image', 'settings' => ['image' => '01jfx7k2m3n4p5q6r7s8t9v0wz'], 'style' => []],
    ];

    $this->putJson($this->url, ['blocks' => $tree])->assertOk();

    expect(DB::table('media_usages')->where('entry_id', $this->page->id)->pluck('media_id')->sort()->values()->all())
        ->toBe(collect([$image->id, $background->id])->sort()->values()->all())
        ->and(DB::table('media_usages')->value('field_key'))->toBe('blocks')
        ->and($this->page->refresh()->blocks[2]['settings'])->toBe([])
        ->and($this->getJson("/admin/media/{$image->id}")->json('usages.0.fields'))->toBe(['Builder-tartalom']);

    $this->getJson('/admin/builder-media?ids[]='.$image->id)->assertOk()->assertJsonPath("{$image->id}.alt", 'Kép');
});

test('a revision brings the tree back', function (): void {
    $this->putJson($this->url, ['blocks' => [heading('head01', 'Első')]])->assertOk();
    $this->putJson($this->url, ['blocks' => [heading('head01', 'Második')]])->assertOk();
    $first = EntryRevision::query()->where('entry_id', $this->page->id)->oldest('created_at')->oldest('id')->firstOrFail();

    $this->post("/admin/content/page/{$this->page->id}/revisions/{$first->id}/restore")->assertRedirect();

    expect($this->page->refresh()->blocks[0]['settings']['text'])->toBe('Első');
});
