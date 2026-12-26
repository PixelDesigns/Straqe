<?php

declare(strict_types=1);

use App\Builder\Design\DesignSystem;
use App\Builder\Models\StyleClass;
use App\Builder\Styles\StyleCatalog;
use App\Content\Entries\EntryService;
use App\Content\Schema\SchemaRepository;
use App\Core\Install\SiteInstalled;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use App\Media\Models\MediaStatus;
use Illuminate\Http\UploadedFile;

beforeEach(function (): void {
    $this->developer = User::factory()->developer()->create();
    $this->actingAs($this->developer);
    $this->page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Kezdőlap', $this->developer);
});

function fontFile(): Media
{
    return Media::query()->forceCreate([
        'path' => '2026/12/inter.woff2', 'filename' => 'inter.woff2', 'original_name' => 'Inter.woff2', 'extension' => 'woff2',
        'mime' => 'font/woff2', 'kind' => MediaKind::Font, 'size' => 1, 'checksum' => str_repeat('c', 64), 'status' => MediaStatus::Ready, 'variants' => [],
    ]);
}

test('a new site starts from the design of its site folder', function (): void {
    $this->get('/admin/design')->assertOk()->assertInertia(fn ($page) => $page
        ->component('design/Index')
        ->where('design.colors.0.key', 'primary')
        ->where('design.base.a.base.color', 'var(--color-primary)')
        // Font files can be uploaded right on the page.
        ->where('upload.allowed', ['woff2'])
        ->where('upload.can.upload', true));

    expect(app(DesignSystem::class)->css())->toContain(':root{--color-primary:#2563eb;')->toContain('a{color:var(--color-primary)}');
});

