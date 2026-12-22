<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Menus\Menu;
use App\Content\Menus\MenuItem;
use App\Content\Menus\MenuService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Forms\FormService;
use App\Forms\Mail\SubmissionConfirmation;
use App\Forms\Models\Form;
use App\Forms\Models\Submission;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    app(Settings::class)->set(['languages.others' => ['en']]);
    $this->developer = User::factory()->developer()->create();
    $this->heading = fn (string $id, string $text): array => ['id' => $id, 'type' => 'heading', 'settings' => ['text' => $text], 'style' => []];
    $this->publish = fn (Entry $entry, array $changes = []): Entry => tap($entry, fn (Entry $entry) => $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes])->save())->fresh();
    $this->make = fn (string $type, string $title, array $changes = []): Entry => ($this->publish)(app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer), $changes);
    $this->translate = fn (Entry $entry, array $changes = []): Entry => ($this->publish)(app(EntryService::class)->translate($entry, 'en', $this->developer), $changes);
    $this->page = ($this->make)('page', 'Rólunk', ['blocks' => [($this->heading)('hu0001', 'Kik vagyunk')]]);
    $this->english = ($this->translate)($this->page, ['title' => 'About us', 'slug' => 'about-us', 'path' => '/about-us', 'blocks' => [($this->heading)('en0001', 'Who we are')]]);
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('the header is drawn in the page\'s language, the original where it is not translated', function (): void {
    $header = ($this->make)('header', 'Fejléc', ['blocks' => [($this->heading)('head01', 'Magyar fejléc')]]);

    $this->get('/en/about-us')->assertSee('Magyar fejléc');

    ($this->translate)($header, ['blocks' => [($this->heading)('head02', 'English header')]]);

    $this->get('/rolunk')->assertSee('Magyar fejléc')->assertDontSee('English header');
    $this->get('/en/about-us')->assertSee('English header')->assertDontSee('Magyar fejléc');
});

test('a global section shows its translation under the same reference', function (): void {
    $section = ($this->make)('global_section', 'Ajánlat', ['blocks' => [($this->heading)('sect01', 'Kérj ajánlatot')]]);
    ($this->translate)($section, ['blocks' => [($this->heading)('sect02', 'Ask for an offer')]]);
    $embed = ['id' => 'glob01', 'type' => 'global-section', 'settings' => ['section' => $section->id], 'style' => []];
    $this->page->forceFill(['blocks' => [$embed]])->save();
    $this->english->forceFill(['blocks' => [$embed]])->save();

    $this->get('/rolunk')->assertSee('Kérj ajánlatot');
    $this->get('/en/about-us')->assertSee('Ask for an offer')->assertDontSee('Kérj ajánlatot');
});

test('a translated menu is shown on the pages of its language', function (): void {
    $menu = app(MenuService::class)->create('Fő menü', $this->developer);
    app(MenuService::class)->save($menu, [['kind' => 'entry', 'entry_id' => $this->page->id], ['kind' => 'label', 'label' => 'Továbbiak']], $this->developer);
    ($this->make)('header', 'Fejléc', ['blocks' => [['id' => 'nav001', 'type' => 'menu', 'settings' => ['menu' => $menu->id, 'collapse' => 'never'], 'style' => []]]]);

    $english = app(MenuService::class)->translate($menu, 'en', $this->developer);
    expect($english->locale)->toBe('en')->and($english->translation_group)->toBe($menu->translation_group)
        ->and(MenuItem::query()->where('menu_id', $english->id)->where('kind', 'entry')->value('entry_id'))->toBe($this->english->id);
    MenuItem::query()->where('menu_id', $english->id)->where('kind', 'label')->update(['label' => 'More']);

    $this->get('/en/about-us')->assertSee('More')->assertDontSee('Továbbiak')->assertSee('href="/en/about-us" aria-current="page"', false);
    $this->get('/rolunk')->assertSee('Továbbiak')->assertDontSee('>More<', false);
});

test('a translated form is shown and sent in its language, the sends listed together', function (): void {
    Mail::fake();
    $form = app(FormService::class)->create('Kapcsolat', $this->developer);
    app(FormService::class)->update($form, 'Kapcsolat', $form->fields, ['confirm' => ['enabled' => true, 'field' => 'email']], $this->developer);
    $english = app(FormService::class)->translate($form->fresh(), 'en', $this->developer);
    app(FormService::class)->update($english, 'Contact', $english->fields, [...$english->settings, 'submit' => 'Send it'], $this->developer);
    $element = ['id' => 'form01', 'type' => 'form', 'settings' => ['form' => $form->id], 'style' => []];
    $this->english->forceFill(['blocks' => [$element]])->save();
    RateLimiter::clear('form:'.$english->id.'|127.0.0.1');

    $this->get('/en/about-us')->assertSee('Send it')->assertSee('value="form:'.$english->id.'"', false)->assertSee('Last name');

    $this->postJson('/en/about-us', ['_embed' => 'form:'.$english->id, '_elapsed' => '9000',
        'f' => ['nev' => ['last' => 'Smith', 'first' => 'Anna'], 'email' => 'anna@example.com', 'uzenet' => 'Hello']])->assertOk();

    expect(Submission::query()->sole()->only(['form_id', 'locale']))->toBe(['form_id' => $english->id, 'locale' => 'en']);
    Mail::assertQueued(SubmissionConfirmation::class, fn (SubmissionConfirmation $mail): bool => $mail->locale === 'en');

    $this->actingAs($this->developer)->get("/admin/forms/{$form->id}/submissions")
        ->assertInertia(fn ($page) => $page->where('submissions.total', 1)->where('multilingual', true)->where('submissions.data.0.locale', 'en'));
    $this->actingAs($this->developer)->get('/admin/forms')
        ->assertInertia(fn ($page) => $page->has('forms', 1)->where('forms.0.id', $form->id)->where('forms.0.submissions', 1)->where('forms.0.translations.en', $english->id));
});

test('menus and forms are translated by those who manage them', function (): void {
    $menu = app(MenuService::class)->create('Fő menü', $this->developer);
    $form = app(FormService::class)->create('Kapcsolat', $this->developer);
    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);
    $nobody = User::factory()->role('semmi')->create();

    $this->actingAs($nobody)->post("/admin/site/menus/{$menu->id}/translate", ['locale' => 'en'])->assertForbidden();
    $this->actingAs($nobody)->post("/admin/forms/{$form->id}/translate", ['locale' => 'en'])->assertForbidden();

    $this->actingAs($this->developer)->post("/admin/site/menus/{$menu->id}/translate", ['locale' => 'en'])->assertRedirect();
    $this->actingAs($this->developer)->post("/admin/forms/{$form->id}/translate", ['locale' => 'en'])->assertRedirect();
    $this->actingAs($this->developer)->post("/admin/forms/{$form->id}/translate", ['locale' => 'hu'])->assertSessionHasErrors('locale');

    expect(Menu::query()->where('locale', 'en')->count())->toBe(1)->and(Form::query()->where('locale', 'en')->count())->toBe(1);
});
