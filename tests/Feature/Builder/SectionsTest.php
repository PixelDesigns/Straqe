<?php

declare(strict_types=1);

use App\Builder\Blocks\BuilderSections;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;

beforeEach(function (): void {
    $this->developer = User::factory()->developer()->create();
    $this->actingAs($this->developer);
    $this->make = function (string $type, string $title, array $blocks = [], array $fields = []): Entry {
        $entries = app(EntryService::class);
        $entry = $entries->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->blocks = $blocks;
        $entry->fields = [...($entry->fields ?? []), ...$fields];
        $entry->save();

        return $entry;
    };
});

test('the builder types are developer only, also for an editor who may edit every content', function (): void {
    $section = ($this->make)('global_section', 'CTA');

    foreach ([Role::ADMIN, Role::EDITOR] as $role) {
        $this->actingAs(User::factory()->role($role)->withTwoFactor()->create());
        $this->get('/admin/content/global_section')->assertForbidden();
        $this->get("/admin/content/global_section/{$section->id}")->assertForbidden();
        $this->get("/admin/builder/global_section/{$section->id}")->assertForbidden();
        $this->postJson('/admin/builder-sections', ['kind' => 'global_section', 'title' => 'X', 'node' => ['id' => 'aaaaaa', 'type' => 'text']])->assertForbidden();
    }

    $this->actingAs($this->developer);
    $this->get('/admin/content/global_section')->assertOk();
    $this->get("/admin/builder/global_section/{$section->id}")->assertOk();
});

test('an element saved as a global section becomes an entry, the page shows it', function (): void {
    $node = ['id' => 'cta001', 'type' => 'section', 'settings' => [], 'style' => [], 'children' => [
        ['id' => 'cta002', 'type' => 'heading', 'settings' => ['text' => 'Kérj ajánlatot'], 'style' => []],
    ]];

    $saved = $this->postJson('/admin/builder-sections', ['kind' => 'global_section', 'title' => 'Ajánlatkérés', 'node' => $node])
        ->assertOk()->json();

    $entry = Entry::query()->findOrFail($saved['id']);
    expect($entry->type)->toBe('global_section')
        ->and($entry->blocks[0]['children'][0]['settings']['text'])->toBe('Kérj ajánlatot');

    $page = ($this->make)('page', 'Kezdőlap');
    $this->putJson("/admin/builder/page/{$page->id}", ['blocks' => [
        ['id' => 'ref001', 'type' => 'global-section', 'settings' => ['section' => $entry->id], 'style' => []],
    ]])->assertOk();

    $this->get("/admin/builder/page/{$page->id}")->assertInertia(fn ($inertia) => $inertia
        ->where("sections.{$entry->id}.0.children.0.settings.text", 'Kérj ajánlatot')
        ->where('globalSections.0.title', 'Ajánlatkérés'));

    $this->getJson("/admin/builder-sections?id={$entry->id}")->assertOk()
        ->assertJsonPath("sections.{$entry->id}.0.id", 'cta001');
});

test('a section template is listed with its tree, the client flag says whether clients see it', function (): void {
    ($this->make)('section_template', 'Hős', [['id' => 'tpl001', 'type' => 'heading', 'settings' => ['text' => 'Hős'], 'style' => []]], ['client' => true]);
    $page = ($this->make)('page', 'Rólunk');

    $this->get("/admin/builder/page/{$page->id}")->assertInertia(fn ($inertia) => $inertia
        ->where('templates.0.title', 'Hős')
        ->where('templates.0.client', true)
        ->where('templates.0.blocks.0.id', 'tpl001'));
});

test('a reference to something that is not a global section is dropped on save', function (): void {
    $page = ($this->make)('page', 'Kezdőlap');
    $other = ($this->make)('page', 'Másik');

    $this->putJson("/admin/builder/page/{$page->id}", ['blocks' => [
        ['id' => 'ref001', 'type' => 'global-section', 'settings' => ['section' => $other->id], 'style' => []],
        ['id' => 'ref002', 'type' => 'global-section', 'settings' => ['section' => '01jfxnincsaaaaaaaaaaaaaaaa'], 'style' => []],
    ]])->assertOk();

    expect($page->fresh()->blocks[0]['settings'])->toBe([])
        ->and($page->fresh()->blocks[1]['settings'])->toBe([]);
});

test('global sections inside each other are all loaded, a loop stops', function (): void {
    $inner = ($this->make)('global_section', 'Belső', [['id' => 'in0001', 'type' => 'text', 'settings' => ['text' => 'Belül'], 'style' => []]]);
    $outer = ($this->make)('global_section', 'Külső', [['id' => 'out001', 'type' => 'global-section', 'settings' => ['section' => $inner->id], 'style' => []]]);
    $inner->blocks = [...$inner->blocks, ['id' => 'in0002', 'type' => 'global-section', 'settings' => ['section' => $outer->id], 'style' => []]];
    $inner->save();

    $trees = app(BuilderSections::class)->treesFor([['id' => 'page01', 'type' => 'global-section', 'settings' => ['section' => $outer->id], 'style' => []]]);

    expect(array_keys($trees))->toEqualCanonicalizing([$outer->id, $inner->id]);
});

test('the header of a content type beats the one for everywhere, drafts only show in the builder', function (): void {
    $everywhere = ($this->make)('header', 'Általános');
    $posts = ($this->make)('header', 'Blog fejléc', [], ['conditions' => ['post']]);
    $sections = app(BuilderSections::class);

    expect($sections->frameFor('header', 'page', publishedOnly: false)?->id)->toBe($everywhere->id)
        ->and($sections->frameFor('header', 'post', publishedOnly: false)?->id)->toBe($posts->id)
        ->and($sections->frameFor('header', 'page', publishedOnly: true))->toBeNull();

    $everywhere->status = EntryStatus::Published;
    $everywhere->save();
    expect($sections->frameFor('header', 'post', publishedOnly: true)?->id)->toBe($everywhere->id);
});

test('the page in the builder comes with its header and footer, the builder types without', function (): void {
    $header = ($this->make)('header', 'Fejléc', [['id' => 'hd0001', 'type' => 'text', 'settings' => ['text' => 'Logó'], 'style' => []]]);
    $page = ($this->make)('page', 'Kezdőlap');

    $this->get("/admin/builder/page/{$page->id}")->assertInertia(fn ($inertia) => $inertia
        ->where('frames.header.id', $header->id)
        ->where('frames.header.blocks.0.id', 'hd0001')
        ->missing('frames.footer'));

    $this->get("/admin/builder/header/{$header->id}")->assertInertia(fn ($inertia) => $inertia->where('frames', []));
});

test('a header may only name public content types', function (): void {
    $header = ($this->make)('header', 'Fejléc');

    $this->get("/admin/content/header/{$header->id}")->assertOk()->assertInertia(fn ($inertia) => $inertia
        ->where('type.fields.0.options.options.page', 'Oldalak')
        ->missing('type.fields.0.options.options.global_section'));
});
