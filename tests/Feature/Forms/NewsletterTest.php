<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Forms\FormService;
use App\Forms\Jobs\SubscribeToNewsletter;
use App\Forms\Models\Submission;
use App\Forms\Newsletter\Newsletters;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    Mail::fake();
    Http::preventStrayRequests();
    $this->developer = User::factory()->developer()->create();
    $this->form = app(FormService::class)->create('Kapcsolat', $this->developer);
    $this->configure = function (string $provider, array $newsletter = [], bool $withField = true): void {
        app(Settings::class)->set([Newsletters::setting($provider) => $provider === 'mailchimp' ? 'abc123-us21' : 'titkos-kulcs']);
        $fields = array_values(array_filter($this->form->fields, fn (array $field): bool => $field['type'] !== 'newsletter'));

        if ($withField) {
            $fields[] = ['key' => 'hirlevel', 'type' => 'newsletter', 'label' => 'Feliratkozom'];
        }

        app(FormService::class)->update($this->form, 'Kapcsolat', $fields, ['newsletter' => ['provider' => $provider, 'list' => '42', ...$newsletter]], $this->developer);
        $this->form = $this->form->fresh();
    };
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Kapcsolat', $this->developer);
    $page->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(),
        'blocks' => [['id' => 'form01', 'type' => 'form', 'settings' => ['form' => $this->form->id], 'style' => []]]])->save();
    $this->path = $page->fresh()->path;
    $this->send = fn (array $extra = []) => $this->postJson($this->path, ['_embed' => 'form:'.$this->form->id, '_elapsed' => '9000',
        'f' => ['nev' => ['last' => 'Kiss', 'first' => 'Anna'], 'email' => 'anna@pelda.hu', 'uzenet' => 'Szia', ...$extra]]);
    RateLimiter::clear('form:'.$this->form->id.'|127.0.0.1');
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a new form starts with a name field in two boxes', function (): void {
    expect($this->form->fields[0])->toMatchArray(['key' => 'nev', 'type' => 'name', 'split' => true, 'required' => true]);
});

test('each service gets the sign-up in its own way', function (string $provider, string $url, Closure $body): void {
    Http::fake(['*' => Http::response(['id' => 1])]);
    ($this->configure)($provider);

    ($this->send)(['hirlevel' => '1'])->assertOk();

    expect(Submission::query()->sole()->newsletter)->toBe('ok');
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), $url) && $body($request->data(), $request));
})->with([
    'mailchimp' => ['mailchimp', 'https://us21.api.mailchimp.com/3.0/lists/42/members/'.md5('anna@pelda.hu'),
        fn (array $data): bool => $data['status_if_new'] === 'pending' && $data['merge_fields'] === ['FNAME' => 'Anna', 'LNAME' => 'Kiss']],
    'mailerlite' => ['mailerlite', 'https://connect.mailerlite.com/api/subscribers',
        fn (array $data, Request $request): bool => $data['groups'] === ['42'] && $data['fields'] === ['name' => 'Anna', 'last_name' => 'Kiss'] && $request->hasHeader('Authorization', 'Bearer titkos-kulcs')],
    'brevo' => ['brevo', 'https://api.brevo.com/v3/contacts',
        fn (array $data, Request $request): bool => $data['listIds'] === [42] && $request->hasHeader('api-key', 'titkos-kulcs')],
    'sender' => ['sender', 'https://api.sender.net/v2/subscribers',
        fn (array $data): bool => $data['groups'] === ['42'] && $data['firstname'] === 'Anna' && $data['lastname'] === 'Kiss'],
]);

test('brevo with double opt-in uses the confirmation template', function (): void {
    Http::fake(['*' => Http::response([], 204)]);
    ($this->configure)('brevo', ['double_optin' => true, 'template' => '7']);

    ($this->send)(['hirlevel' => '1'])->assertOk();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.brevo.com/v3/contacts/doubleOptinConfirmation'
        && $request->data()['templateId'] === 7 && $request->data()['includeListIds'] === [42]);
});

