<?php

declare(strict_types=1);

use App\Content\Schema\Schema;
use App\Content\Schema\SchemaFolders;
use App\Content\Schema\SchemaRepository;
use App\Content\Schema\SchemaValidator;
use App\Core\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->site = storage_path('framework/testing/site-'.bin2hex(random_bytes(4)));
    $this->write = function (string $path, array|string $content): void {
        File::ensureDirectoryExists(dirname("{$this->site}/schema/{$path}"));
        File::put("{$this->site}/schema/{$path}", is_string($content) ? $content : json_encode($content));
    };
    $this->load = fn (): Schema => (new SchemaRepository(Cache::store('array'), app(SchemaValidator::class), $this->site, app(SchemaFolders::class)))->get();
    $this->type = ['key' => 'csapat', 'label' => ['singular' => 'Munkatárs', 'plural' => 'Munkatársak']];
});

afterEach(fn () => File::deleteDirectory($this->site));

test('the example definitions are flawless', function (): void {
    $schema = app(SchemaRepository::class)->get();

    expect($schema->problems)->toBe([])
        ->and(array_keys($schema->types))->toBe(['page', 'post', 'footer', 'global_section', 'header', 'module_template', 'section_template', 'type_template', 'event', 'speaker', 'popup', 'product', 'referencia', 'szolgaltatas'])
        ->and(array_keys($schema->taxonomies))->toBe(['category', 'tag', 'event_category', 'product_category', 'iparag']);
});

test('a new type only needs a file', function (): void {
    ($this->write)('content-types/csapat.json', [...$this->type, 'fields' => [['key' => 'nev', 'type' => 'text', 'label' => 'Név']]]);

    $type = ($this->load)()->type('csapat');

    expect($type?->plural)->toBe('Munkatársak')
        ->and($type?->fields[0]->key)->toBe('nev');
});

test('without a site folder the built-in types and those of the modules are there', function (): void {
    expect(array_keys(($this->load)()->types))->toBe(['page', 'post', 'footer', 'global_section', 'header', 'module_template', 'section_template', 'type_template', 'event', 'speaker', 'popup', 'project', 'service', 'product']);
});

test('a site file extends a built-in type', function (): void {
    ($this->write)('content-types/page.json', [
        'label' => ['singular' => 'Aloldal', 'plural' => 'Aloldalak'],
        'fields' => [
            ['key' => 'alcim', 'type' => 'text', 'label' => 'Alcím'],
            ['key' => 'tartalom', 'type' => 'textarea', 'label' => 'Szöveg'],
        ],
    ]);

    $type = ($this->load)()->type('page');

    expect($type)->singular->toBe('Aloldal')->hierarchical->toBeTrue()
        ->and(array_column($type->fields, 'type', 'key'))->toBe(['tartalom' => 'textarea', 'alcim' => 'text']);
});

test('a saved file is noticed at once', function (): void {
    ($this->write)('content-types/csapat.json', $this->type);
    ($this->load)();
    ($this->write)('content-types/csapat.json', [...$this->type, 'label' => ['singular' => 'Kolléga', 'plural' => 'Kollégák']]);
    touch($this->site.'/schema/content-types/csapat.json', time() + 5);

    expect(($this->load)()->type('csapat')?->plural)->toBe('Kollégák');
});

