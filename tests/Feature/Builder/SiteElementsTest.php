<?php

declare(strict_types=1);

use App\Builder\Elements\ElementRegistry;
use App\Builder\Rendering\TemplateRenderer;
use App\Content\Entries\EntryService;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->folder = sys_get_temp_dir().'/cms-site-elements-'.uniqid();
    $this->component = function (string $key, ?array $json, ?string $template = '<{{ tag }}{{ attrs }}>{{ s.title }}</{{ tag }}>'): void {
        File::ensureDirectoryExists("{$this->folder}/{$key}");

        if ($json !== null) {
            File::put("{$this->folder}/{$key}/component.json", json_encode($json));
        }

        if ($template !== null) {
            File::put("{$this->folder}/{$key}/template.liquid", $template);
        }
    };
    $this->registry = fn (): ElementRegistry => new ElementRegistry(resource_path('builder/elements'), $this->folder, app(TemplateRenderer::class));
});

afterEach(fn () => File::deleteDirectory($this->folder));

test('a folder of site/components is an element of its own', function (): void {
    ($this->component)('price-box', ['label' => 'Ártábla', 'settings' => [['key' => 'title', 'type' => 'text', 'label' => 'Cím']]]);
    File::put("{$this->folder}/price-box/style.css", '.b-price-box{padding:1rem}');

    $element = ($this->registry)()->find('price-box');

    expect($element?->site)->toBeTrue()
        ->and($element?->label)->toBe('Ártábla')
        ->and($element?->group)->toBe('site')
        ->and($element?->css)->toBe('.b-price-box{padding:1rem}')
        ->and(($this->registry)()->problems())->toBe([]);
});

test('the names of an element follow the language of the reader', function (): void {
    ($this->component)('price-box', [
        'label' => ['hu' => 'Ártábla', 'en' => 'Price box'],
        'settings' => [['key' => 'title', 'type' => 'text', 'label' => ['hu' => 'Cím', 'en' => 'Title']]],
    ]);
    $registry = ($this->registry)();
    $names = fn (): array => [$registry->find('price-box')?->label, $registry->find('price-box')?->settings[0]['label'] ?? null];

    expect($names())->toBe(['Ártábla', 'Cím']);

    // Something may ask for the elements before the reader's language is known.
    app()->setLocale('en');

    expect($names())->toBe(['Price box', 'Title']);
});

test('a broken element is left out and named, the others still work', function (?array $json, ?string $template, string $key, string $expected): void {
    ($this->component)('ok-box', ['label' => 'Jó']);
    ($this->component)($key, $json, $template);
    $registry = ($this->registry)();

    expect($registry->find('ok-box'))->not->toBeNull()
        ->and($registry->find($key)?->site ?? false)->toBeFalse()
        ->and($registry->problems())->toHaveCount(1)
        ->and($registry->problems()[0])->toContain($key)->toContain($expected);
})->with([
    'no label' => [[], '<div></div>', 'no-label', 'label'],
    'no template' => [['label' => 'X'], null, 'no-template', 'template.liquid'],
    'built-in name' => [['label' => 'X'], '<div></div>', 'heading', 'beépített'],
    'bad name' => [['label' => 'X'], '<div></div>', 'Nagy_Betu', 'kisbetű'],
    'reserved key' => [['label' => 'X', 'embeds' => 'section'], '<div></div>', 'sneaky', 'embeds'],
    'bad setting' => [['label' => 'X', 'settings' => [['key' => 'title', 'type' => 'php']]], '<div></div>', 'bad-setting', 'title'],
    'select without options' => [['label' => 'X', 'settings' => [['key' => 'size', 'type' => 'select']]], '<div></div>', 'no-options', 'size'],
    'bad tag' => [['label' => 'X', 'tags' => ['script>']], '<div></div>', 'bad-tag', 'tags'],
    'liquid error' => [['label' => 'X'], '<div>{% if %}</div>', 'bad-liquid', 'template.liquid'],
]);

test('the builder gets the site elements, saving keeps their settings', function (): void {
    $developer = User::factory()->developer()->create();
    $this->actingAs($developer);
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Kezdőlap', $developer);

    $this->get("/admin/builder/page/{$page->id}")->assertInertia(fn ($inertia) => $inertia
        ->where('siteElements.0.type', 'service-card')
        ->where('siteElements.0.label', 'Szolgáltatáskártya')
        ->where('siteProblems', []));

    $this->putJson("/admin/builder/page/{$page->id}", ['blocks' => [
        ['id' => 'card01', 'type' => 'service-card', 'settings' => ['title' => 'Web', 'unknown' => 'x'], 'style' => []],
    ]])->assertOk();

    expect((array) $page->fresh()->blocks[0]['settings'])->toBe(['title' => 'Web']);
});
