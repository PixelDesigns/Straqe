<?php

declare(strict_types=1);

use App\Builder\Blocks\BuilderSections;
use App\Builder\Templates\DynamicData;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Content\Terms\TermService;
use App\Core\Models\Role;
use App\Core\Models\User;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->developer = User::factory()->developer()->create();
    $this->actingAs($this->developer);
    $this->schema = app(SchemaRepository::class)->get();
    $this->make = function (string $type, string $title, array $fields = [], array $blocks = []): Entry {
        $entry = app(EntryService::class)->create($this->schema->type($type), $title, $this->developer);
        $entry->fields = [...$entry->fields, ...$fields];
        $entry->blocks = $blocks;
        $entry->save();

        return $entry;
    };
});

test('the template of an entry: its own pick, otherwise the latest of its type', function (): void {
    $first = ($this->make)('type_template', 'Régi', ['for_type' => 'referencia']);
    $this->travel(1)->minutes();
    $latest = ($this->make)('type_template', 'Új', ['for_type' => 'referencia']);
    $own = ($this->make)('type_template', 'Saját', ['for_type' => 'referencia']);
    ($this->make)('type_template', 'Oldal', ['for_type' => 'page']);
    $reference = ($this->make)('referencia', 'Pék Kft.');
    $sections = app(BuilderSections::class);

    expect($sections->templateFor($reference, publishedOnly: false)?->id)->toBe($own->id);

    $own->status = EntryStatus::Trash;
    $own->save();
    expect($sections->templateFor($reference, publishedOnly: false)?->id)->toBe($latest->id)
        ->and($sections->templateFor($reference, publishedOnly: true))->toBeNull();

    $reference->template = $first->id;
    $reference->save();
    expect($sections->templateFor($reference, publishedOnly: false)?->id)->toBe($first->id);
});

test('a type lists what its template can show, an entry gives the values', function (): void {
    $term = app(TermService::class)->save(null, $this->schema->taxonomy('iparag'), 'Építőipar', 'epitoipar', null, null, []);
    $reference = ($this->make)('referencia', 'Pék & Társa', [
        'ugyfel' => 'Kovács Béla',
        'ev' => 2024,
        'leiras' => '<p>Új <strong>webshop</strong></p>',
        'atadas' => '2026-03-01',
        'bemutato' => '2026-03-01T09:30:00Z',
    ]);
    $reference->terms()->attach($term->id);
    $type = $this->schema->type('referencia');
    $data = app(DynamicData::class);

    $sources = collect($data->sources($type))->keyBy('key');
    expect($sources['title']['kind'])->toBe('text')
        ->and($sources['url']['kind'])->toBe('url')
        ->and($sources['author']['kind'])->toBe('text')
        ->and($sources['terms.iparag']['label'])->toBe('Iparágak')
        ->and($sources['fields.leiras']['kind'])->toBe('html')
        // A field of several pictures: a gallery shows them all, a picture the first.
        ->and($sources['fields.galeria']['kind'])->toBe('gallery');

    $values = $data->values($reference->fresh(), $type);
    expect($values['title']['value'])->toBe('Pék & Társa')
        ->and($values['fields.ugyfel']['value'])->toBe('Kovács Béla')
        ->and($values['fields.ev']['value'])->toBe('2024')
        ->and($values['fields.leiras']['value'])->toBe('<p>Új <strong>webshop</strong></p>')
        ->and($values['fields.atadas']['value'])->toBe('2026. 03. 01.')
        ->and($values['fields.bemutato']['value'])->toBe('2026. 03. 01. 10:30')
        ->and($values['terms.iparag']['value'])->toBe('Építőipar')
        ->and($values['author']['value'])->toBe($this->developer->name);
});

test('the template opens in the builder with a sample entry, another one can be picked', function (): void {
    $template = ($this->make)('type_template', 'Referencia oldal', ['for_type' => 'referencia']);
    $older = ($this->make)('referencia', 'Régi munka', ['ugyfel' => 'Régi Bt.']);
    $this->travel(1)->minutes();
    ($this->make)('referencia', 'Friss munka', ['ugyfel' => 'Friss Kft.']);

    $this->get("/admin/builder/type_template/{$template->id}")->assertOk()->assertInertia(fn ($inertia) => $inertia
        ->where('template.type', 'referencia')
        ->where('template.typeLabel', 'Referencia')
        ->where('template.samples.0.title', 'Friss munka')
        ->where('template.data', fn ($data): bool => $data['fields.ugyfel']['value'] === 'Friss Kft.'));

    $this->getJson("/admin/builder-sample/{$template->id}?entry={$older->id}")->assertOk()
        ->assertJsonPath('id', $older->id)
        ->assertJsonPath('data.title.value', 'Régi munka');
});