test('the fonts of the text and the headings are base styles of body and h1–h6', function (): void {
    $font = fontFile();
    $this->put('/admin/design', ['design' => [
        'colors' => [], 'variables' => [],
        'fonts' => [['key' => 'cim', 'label' => 'Címbetű', 'family' => 'Playfair', 'fallback' => 'serif', 'files' => [['media' => $font->id, 'weight' => '700', 'style' => 'normal']]]],
        'base' => ['body' => ['base' => ['font-family' => 'system-ui, sans-serif']], ...array_fill_keys(['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], ['base' => ['font-family' => 'var(--font-cim)']])],
    ]])->assertSessionHasNoErrors();

    expect(app(DesignSystem::class)->css())->toContain('--font-cim:"Playfair", serif')->toContain('h1{font-family:var(--font-cim)}')->toContain('h6{font-family:var(--font-cim)}');
});

test('the design is checked and stored, fonts only from font files', function (): void {
    $font = fontFile();
    $design = [
        'colors' => [['key' => 'primary', 'label' => 'Kék', 'value' => '#00f']],
        'variables' => [['key' => 'gap', 'label' => '', 'value' => 'clamp(1rem, 2vw, 2rem)']],
        'fonts' => [['key' => 'body', 'label' => '', 'family' => 'Inter', 'fallback' => 'sans-serif', 'files' => [
            ['media' => $font->id, 'weight' => '400', 'style' => 'normal'],
            ['media' => '01jfxnincsaaaaaaaaaaaaaaaa', 'weight' => '700', 'style' => 'normal'],
        ]]],
        'base' => ['h1' => ['base' => ['font-size' => 'var(--text-xl)']], 'script' => ['base' => ['color' => 'red']]],
    ];

    $this->put('/admin/design', ['design' => $design])->assertSessionHasNoErrors();

    $stored = app(DesignSystem::class)->get();
    expect($stored['fonts'][0]['files'])->toHaveCount(1)
        ->and($stored['base'])->toHaveKey('h1')->not->toHaveKey('script')
        ->and(app(DesignSystem::class)->css())->toContain('@font-face{font-family:"Inter";src:url("/media/2026/12/inter.woff2")');

    $this->put('/admin/design', ['design' => ['colors' => [['key' => 'Rossz Kulcs', 'value' => '#000']]]])->assertSessionHasErrors('design');
    $this->put('/admin/design', ['design' => ['colors' => [['key' => 'a', 'value' => 'red;}body{display:none']]]])->assertSessionHasErrors('design');
    $this->put('/admin/design', ['design' => ['base' => ['body' => ['base' => ['background-image' => 'media:01jfxnincsaaaaaaaaaaaaaaaa']]]]])->assertSessionHasErrors('design');
});

test('classes made in the builder are saved with the page and written on the elements', function (): void {
    $id = '01jfxaaaaaaaaaaaaaaaaaaaaa';
    $this->putJson("/admin/builder/page/{$this->page->id}", [
        'classes' => [['id' => $id, 'name' => 'gomb', 'style' => ['base' => ['color' => '#fff']], 'css' => null]],
        'blocks' => [['id' => 'btn001', 'type' => 'button', 'settings' => ['text' => 'x'], 'style' => [], 'classes' => [$id, '01jfxnincsaaaaaaaaaaaaaaaa']]],
    ])->assertOk();

    expect(StyleClass::query()->findOrFail($id)->style)->toBe(['base' => ['color' => '#fff']])
        ->and($this->page->refresh()->blocks[0]['classes'])->toBe([$id])
        ->and(app(DesignSystem::class)->css())->toContain('.c-gomb{color:#fff}');

    $this->get("/admin/builder/page/{$this->page->id}")->assertInertia(fn ($page) => $page->where('classes.0.name', 'gomb')->has('design.colors'));
});

test('a bad or taken class name saves nothing', function (): void {
    StyleClass::query()->forceCreate(['name' => 'foglalt', 'style' => []]);
    $block = [['id' => 'blk001', 'type' => 'block', 'settings' => [], 'style' => [], 'children' => []]];

    $this->putJson("/admin/builder/page/{$this->page->id}", ['blocks' => $block, 'classes' => [['id' => '01jfxbbbbbbbbbbbbbbbbbbbbb', 'name' => 'foglalt', 'style' => []]]])
        ->assertStatus(422)->assertJsonValidationErrors('classes');
    $this->putJson("/admin/builder/page/{$this->page->id}", ['blocks' => $block, 'classes' => [['id' => '01jfxbbbbbbbbbbbbbbbbbbbbb', 'name' => 'Nagy Betű', 'style' => []]]])
        ->assertStatus(422);
    // The page waits for its classes: nothing of it was stored.
    $this->putJson("/admin/builder/page/{$this->page->id}", [
        'blocks' => [['id' => 'blk001', 'type' => 'block', 'settings' => [], 'style' => ['base' => ['color' => 'red;}']], 'children' => []]],
        'classes' => [['id' => '01jfxcccccccccccccccccccccc', 'name' => 'uj', 'style' => []]],
    ])->assertStatus(422);

    expect(StyleClass::query()->where('name', 'uj')->exists())->toBeFalse()
        ->and($this->page->refresh()->blocks)->toBeNull();
});

test('classes are renamed, deleted and counted on the design page', function (): void {
    $class = StyleClass::query()->forceCreate(['name' => 'kartya', 'style' => ['base' => ['padding-top' => '1rem']]]);
    $this->page->blocks = [['id' => 'blk001', 'type' => 'block', 'settings' => [], 'style' => [], 'classes' => [$class->id], 'children' => []]];
    $this->page->save();

    $this->get('/admin/design')->assertInertia(fn ($page) => $page->where('classes.0.usage', 1));
    $this->put("/admin/design/classes/{$class->id}", ['name' => 'doboz'])->assertSessionHasNoErrors();
    expect($class->refresh()->name)->toBe('doboz');

    $this->delete("/admin/design/classes/{$class->id}")->assertRedirect();
    expect(StyleClass::query()->count())->toBe(0);
});

test('a design goes from one site to the next in a file', function (): void {
    StyleClass::query()->forceCreate(['name' => 'gomb', 'style' => ['base' => ['color' => '#fff']], 'css' => '%root% svg{width:1em}']);
    $export = $this->get('/admin/design/export')->assertOk()->streamedContent();
    $data = json_decode($export, true);

    expect($data['cms'])->toBe('design')->and($data['classes'][0])->toBe(['name' => 'gomb', 'style' => ['base' => ['color' => '#fff']], 'css' => '%root% svg{width:1em}']);

    StyleClass::query()->delete();
    $data['design']['colors'][] = ['key' => 'masodlagos', 'label' => '', 'value' => '#f00'];
    $this->post('/admin/design/import', ['file' => UploadedFile::fake()->createWithContent('design.json', (string) json_encode($data))])->assertSessionHasNoErrors();

    expect(StyleClass::query()->where('name', 'gomb')->exists())->toBeTrue()
        ->and(array_column(app(DesignSystem::class)->get()['colors'], 'key'))->toContain('masodlagos');

    $this->post('/admin/design/import', ['file' => UploadedFile::fake()->createWithContent('x.json', '{"cms":"mas"}')])->assertSessionHasErrors('file');
});

test('the design is for developers only', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $this->get('/admin/design')->assertForbidden();
    $this->put('/admin/design', ['design' => []])->assertForbidden();
    $this->get('/admin/design/export')->assertForbidden();
    $this->post('/admin/design/import', [])->assertForbidden();
});

test('variables come in groups, older ones by their name, and every element of a kind can have a style', function (): void {
    $design = app(DesignSystem::class)->get();
    $this->put('/admin/design', ['design' => [...$design,
        'variables' => [
            ['key' => 'space-80-40', 'label' => '', 'value' => 'clamp(2.5rem, 1.4641rem + 4.4199vw, 5rem)'],
            ['key' => 'heading-48-32', 'label' => '', 'value' => 'clamp(2rem, 1.5856rem + 1.768vw, 3rem)', 'group' => 'size'],
            ['key' => 'radius', 'label' => '', 'value' => '8px', 'group' => 'nonsense'],
        ],
        'elements' => [
            'button' => ['base' => ['background-color' => 'var(--color-primary)', 'border-radius' => 'var(--radius)'], ':hover' => ['opacity' => '0.9']],
            'section' => ['base' => ['padding-top' => 'var(--space-80-40)']],
            'nincs-ilyen' => ['base' => ['color' => 'red']],
        ],
    ]])->assertSessionHasNoErrors();

    $stored = app(DesignSystem::class)->get();
    expect(array_column($stored['variables'], 'group', 'key'))->toBe(['space-80-40' => 'spacing', 'heading-48-32' => 'size', 'radius' => 'other'])
        ->and(array_keys($stored['elements']))->toBe(['button', 'section']);
    expect(app(DesignSystem::class)->css())->toContain('.b-button{background-color:var(--color-primary);border-radius:var(--radius)}')
        ->toContain('.b-button:hover{opacity:0.9}')->toContain('.b-section{padding-top:var(--space-80-40)}');

    // A bad value is said, with the element's name.
    $this->put('/admin/design', ['design' => [...$stored, 'elements' => ['button' => ['base' => ['color' => 'url(javascript:x)']]]]])->assertSessionHasErrors('design');

    // Saved before the groups: told by the name.
    app(Settings::class)->set([DesignSystem::SETTING => [...$stored, 'variables' => [['key' => 'text-16-16', 'label' => '', 'value' => '1rem']]]]);
    expect(app(DesignSystem::class)->get()['variables'][0]['group'])->toBe('size');
});

test('a design can use the fonts that come with the system, without any file', function (): void {
    app(DesignSystem::class)->save(['fonts' => [
        ['key' => 'sans', 'label' => 'Címsor', 'family' => 'Valami Más', 'fallback' => 'sans-serif', 'builtin' => 'straqe-sans', 'files' => [['media' => fontFile()->id, 'weight' => '400']]],
        ['key' => 'other', 'family' => 'Other', 'builtin' => 'no-such-font', 'files' => []],
    ]]);

    $design = app(DesignSystem::class)->get();
    $css = app(DesignSystem::class)->css();

    // Its family is its own, and it has no files; an unknown one is an ordinary font without files.
    expect($design['fonts'][0])->toMatchArray(['family' => 'Straqe Sans', 'builtin' => 'straqe-sans', 'files' => []])
        ->and($design['fonts'][1])->not->toHaveKey('builtin')
        ->and($css)->toContain('@font-face{font-family:"Straqe Sans";src:url("/assets/fonts/straqe-sans-0301-latin.woff2") format("woff2");font-weight:100 900;font-style:normal;font-display:swap;unicode-range:U+0000-00FF')
        ->toContain('--font-sans:"Straqe Sans", sans-serif')
        ->not->toContain('inter.woff2');

    // Every file the catalogue names is there, with the licence beside them.
    foreach (app(StyleCatalog::class)->fonts() as $font) {
        foreach ($font['faces'] as $face) {
            expect(public_path('assets/fonts/'.$face['file']))->toBeFile();
        }
    }

    expect((string) file_get_contents(public_path('assets/fonts/LICENSE.txt')))->toContain('SIL OPEN FONT LICENSE')->toContain('Poppins Project Authors')->toContain('Inter Project Authors');
});

test('a new site without a design of its own starts with the two fonts of the system; one that has a design keeps it', function (): void {
    // The example site brings a design: nothing changes.
    $before = app(DesignSystem::class)->get();
    event(new SiteInstalled);
    expect(app(DesignSystem::class)->get())->toBe($before)->and(app(Settings::class)->get(DesignSystem::SETTING))->toBeNull();

    // A site with nothing of its own.
    config(['cms.site_path' => storage_path('framework/testing/no-site')]);
    event(new SiteInstalled);
    $design = app(DesignSystem::class)->get();

    expect(array_column($design['fonts'], 'builtin', 'key'))->toBe(['text' => 'straqe-text', 'sans' => 'straqe-sans'])
        ->and($design['base']['body']['base']['font-family'])->toBe('var(--font-text)')
        ->and($design['base']['h3']['base']['font-family'])->toBe('var(--font-sans)')
        ->and(app(DesignSystem::class)->css())->toContain('body{font-family:var(--font-text)}')->toContain('straqe-text-0101-latin.woff2');
});
