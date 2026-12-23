<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Forms\FormService;
use App\Forms\Models\Submission;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    Mail::fake();
    Http::preventStrayRequests();
    $this->developer = User::factory()->developer()->create();
    $this->form = app(FormService::class)->create('Kapcsolat', $this->developer);
    app(FormService::class)->update($this->form, 'Kapcsolat', $this->form->fields, ['captcha' => true], $this->developer);
    $this->use = fn (string $provider) => app(Settings::class)->set(['captcha.provider' => $provider, 'captcha.site_key' => 'nyilvanos-kulcs', 'captcha.secret' => 'titkos', 'captcha.score' => 0.5]);
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Kapcsolat', $this->developer);
    $page->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(),
        'blocks' => [['id' => 'form01', 'type' => 'form', 'settings' => ['form' => $this->form->id], 'style' => []]]])->save();
    $this->path = $page->fresh()->path;
    $this->send = fn (array $extra = []) => $this->postJson($this->path, ['_embed' => 'form:'.$this->form->id, '_elapsed' => '9000',
        'f' => ['nev' => ['last' => 'Kiss', 'first' => 'Anna'], 'email' => 'anna@pelda.hu', 'uzenet' => 'Szia'], ...$extra]);
    RateLimiter::clear('form:'.$this->form->id.'|127.0.0.1');
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('the form shows the widget of the chosen service', function (string $provider, string $expected): void {
    ($this->use)($provider);

    expect($this->get($this->path)->assertOk()->getContent())->toContain($expected)->toContain('nyilvanos-kulcs')
        ->not->toContain('<script src="https://');
})->with([
    // The service's script is only named: the form fetches it at the visitor's first touch, a page view sends nothing to the service.
    'turnstile' => ['turnstile', '<div class="b-form-captcha cf-turnstile" data-sitekey="nyilvanos-kulcs" data-cms-captcha="https://challenges.cloudflare.com/turnstile/v0/api.js"></div>'],
    'hcaptcha' => ['hcaptcha', 'class="b-form-captcha h-captcha"'],
    'recaptcha v2' => ['recaptcha_v2', 'class="b-form-captcha g-recaptcha"'],
    'recaptcha v3' => ['recaptcha_v3', 'https://www.google.com/recaptcha/api.js?render=nyilvanos-kulcs'],
]);

test('without a key nothing is shown and nothing is asked', function (): void {
    app(Settings::class)->set(['captcha.provider' => 'turnstile']);

    expect($this->get($this->path)->getContent())->not->toContain('cf-turnstile');
    ($this->send)()->assertOk();
    expect(Submission::query()->count())->toBe(1);
});

test('the answer is checked with the service, server to server', function (): void {
    ($this->use)('turnstile');
    Http::fake(['https://challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);

    ($this->send)()->assertStatus(422)->assertJson(['ok' => false]);
    ($this->send)(['cf-turnstile-response' => 'rossz'])->assertStatus(422);
    ($this->send)(['cf-turnstile-response' => 'jo'])->assertOk();

    expect(Submission::query()->count())->toBe(1);
    Http::assertSent(fn (Request $request): bool => $request['secret'] === 'titkos' && $request['response'] === 'jo');
});

test('reCAPTCHA v3 also wants a good score', function (): void {
    ($this->use)('recaptcha_v3');
    Http::fake(['https://www.google.com/*' => Http::sequence()->push(['success' => true, 'score' => 0.2])->push(['success' => true, 'score' => 0.9])]);

    ($this->send)(['g-recaptcha-response' => 'token'])->assertStatus(422);
    ($this->send)(['g-recaptcha-response' => 'token'])->assertOk();
});

test('when the service cannot be reached, the send still goes through', function (): void {
    ($this->use)('hcaptcha');
    Http::fake(fn () => throw new ConnectionException('timeout'));

    ($this->send)(['h-captcha-response' => 'valami'])->assertOk();
    expect(Submission::query()->count())->toBe(1);
});

test('the secret is kept encrypted, never shown, and dropped when the service changes', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->put('/admin/site/integrations', ['captcha' => ['provider' => 'turnstile', 'site_key' => 'site', 'secret' => 'nagyon-titkos']])->assertRedirect();

    $this->actingAs($admin)->get('/admin/site/integrations')->assertDontSee('nagyon-titkos', false)
        ->assertInertia(fn ($page) => $page->where('captcha.has_secret', true)->where('captcha.site_key', 'site'));

    $this->actingAs($admin)->put('/admin/site/integrations', ['captcha' => ['provider' => 'turnstile', 'site_key' => 'site', 'secret' => '']]);
    expect(app(Settings::class)->string('captcha.secret'))->toBe('nagyon-titkos');

    $this->actingAs($admin)->put('/admin/site/integrations', ['captcha' => ['provider' => 'hcaptcha', 'site_key' => 'site', 'secret' => '']]);
    expect(app(Settings::class)->string('captcha.secret'))->toBe('');
});

test('a field can say what it holds, and a required group of boxes says so in words', function (): void {
    app(FormService::class)->update($this->form, 'Kapcsolat', [
        ['key' => 'irsz', 'type' => 'text', 'label' => 'Irányítószám', 'autocomplete' => 'postal-code'],
        ['key' => 'varos', 'type' => 'text', 'label' => 'Város', 'autocomplete' => 'on"><script>'],
        ['key' => 'temak', 'type' => 'checkboxes', 'label' => 'Témák', 'options' => ['A', 'B'], 'required' => true],
    ], ['captcha' => false], $this->developer);

    expect($this->get($this->path)->assertOk()->getContent())
        ->toContain('autocomplete="postal-code"')
        ->not->toContain('autocomplete="on')
        ->toContain('<span class="b-form-sr"> (kötelező)</span></legend>');
});