test('mistakes are explained in Hungarian, and the rest keeps working', function (array|string $content, string $message): void {
    ($this->write)('content-types/csapat.json', is_array($content) ? array_replace($this->type, $content) : $content);

    $schema = ($this->load)();

    expect(array_column($schema->problems, 'message'))->toContain($message)
        ->and($schema->problems[0]['file'])->toBe('content-types/csapat.json')
        ->and($schema->type('page'))->not->toBeNull();
})->with([
    'broken JSON' => ['{"key": "csapat",}', 'A fájl nem érvényes JSON. Gyakori ok egy hiányzó vagy felesleges vessző. (Syntax error)'],
    'no label' => [['label' => ['singular' => 'X']], 'label.plural: hiányzik vagy üres.'],
    'other key' => [['key' => 'team'], 'A key értéke („team”) egyezzen meg a fájl nevével (csapat.json).'],
    'typing error' => [['suports' => []], 'suports: ismeretlen beállítás. Ellenőrizd, nincs-e elírva.'],
    'feature' => [['supports' => ['magic']], 'supports: nem megengedett érték. Lehetséges: revisions, scheduling, author, password, builder.'],
    'prefix' => [['url' => ['prefix' => 'Csapat']], 'url.prefix: perjellel kezdődjön, és csak ékezet nélküli kisbetűt, számot és kötőjelet tartalmazzon, például /referenciak.'],
    'taxonomy' => [['taxonomies' => ['nincs']], 'taxonomies: nincs ilyen (vagy hibás) taxonómia: „nincs”.'],
    'field without label' => [['fields' => [['key' => 'a', 'type' => 'text']]], 'a.label: hiányzik vagy üres.'],
    'same key twice' => [['fields' => [['key' => 'a', 'type' => 'text', 'label' => 'A'], ['key' => 'a', 'type' => 'text', 'label' => 'B']]], 'a: ilyen kulcsú mező már van ezen a szinten.'],
    'setting in a field' => [['fields' => [['key' => 'a', 'type' => 'text', 'label' => 'A', 'requried' => true]]], 'a.requried: ismeretlen beállítás. Ellenőrizd, nincs-e elírva.'],
    'flag as text' => [['fields' => [['key' => 'a', 'type' => 'text', 'label' => 'A', 'required' => 'true']]], 'a.required: csak true vagy false lehet, idézőjel nélkül.'],
    'index' => [['fields' => [['key' => 'a', 'type' => 'richtext', 'label' => 'A', 'indexed' => true]]], 'a: a(z) „richtext” típus nem indexelhető.'],
    'options' => [['fields' => [['key' => 'a', 'type' => 'select', 'label' => 'A']]], 'a.options: legalább egy választási lehetőség kell, "kulcs": "Felirat" formában.'],
    'relation' => [['fields' => [['key' => 'a', 'type' => 'relation', 'label' => 'A', 'to' => ['nincs']]]], 'a: nincs ilyen (vagy hibás) tartalomtípus: „nincs”.'],
    'relation also' => [['fields' => [['key' => 'a', 'type' => 'relation', 'label' => 'A', 'to' => ['page'], 'also' => 'post']]], 'a.also: az „also” tartalomtípusok listája, például ["post"].'],
    'nested' => [['fields' => [['key' => 'r', 'type' => 'repeater', 'label' => 'R', 'fields' => [['key' => 'a', 'type' => 'text', 'label' => 'A', 'editable_by' => 'developer']]]]], 'r.a.editable_by: ismétlődő mezőn belül nem térhet el a jogosultság. Az ismétlődő mezőnél add meg.'],
]);

test('a relation may also name the types of other modules, which count only while they exist', function (): void {
    ($this->write)('content-types/csapat.json', [...$this->type, 'fields' => [
        ['key' => 'a', 'type' => 'relation', 'label' => 'A', 'to' => ['page'], 'also' => ['post', 'nincs']],
        ['key' => 'r', 'type' => 'repeater', 'label' => 'R', 'fields' => [['key' => 'b', 'type' => 'relation', 'label' => 'B', 'to' => ['page'], 'also' => ['page', 'nincs']]]],
    ]]);

    $schema = ($this->load)();
    $fields = $schema->type('csapat')->fields;

    expect($schema->problems)->toBe([])
        ->and($fields[0]->strings('to'))->toBe(['page', 'post'])
        ->and($fields[1]->fields[0]->strings('to'))->toBe(['page']);
});

test('an unknown field type lists the known ones', function (): void {
    ($this->write)('content-types/csapat.json', [...$this->type, 'fields' => [['key' => 'a', 'type' => 'richtxt', 'label' => 'A']]]);

    expect(($this->load)()->problems[0]['message'])->toContain('a: ismeretlen mezőtípus: „richtxt”. Lehetséges: text, textarea, richtext');
});

test('a broken file does not take the admin down, and the developer sees why', function (): void {
    ($this->write)('content-types/csapat.json', '{');
    app()->instance(SchemaRepository::class, new SchemaRepository(Cache::store('array'), app(SchemaValidator::class), $this->site, app(SchemaFolders::class)));
    $this->actingAs(User::factory()->developer()->create());

    $this->get('/admin')->assertOk();
    $this->get('/admin/content/page')->assertOk();
    $this->get('/admin/content/csapat')->assertNotFound();
    expect($this->get('/admin/system/schema')->inertiaProps('problems'))->toHaveCount(1);
});
