<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Forms\FormService;
use App\Forms\Models\Form;
use App\Forms\Models\Submission;
use App\Rendering\Cache\PageCache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->form = app(FormService::class)->create('Kapcsolat', $this->developer);
    app(FormService::class)->update($this->form, 'Kapcsolat', [
        ...$this->form->fields,
        ['key' => 'tema', 'type' => 'select', 'label' => 'Téma', 'options' => ['Ajánlat', 'Egyéb'], 'required' => true],
        ['key' => 'adatkezeles', 'type' => 'checkbox', 'label' => 'Elfogadom', 'required' => true, 'link' => ['url' => '/adatkezeles', 'text' => 'az adatkezelést']],
        ['key' => 'forras', 'type' => 'hidden', 'label' => 'Forrás', 'default' => 'weboldal'],
    ], ['submit' => 'Elküldöm'], $this->developer);
    $this->form = $this->form->fresh();
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Kapcsolat', $this->developer);
    $page->forceFill([
        'status' => EntryStatus::Published,
        'published_at' => now()->subHour(),
        'blocks' => [['id' => 'form01', 'type' => 'form', 'settings' => ['form' => $this->form->id], 'style' => []]],
    ])->save();
    $this->page = $page->fresh();
    $this->valid = [
        '_embed' => 'form:'.$this->form->id,
        '_elapsed' => '8000',
        'f' => ['nev' => ['last' => 'Kiss', 'first' => 'Anna'], 'email' => 'anna@pelda.hu', 'uzenet' => 'Kérnék egy ajánlatot.', 'tema' => 'Ajánlat', 'adatkezeles' => '1', 'forras' => 'weboldal'],
    ];
    RateLimiter::clear('form:'.$this->form->id.'|127.0.0.1');
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('the form element shows the form on the page, with its fields and traps', function (): void {
    $html = $this->get($this->page->path)->assertOk()->getContent();

    expect($html)->toContain('<form class="b-form-body" method="post" action="'.$this->page->path.'" data-form="'.$this->form->id.'" data-name="'.$this->form->name.'" data-cms-lead>')
        ->toContain('name="_website"')
        ->toContain('<input class="b-form-input" type="email" name="f[email]"')
        ->toContain('<option data-value="0">Ajánlat</option>')
        ->toContain('<a href="/adatkezeles" target="_blank" rel="noopener">az adatkezelést</a>')
        ->toContain('<input type="hidden" name="f[forras]" value="weboldal">')
        ->toContain('<button class="b-form-submit" type="submit">Elküldöm</button>');
});

test('a send without JavaScript is kept and comes back as a thank-you page', function (): void {
    $this->post($this->page->path, $this->valid)
        ->assertStatus(303)
        ->assertRedirect($this->page->path.'?kuldve='.rawurlencode('form:'.$this->form->id));

    $submission = Submission::query()->sole();
    expect($submission->form_id)->toBe($this->form->id)
        ->and($submission->page)->toBe($this->page->path)
        ->and(collect($submission->data)->firstWhere('key', 'nev')['parts'])->toBe(['last' => 'Kiss', 'first' => 'Anna'])
        ->and(collect($submission->data)->pluck('value', 'key')->all())->toMatchArray(['nev' => 'Kiss Anna', 'tema' => 'Ajánlat', 'adatkezeles' => 'Igen', 'forras' => 'weboldal']);

    $this->get($this->page->path.'?kuldve='.rawurlencode('form:'.$this->form->id))
        ->assertOk()->assertSee('Köszönjük, az üzenetedet megkaptuk.', false)->assertDontSee('<form class="b-form-body"', false);
});

test('errors come back on the same page, with what was typed', function (): void {
    $sent = $this->valid;
    $sent['f']['email'] = 'nem-email';
    unset($sent['f']['adatkezeles']);

    $html = $this->post($this->page->path, $sent)->assertStatus(422)->getContent();

    expect($html)->toContain('value="Kiss"')->toContain('autocomplete="given-name"')
        ->toContain('aria-invalid="true"')
        ->toContain('Nézd át a pirossal jelölt mezőket.')
        ->and(Submission::query()->count())->toBe(0);
});

test('with JavaScript the answer is JSON', function (): void {
    $this->postJson($this->page->path, $this->valid)->assertOk()->assertJson(['ok' => true, 'redirect' => null]);

    $sent = $this->valid;
    $sent['f']['tema'] = 'Hackelés';
    $this->postJson($this->page->path, $sent)->assertStatus(422)->assertJsonStructure(['errors' => ['tema']]);
});

test('a robot gets the same thank-you, but nothing is kept', function (array $changes): void {
    $sent = array_replace_recursive($this->valid, $changes);

    $this->postJson($this->page->path, $sent)->assertOk()->assertJson(['ok' => true]);

    expect(Submission::query()->count())->toBe(0);
})->with([
    'trap filled in' => [['_website' => 'http://spam.example']],
    'too fast' => [['_elapsed' => '900']],
    'too many links' => [['f' => ['uzenet' => 'http://a.hu http://b.hu www.c.hu https://d.hu']]],
]);

test('one address can send a form only a few times a minute', function (): void {
    foreach (range(1, 5) as $ignored) {
        $this->postJson($this->page->path, $this->valid)->assertOk();
    }

    $this->postJson($this->page->path, $this->valid)->assertStatus(429);
    expect(Submission::query()->count())->toBe(5);
});

test('a form refuses broken fields', function (array $fields): void {
    expect(fn () => app(FormService::class)->update($this->form, 'X', $fields, [], $this->developer))->toThrow(ValidationException::class);
})->with([
    'same key twice' => [[['key' => 'a', 'type' => 'text', 'label' => 'A'], ['key' => 'a', 'type' => 'email', 'label' => 'B']]],
    'bad key' => [[['key' => 'Név!', 'type' => 'text', 'label' => 'Név']]],
    'unknown type' => [[['key' => 'a', 'type' => 'php', 'label' => 'A']]],
    'choices without options' => [[['key' => 'a', 'type' => 'radio', 'label' => 'A', 'options' => []]]],
]);

test('the page with a form is still stored in the page cache', function (): void {
    $this->get($this->page->path)->assertOk();

    expect(app(PageCache::class)->count())->toBe(1);
});

test('forms are managed by admins; editors only see the list', function (): void {
    $editor = User::factory()->role(Role::EDITOR)->create();

    $this->actingAs($editor)->get('/admin/forms')->assertOk();
    $this->actingAs($editor)->get("/admin/forms/{$this->form->id}/edit")->assertForbidden();
    $this->actingAs($editor)->put("/admin/forms/{$this->form->id}", ['name' => 'X', 'fields' => [], 'settings' => []])->assertForbidden();
    $this->actingAs($editor)->post('/admin/forms', ['name' => 'X'])->assertForbidden();
    $this->actingAs($editor)->delete("/admin/forms/{$this->form->id}")->assertForbidden();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get("/admin/forms/{$this->form->id}/edit")->assertOk();
    $this->actingAs($admin)->post('/admin/forms', ['name' => 'Ajánlatkérés'])->assertRedirect();
    expect(Form::query()->where('name', 'Ajánlatkérés')->exists())->toBeTrue();
});