test('a bound setting is kept on save, a made-up key is dropped', function (): void {
    $template = ($this->make)('type_template', 'Referencia oldal', ['for_type' => 'referencia']);

    $this->putJson("/admin/builder/type_template/{$template->id}", ['blocks' => [
        ['id' => 'tpl001', 'type' => 'heading', 'settings' => ['text' => ['dynamic' => 'title']], 'style' => []],
        ['id' => 'tpl002', 'type' => 'text', 'settings' => ['text' => ['dynamic' => 'fields.ugyfel']], 'style' => []],
        ['id' => 'tpl003', 'type' => 'text', 'settings' => ['text' => ['dynamic' => '../../etc']], 'style' => []],
        ['id' => 'tpl004', 'type' => 'list', 'settings' => ['items' => ['dynamic' => 'title']], 'style' => []],
        ['id' => 'tpl005', 'type' => 'template-content', 'settings' => [], 'style' => []],
    ]])->assertOk();

    $blocks = $template->fresh()->blocks;
    expect($blocks[0]['settings'])->toBe(['text' => ['dynamic' => 'title']])
        ->and($blocks[1]['settings'])->toBe(['text' => ['dynamic' => 'fields.ugyfel']])
        ->and((array) $blocks[2]['settings'])->toBe([])
        ->and((array) $blocks[3]['settings'])->toBe([])
        ->and($blocks[4]['type'])->toBe('template-content');
});

test('content type templates are for developers only', function (): void {
    $template = ($this->make)('type_template', 'Referencia oldal', ['for_type' => 'referencia']);

    foreach ([Role::ADMIN, Role::EDITOR] as $role) {
        $this->actingAs(User::factory()->role($role)->withTwoFactor()->create());
        $this->get('/admin/content/type_template')->assertForbidden();
        $this->get("/admin/builder/type_template/{$template->id}")->assertForbidden();
        $this->getJson("/admin/builder-sample/{$template->id}")->assertForbidden();
    }
});

test('a template only for picking is nobody\'s by itself', function (): void {
    $usual = ($this->make)('type_template', 'Szokásos', ['for_type' => 'referencia']);
    $this->travel(1)->minutes();
    $special = ($this->make)('type_template', 'Kiemelt', ['for_type' => 'referencia', 'only_chosen' => true]);
    $reference = ($this->make)('referencia', 'Pék Kft.');
    $sections = app(BuilderSections::class);

    expect($sections->templateFor($reference, publishedOnly: false)?->id)->toBe($usual->id);

    $reference->template = $special->id;
    expect($sections->templateFor($reference, publishedOnly: false)?->id)->toBe($special->id);
});

test('the editor of an entry picks its template, and a revision keeps it', function (): void {
    $usual = ($this->make)('type_template', 'Szokásos', ['for_type' => 'referencia']);
    $usual->status = EntryStatus::Published;
    $usual->save();
    $reference = ($this->make)('referencia', 'Pék Kft.');
    $panel = fn () => collect($this->get("/admin/content/referencia/{$reference->id}")->assertOk()->viewData('page')['props']['panels'])->firstWhere('component', 'template')['data'] ?? null;

    // The one template every entry gets is no choice.
    expect($panel())->toBeNull();

    $special = ($this->make)('type_template', 'Kiemelt', ['for_type' => 'referencia', 'only_chosen' => true]);
    ($this->make)('type_template', 'Lista', ['for_type' => 'referencia', 'kind' => 'archive']);
    $page = ($this->make)('type_template', 'Oldal', ['for_type' => 'page']);

    expect($panel())->toMatchArray(['value' => '', 'automatic' => 'Szokásos', 'options' => [
        ['value' => $special->id, 'label' => 'Kiemelt', 'draft' => true],
        ['value' => $usual->id, 'label' => 'Szokásos', 'draft' => false],
    ]]);

    $url = "/admin/entry-template/referencia/{$reference->id}";
    $this->putJson($url, ['template' => $special->id])->assertOk();
    expect($reference->fresh()->template)->toBe($special->id)
        ->and($panel()['value'])->toBe($special->id)
        ->and($reference->revisions()->latest('id')->first()->snapshot['template'])->toBe($special->id);

    // Another type's, and one that does not exist.
    $this->putJson($url, ['template' => $page->id])->assertUnprocessable()->assertJsonValidationErrors('template');
    $this->putJson($url, ['template' => strtolower((string) Str::ulid())])->assertUnprocessable();

    $this->putJson($url, ['template' => ''])->assertOk();
    expect($reference->fresh()->template)->toBeNull();
});

test('only who may edit the entry picks its template', function (): void {
    $template = ($this->make)('type_template', 'Kiemelt', ['for_type' => 'referencia', 'only_chosen' => true]);
    $reference = ($this->make)('referencia', 'Pék Kft.');
    $url = "/admin/entry-template/referencia/{$reference->id}";

    $editor = fn (): User => User::factory()->role(Role::EDITOR)->withTwoFactor()->create();
    $this->actingAs($editor())->putJson($url, ['template' => $template->id])->assertOk();

    // Neither half is enough: the builder's right without the entry's, or the other way round.
    $role = Role::query()->where('key', Role::EDITOR)->firstOrFail();
    $all = $role->capabilities;

    foreach ([['builder.content'], array_values(array_diff($all, ['builder.content']))] as $capabilities) {
        $role->capabilities = $capabilities;
        $role->save();
        $this->actingAs($editor())->putJson($url, ['template' => ''])->assertForbidden();
    }

    $role->capabilities = $all;
    $role->save();
    $this->actingAs($editor());

    // Somebody else has it open.
    $reference->refresh();
    $reference->locked_by = $this->developer->id;
    $reference->locked_at = now();
    $reference->save();
    $this->putJson($url, ['template' => ''])->assertUnprocessable()->assertJsonValidationErrors('template');
});
