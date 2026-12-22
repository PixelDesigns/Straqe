<?php

declare(strict_types=1);

use App\Builder\Rendering\BlockRenderer;
use App\Builder\Rendering\RenderContext;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Modules\ModuleState;
use App\Core\Settings\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    File::delete(config()->string('cms.modules_file'));
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $type, string $title, array $changes = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subMinute(), ...$changes]);
        $entry->save();

        return $entry->fresh();
    };
    $this->heading = fn (string $id, string $text): array => ['id' => $id, 'type' => 'heading', 'settings' => ['text' => $text], 'style' => ['base' => ['color' => '#123456']]];
});

afterEach(fn () => File::delete(config()->string('cms.modules_file')));

test('a builder page is drawn between the header and the footer, without a cookie', function (): void {
    ($this->make)('header', 'Fejléc', ['blocks' => [($this->heading)('head01', 'Logó')]]);
    ($this->make)('footer', 'Lábléc', ['blocks' => [($this->heading)('foot01', '© Pixel')]]);
    $page = ($this->make)('page', 'Rólunk', ['blocks' => [($this->heading)('body01', 'Kik vagyunk')]]);

    $response = $this->get($page->path)->assertOk();
    $html = $response->getContent();
    $body = app(BlockRenderer::class)->render($page->blocks, new RenderContext);

    expect($html)->toContain('<title>Rólunk')
        ->and($html)->toContain($body)
        ->and(strpos($html, 'Logó'))->toBeLessThan(strpos($html, 'Kik vagyunk'))
        ->and(strpos($html, 'Kik vagyunk'))->toBeLessThan(strpos($html, '© Pixel'))
        ->and($html)->toContain('.e-body01{color:#123456}')
        ->and($html)->not->toContain('data-bid');
    $response->assertCookieMissing(config('session.cookie'));
    expect($response->headers->getCookies())->toBe([]);
});

test('an entry with a template of its type shows its fields there', function (): void {
    ($this->make)('type_template', 'Referencia oldal', [
        'fields' => ['for_type' => 'referencia'],
        'blocks' => [['id' => 'tpl001', 'type' => 'heading', 'settings' => ['text' => ['dynamic' => 'fields.ugyfel']], 'style' => []]],
    ]);
    $reference = ($this->make)('referencia', 'Pék Kft.', ['fields' => ['ugyfel' => 'Kovács <Béla>']]);

    $this->get($reference->path)->assertOk()->assertSee('<h2 class="b-heading e-tpl001">Kovács &lt;Béla&gt;</h2>', false);
});

test('without a template or a tree the built-in look shows the entry', function (): void {
    $post = ($this->make)('post', 'Első bejegyzés', ['fields' => ['tartalom' => '<p>Szia <strong>világ</strong></p>']]);

    $this->get($post->path)->assertOk()
        ->assertSee('<h1>Első bejegyzés</h1>', false)
        ->assertSee('<p>Szia <strong>világ</strong></p>', false);
});

test('only what is published and its time has come is shown', function (EntryStatus $status, ?string $publishedAt): void {
    $page = ($this->make)('page', 'Titkos', ['status' => $status, 'published_at' => $publishedAt === null ? null : now()->modify($publishedAt)]);

    $this->get($page->path)->assertNotFound();
})->with([
    'draft' => [EntryStatus::Draft, null],
    'private' => [EntryStatus::Private, '-1 day'],
    'scheduled' => [EntryStatus::Scheduled, '+1 day'],
    'published later' => [EntryStatus::Published, '+1 day'],
    'trash' => [EntryStatus::Trash, '-1 day'],
]);

test('a switched off type and the builder\'s own types have no page', function (): void {
    $reference = ($this->make)('referencia', 'Pék Kft.');
    $header = ($this->make)('header', 'Fejléc');
    app(ModuleState::class)->setModule('builder', true);
    app(ModuleState::class)->setType('referencia', false);
    // Like the next request, which reads the definitions again.
    app()->forgetInstance(SchemaRepository::class);

    $this->get($reference->path)->assertNotFound();
    expect($header->path)->toBeNull();
});