test('nobody is signed up without asking for it: a tick, or a form marked as a sign-up form', function (): void {
    Queue::fake();
    ($this->configure)('mailerlite');
    ($this->send)()->assertOk();
    Queue::assertNotPushed(SubscribeToNewsletter::class);
    expect(Submission::query()->sole()->newsletter)->toBeNull();

    // A contact form with a service set and no field: its senders asked for nothing.
    ($this->configure)('mailerlite', withField: false);
    ($this->send)()->assertOk();
    Queue::assertNotPushed(SubscribeToNewsletter::class);

    // A sign-up form: everybody, and always with the confirming e-mail.
    ($this->configure)('mailerlite', ['signup' => true, 'double_optin' => false], withField: false);
    expect($this->form->settings['newsletter']['double_optin'] ?? null)->toBeTrue();
    ($this->send)()->assertOk();
    Queue::assertPushed(SubscribeToNewsletter::class, 1);
});

test('a refusal of the service is noted on the send, the visitor still gets the thanks', function (): void {
    Http::fake(['*' => Http::response(['message' => 'Invalid group'], 422)]);
    ($this->configure)('mailerlite');

    ($this->send)(['hirlevel' => '1'])->assertOk()->assertJson(['ok' => true]);

    expect(Submission::query()->sole()->newsletter)->toBe('error|Invalid group');
});

test('the newsletter tick is never required', function (): void {
    app(FormService::class)->update($this->form, 'Kapcsolat', [...$this->form->fields, ['key' => 'hirlevel', 'type' => 'newsletter', 'label' => 'X', 'required' => true]], [], $this->developer);

    expect(collect($this->form->fresh()->fields)->firstWhere('key', 'hirlevel')['required'])->toBeFalse();
});

test('a key is kept encrypted and never sent back to the browser', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->put('/admin/site/integrations', ['keys' => ['brevo' => 'xkeysib-titok']])->assertRedirect();

    $raw = (string) DB::table('settings')->where('key', 'newsletter.brevo.key')->value('value');
    expect($raw)->not->toContain('xkeysib-titok')
        ->and(app(Newsletters::class)->key('brevo'))->toBe('xkeysib-titok');

    $this->actingAs($admin)->get('/admin/site/integrations')->assertOk()->assertDontSee('xkeysib-titok', false)
        ->assertInertia(fn ($page) => $page->component('forms/Integrations')->where('providers.2', ['key' => 'brevo', 'configured' => true]));

    // Empty keeps it, "remove" takes it away.
    $this->actingAs($admin)->put('/admin/site/integrations', ['keys' => ['brevo' => '']]);
    expect(app(Newsletters::class)->key('brevo'))->toBe('xkeysib-titok');
    $this->actingAs($admin)->put('/admin/site/integrations', ['remove' => ['brevo']]);
    expect(app(Newsletters::class)->key('brevo'))->toBe('');
});

test('the lists of a service come from the service', function (): void {
    Http::fake(['https://api.sender.net/v2/groups*' => Http::response(['data' => [['id' => 'eZ1', 'title' => 'Ügyfelek']]])]);
    app(Settings::class)->set([Newsletters::setting('sender') => 'kulcs']);

    $this->actingAs($this->developer)->getJson('/admin/forms/newsletter/sender/lists')->assertOk()->assertJson(['lists' => [['id' => 'eZ1', 'name' => 'Ügyfelek']]]);
    $this->actingAs($this->developer)->getJson('/admin/forms/newsletter/brevo/lists')->assertStatus(422);
});

test('integrations are for admins only', function (): void {
    $editor = User::factory()->create();

    $this->actingAs($editor)->get('/admin/site/integrations')->assertForbidden();
    $this->actingAs($editor)->put('/admin/site/integrations', ['keys' => ['brevo' => 'x']])->assertForbidden();
    $this->actingAs($editor)->getJson('/admin/forms/newsletter/brevo/lists')->assertForbidden();
});
