<?php

declare(strict_types=1);

use App\Builder\Models\StyleClass;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;

beforeEach(function (): void {
    $this->developer = User::factory()->developer()->create();
    $this->client = User::factory()->role(Role::EDITOR)->withTwoFactor()->create();
    $this->make = function (string $type, string $title, array $blocks = [], array $fields = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->blocks = $blocks;
        $entry->fields = [...$entry->fields, ...$fields];
        $entry->save();

        return $entry;
    };
    $this->hero = ['id' => 'hero01', 'type' => 'section', 'settings' => [], 'style' => ['base' => ['background-color' => '#111']], 'children' => [
        ['id' => 'head01', 'type' => 'heading', 'settings' => ['text' => 'Régi cím'], 'style' => ['base' => ['color' => '#fff']]],
        ['id' => 'text01', 'type' => 'text', 'settings' => ['text' => 'Régi szöveg'], 'style' => []],
    ]];
    $this->footer = ['id' => 'foot01', 'type' => 'section', 'locked' => true, 'settings' => [], 'style' => [], 'children' => [
        ['id' => 'copy01', 'type' => 'text', 'settings' => ['text' => '© Pixel'], 'style' => []],
    ]];
    $this->cta = ['id' => 'cta001', 'type' => 'section', 'settings' => [], 'style' => ['base' => ['padding-top' => '2rem']], 'children' => [
        ['id' => 'cta002', 'type' => 'button', 'settings' => ['text' => 'Ajánlatot kérek'], 'style' => []],
    ]];
    $this->page = ($this->make)('page', 'Kezdőlap', [$this->hero, $this->footer]);
    $this->url = "/admin/builder/page/{$this->page->id}";
    $this->actingAs($this->client);
});

test('a client opens the builder in client mode, with the templates allowed for clients', function (): void {
    ($this->make)('section_template', 'Ajánlatkérés', [$this->cta], ['client' => true]);
    ($this->make)('section_template', 'Fejlesztői', [$this->cta]);

    $this->get($this->url)->assertOk()->assertInertia(fn ($inertia) => $inertia
        ->where('asDeveloper', false)
        ->has('templates', 1)
        ->where('templates.0.title', 'Ajánlatkérés')
        ->where('globalSections', []));
});

test('a client changes the content, nothing else, whatever the browser sends', function (): void {
    $class = StyleClass::query()->forceCreate(['name' => 'kartya', 'style' => ['base' => ['color' => '#000']]]);
    $hero = $this->hero;
    $hero['style'] = ['base' => ['background-color' => 'red']];
    $hero['children'][0]['settings']['text'] = 'Új cím';
    $hero['children'][0]['style'] = ['base' => ['color' => 'red']];
    $hero['children'][0]['tag'] = 'h1';
    $hero['children'][0]['classes'] = [$class->id];
    $hero['children'][1]['settings']['text'] = ['dynamic' => 'title'];
    $hero['children'][] = ['id' => 'new001', 'type' => 'code', 'settings' => ['html' => '<b>x</b>'], 'style' => []];
    $footer = $this->footer;
    $footer['children'][0]['settings']['text'] = 'Feltört';

    $this->putJson($this->url, [
        'blocks' => [$hero, $footer],
        'classes' => [['id' => $class->id, 'name' => 'kartya', 'style' => ['base' => ['color' => 'red']]]],
    ])->assertOk();

    $saved = $this->page->fresh()->blocks;
    expect($saved[0]['style'])->toBe(['base' => ['background-color' => '#111']])
        ->and($saved[0]['children'])->toHaveCount(2)
        ->and($saved[0]['children'][0]['settings']['text'])->toBe('Új cím')
        ->and($saved[0]['children'][0]['style'])->toBe(['base' => ['color' => '#fff']])
        ->and($saved[0]['children'][0])->not->toHaveKeys(['tag', 'classes'])
        ->and($saved[0]['children'][1]['settings'])->toBe([])
        ->and($saved[1]['children'][0]['settings']['text'])->toBe('© Pixel')
        ->and($class->fresh()->style)->toBe(['base' => ['color' => '#000']]);
});

test('a client reorders and deletes sections, a locked one stays', function (): void {
    ($this->make)('section_template', 'Ajánlatkérés', [$this->cta], ['client' => true]);
    $fromTemplate = $this->cta;
    $fromTemplate['id'] = 'mine01';
    $fromTemplate['children'][0]['id'] = 'mine02';
    $fromTemplate['children'][0]['settings']['text'] = 'Hívj most';
    $forged = $this->cta;
    $forged['id'] = 'fake01';
    $forged['children'][0]['id'] = 'fake02';
    $forged['style'] = ['base' => ['padding-top' => '9rem']];

    $this->putJson($this->url, ['blocks' => [$fromTemplate, $forged]])->assertOk();

    $saved = $this->page->fresh()->blocks;
    expect(array_column($saved, 'id'))->toBe(['mine01', 'foot01'])
        ->and($saved[0]['children'][0]['settings']['text'])->toBe('Hívj most');
});

test('a section template not allowed for clients cannot be inserted by one', function (): void {
    ($this->make)('section_template', 'Fejlesztői', [$this->cta]);
    $copy = $this->cta;
    $copy['id'] = 'mine01';
    $copy['children'][0]['id'] = 'mine02';

    $this->putJson($this->url, ['blocks' => [$this->hero, $copy, $this->footer]])->assertOk();

    expect(array_column($this->page->fresh()->blocks, 'id'))->toBe(['hero01', 'foot01']);
});

test('the autosave of a client is held to the same rules', function (): void {
    $hero = $this->hero;
    $hero['style'] = ['base' => ['background-color' => 'red']];
    $hero['children'][0]['settings']['text'] = 'Félkész cím';

    $this->postJson("{$this->url}/autosave", ['blocks' => [$hero, $this->footer]])->assertOk();

    $this->actingAs($this->developer);
    $this->get($this->url)->assertInertia(fn ($inertia) => $inertia
        ->where('autosave.blocks.0.style.base.background-color', '#111')
        ->where('autosave.blocks.0.children.0.settings.text', 'Félkész cím'));
});

test('a developer keeps the full builder, and can lock an element', function (): void {
    $this->actingAs($this->developer);
    $hero = $this->hero;
    $hero['locked'] = true;
    $hero['style'] = ['base' => ['background-color' => 'red']];

    $this->putJson($this->url, ['blocks' => [$hero]])->assertOk();

    expect($this->page->fresh()->blocks[0])->toMatchArray(['locked' => true, 'style' => ['base' => ['background-color' => 'red']]]);
    $this->get($this->url)->assertInertia(fn ($inertia) => $inertia->where('asDeveloper', true));
});

test('the parts of the builder for developers stay closed to clients', function (): void {
    $section = ($this->make)('global_section', 'CTA');

    $this->get("/admin/builder/global_section/{$section->id}")->assertForbidden();
    $this->postJson('/admin/builder-sections', ['kind' => 'section_template', 'title' => 'X', 'node' => $this->cta])->assertForbidden();
    $this->getJson("/admin/builder-sections?id={$section->id}")->assertForbidden();
    $this->get('/admin/design')->assertForbidden();
});

test('without the builder right the builder is closed', function (): void {
    $role = Role::query()->where('key', Role::EDITOR)->firstOrFail();
    $role->capabilities = array_values(array_diff($role->capabilities, ['builder.content']));
    $role->save();

    $this->get($this->url)->assertForbidden();
    $this->putJson($this->url, ['blocks' => []])->assertForbidden();
});