test('the home page is the page picked for it, its own address leads there', function (): void {
    $this->get('/')->assertOk()->assertSee(__('public.home_title'));

    $home = ($this->make)('page', 'Főoldal', ['blocks' => [($this->heading)('home01', 'Üdv nálunk')]]);
    app(Settings::class)->set(['content.home' => $home->id]);

    $this->get('/')->assertOk()->assertSee('Üdv nálunk');
    $this->get($home->path)->assertRedirect('/')->assertStatus(301);
});

test('an unknown address answers 404, with the page picked for it', function (): void {
    $this->get('/nincs-ilyen')->assertNotFound()->assertSee(__('public.not_found_title'));

    $missing = ($this->make)('page', 'Elveszett', ['blocks' => [($this->heading)('miss01', 'Ez nem létezik')]]);
    app(Settings::class)->set(['content.not_found' => $missing->id]);

    $this->get('/nincs-ilyen')->assertNotFound()->assertSee('Ez nem létezik');
});

test('a protected entry opens with its password and stays open with the cookie', function (): void {
    $page = ($this->make)('page', 'Ügyfélzóna', ['password' => Hash::make('titok'), 'blocks' => [($this->heading)('lock01', 'Belső anyag')]]);

    $this->get($page->path)->assertOk()->assertSee(__('public.password_help'))->assertDontSee('Belső anyag');
    $this->post($page->path, ['password' => 'rossz'])->assertStatus(422)->assertSee(__('public.password_wrong'));

    $response = $this->post($page->path, ['password' => 'titok'])->assertStatus(303)->assertRedirect($page->path);
    $cookie = collect($response->headers->getCookies())->first();

    $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get($page->path)->assertOk()->assertSee('Belső anyag');

    $page->password = Hash::make('uj-jelszo');
    $page->save();
    $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get($page->path)->assertDontSee('Belső anyag');
});

test('with the builder switched off a builder page shows the built-in look', function (): void {
    $page = ($this->make)('page', 'Rólunk', ['blocks' => [($this->heading)('body01', 'Kik vagyunk')]]);
    app(ModuleState::class)->setModule('builder', false);

    $this->get($page->path)->assertOk()->assertSee('<h1>Rólunk</h1>', false)->assertDontSee('Kik vagyunk');
});

test('a preview shows a draft to whoever may see the type, marked and hidden from search engines', function (): void {
    $draft = ($this->make)('page', 'Készülő', ['status' => EntryStatus::Draft, 'blocks' => [($this->heading)('wip001', 'Félkész')]]);

    $this->get("/admin/preview/page/{$draft->id}")->assertRedirect();

    $this->actingAs($this->developer)->get("/admin/preview/page/{$draft->id}")->assertOk()
        ->assertSee('Félkész')
        ->assertSee(__('public.preview_bar'))
        ->assertHeader('X-Robots-Tag', 'noindex');

    $role = Role::query()->where('key', Role::EDITOR)->firstOrFail();
    $role->capabilities = array_values(array_filter($role->capabilities, fn (string $capability): bool => ! str_starts_with($capability, 'entries.')));
    $role->save();
    $this->actingAs(User::factory()->role(Role::EDITOR)->create())->get("/admin/preview/page/{$draft->id}")->assertForbidden();
});

test('the home page and the not found page are picked from the published pages', function (): void {
    $draft = ($this->make)('page', 'Piszkozat', ['status' => EntryStatus::Draft]);
    $page = ($this->make)('page', 'Kész');

    $this->actingAs($this->developer)->put('/admin/site/content', ['revisions' => 30, 'trash_days' => 30, 'home' => $draft->id, 'not_found' => ''])
        ->assertSessionHasErrors('home');
    $this->actingAs($this->developer)->put('/admin/site/content', ['revisions' => 30, 'trash_days' => 30, 'home' => $page->id, 'not_found' => ''])
        ->assertSessionHasNoErrors();

    expect(app(Settings::class)->string('content.home'))->toBe($page->id);
});
