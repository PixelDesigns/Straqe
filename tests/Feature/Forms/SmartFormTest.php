<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Forms\FormService;
use App\Forms\Models\Submission;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    Mail::fake();
    $this->developer = User::factory()->developer()->create();
    $this->form = app(FormService::class)->create('Árajánlat', $this->developer);
    $this->fields = [
        ['key' => 'tipus', 'type' => 'radio', 'label' => 'Ki kéri?', 'required' => true, 'options' => ['Magánszemély', 'Cég']],
        ['key' => 'cegnev', 'type' => 'text', 'label' => 'Cégnév', 'required' => true, 'conditions' => ['match' => 'all', 'rules' => [['field' => 'tipus', 'op' => 'is', 'value' => 'Cég']]]],
        ['key' => 'meret', 'type' => 'step', 'label' => 'A lakás'],
        ['key' => 'terulet', 'type' => 'number', 'label' => 'Alapterület (m²)', 'required' => true],
        ['key' => 'csomag', 'type' => 'select', 'label' => 'Csomag', 'options' => ['Alap', 'Prémium'], 'values' => ['Prémium' => 5000]],
        ['key' => 'extrak', 'type' => 'checkboxes', 'label' => 'Extrák', 'options' => ['Ablak', 'Erkély'], 'values' => ['Ablak' => 10000, 'Erkély' => '2500']],
        ['key' => 'surgos', 'type' => 'checkbox', 'label' => 'Sürgős', 'value' => 20000],
        ['key' => 'ar', 'type' => 'calculation', 'label' => 'Várható ár', 'formula' => '{terulet} * 1200 + {csomag} + {extrak} + {surgos}', 'suffix' => ' Ft'],
    ];
    app(FormService::class)->update($this->form, 'Árajánlat', $this->fields, ['notify' => ['enabled' => false]], $this->developer);
    $this->form = $this->form->fresh();
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Ajánlatkérés', $this->developer);
    $page->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'blocks' => [['id' => 'form01', 'type' => 'form', 'settings' => ['form' => $this->form->id], 'style' => []]]])->save();
    $this->path = $page->fresh()->path;
    $this->send = fn (array $answers) => $this->postJson($this->path, ['_embed' => 'form:'.$this->form->id, '_elapsed' => '9000', 'f' => $answers]);
    RateLimiter::clear('form:'.$this->form->id.'|127.0.0.1');
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('the definition keeps the conditions, the values and the formula', function (): void {
    $fields = collect($this->form->fields)->keyBy('key');

    expect($fields['cegnev']['conditions'])->toBe(['match' => 'all', 'rules' => [['field' => 'tipus', 'op' => 'is', 'value' => 'Cég']]])
        ->and($fields['csomag']['values'])->toEqual(['Prémium' => 5000])
        ->and($fields['extrak']['values'])->toEqual(['Ablak' => 10000, 'Erkély' => 2500])
        ->and($fields['surgos']['value'])->toEqual(20000)
        ->and($fields['ar'])->toMatchArray(['formula' => '{terulet} * 1200 + {csomag} + {extrak} + {surgos}', 'decimals' => 0, 'suffix' => ' Ft', 'required' => false])
        ->and($fields['meret']['required'])->toBeFalse();
});

test('a wrong formula or condition is not saved', function (array $field): void {
    expect(fn () => app(FormService::class)->update($this->form, 'Árajánlat', [...$this->fields, $field], [], $this->developer))
        ->toThrow(ValidationException::class);
})->with([
    'reads a field below it' => [['key' => 'rossz', 'type' => 'calculation', 'label' => 'Rossz', 'formula' => '{kesobbi} * 2']],
    'not a formula' => [['key' => 'rossz', 'type' => 'calculation', 'label' => 'Rossz', 'formula' => 'system("ls")']],
    'unknown field' => [['key' => 'rossz', 'type' => 'text', 'label' => 'Rossz', 'conditions' => ['rules' => [['field' => 'nincs', 'op' => 'filled']]]]],
    'unknown comparison' => [['key' => 'rossz', 'type' => 'text', 'label' => 'Rossz', 'conditions' => ['rules' => [['field' => 'tipus', 'op' => 'regex', 'value' => '.*']]]]],
]);

test('a hidden field is not required and not kept; the server works out the result itself', function (): void {
    ($this->send)(['tipus' => 'Magánszemély', 'cegnev' => 'Becsempészett Kft.', 'terulet' => '55', 'csomag' => 'Prémium', 'extrak' => ['Ablak', 'Erkély'], 'surgos' => '1', 'ar' => '1'])
        ->assertOk()->assertJson(['ok' => true]);

    $answers = collect(Submission::query()->sole()->data)->keyBy('key');
    expect($answers->has('cegnev'))->toBeFalse()
        ->and($answers->has('meret'))->toBeFalse()
        ->and($answers['ar']['value'])->toBe("103\u{a0}500 Ft");
});

test('a field shown by its condition is checked like any other', function (): void {
    ($this->send)(['tipus' => 'Cég', 'terulet' => '40'])->assertStatus(422)->assertJsonPath('errors.cegnev', fn (string $message): bool => $message !== '');
    expect(Submission::query()->count())->toBe(0);
});

test('the page gets the steps, the conditions, the values and the logic script', function (): void {
    $html = $this->get($this->path)->assertOk()->getContent();

    expect($html)->toContain('data-texts=')
        ->toContain('<div class="b-form-step" data-title="">')
        ->toContain('<div class="b-form-step" data-title="A lakás"><p class="b-form-step-title">A lakás</p>')
        ->toContain('data-key="cegnev" data-show="{&quot;match&quot;:&quot;all&quot;')
        ->toContain('<option data-value="5000">Prémium</option>')
        ->toContain('value="Erkély" data-value="2500"')
        ->toContain('data-formula="{terulet} * 1200 + {csomag} + {extrak} + {surgos}"')
        ->toContain('CmsFormLogic.attach(document.querySelector(\'form[data-form="'.$this->form->id.'"]\'));');
});
