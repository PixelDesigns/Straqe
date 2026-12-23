<?php

declare(strict_types=1);

use App\Core\Activity\ActivityLogger;
use App\Core\Backup\Restored;
use App\Core\Models\ActivityLogEntry;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Privacy\ErasureLedger;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Forms\FormService;
use App\Forms\Models\Submission;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    // The ZIP for the person is written under storage: not into the real one.
    $this->storage = storage_path('framework/testing/storage-'.uniqid());
    File::ensureDirectoryExists($this->storage);
    app()->useStoragePath($this->storage);
    Storage::fake('local');
    $this->admin = User::factory()->admin()->create();
    $this->form = app(FormService::class)->create('Ajánlatkérés', User::factory()->developer()->create());
    $this->send = function (string $email, string $message, ?string $when = null): Submission {
        $data = [
            ['key' => 'email', 'label' => 'E-mail', 'type' => 'email', 'value' => $email],
            ['key' => 'message', 'label' => 'Üzenet', 'type' => 'textarea', 'value' => $message],
        ];
        $submission = Submission::query()->forceCreate(['form_id' => $this->form->id, 'data' => $data, 'search' => "{$email} {$message}", 'created_at' => $when ?? now()]);
        $path = "form-uploads/{$submission->id}/cv.pdf";
        Storage::disk('local')->put($path, '%PDF-1.4 ...');
        $submission->files()->forceCreate(['field' => 'cv', 'name' => 'önéletrajz.pdf', 'path' => $path, 'mime' => 'application/pdf', 'size' => 12]);

        return $submission;
    };
});

afterEach(fn () => File::deleteDirectory($this->storage));

test('a person\'s sends are found by their exact e-mail address only', function (): void {
    ($this->send)('Anna@Pelda.hu', 'Kérek ajánlatot');
    ($this->send)('hanna@pelda.hu', 'Más ember');
    ($this->send)('bela@pelda.hu', 'Anna@pelda.hu ajánlotta');
    // An old send without the search text is found too.
    ($this->send)('anna@pelda.hu', 'Régebbi')->forceFill(['search' => null])->save();

    $response = $this->actingAs($this->admin)->postJson('/admin/site/privacy/find', ['email' => 'anna@pelda.hu'])->assertOk();
    $response = collect($response->json('sources'))->keyBy('key');

    expect($response['forms']['items'])->toHaveCount(2)
        ->and(collect($response['forms']['items'])->pluck('fields.Üzenet')->sort()->values()->all())->toBe(['Kérek ajánlatot', 'Régebbi'])
        ->and($response['forms']['items'][0]['files'])->toBe(['önéletrajz.pdf']);
});

test('the export is a ZIP with a readable summary, JSON and the files', function (): void {
    ($this->send)('anna@pelda.hu', '<script>alert(1)</script>');

    $response = $this->actingAs($this->admin)->post('/admin/site/privacy/export', ['email' => 'anna@pelda.hu'])->assertOk();
    $file = $response->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    $zip->open($file);
    $html = (string) $zip->getFromName('adatok.html');
    $json = json_decode((string) $zip->getFromName('adatok.json'), true);
    $names = array_map(fn (int $index): string => (string) $zip->getNameIndex($index), range(0, $zip->numFiles - 1));
    $zip->close();

    expect($html)->toContain('anna@pelda.hu személyes adatai')->toContain('&lt;script&gt;')->not->toContain('<script>alert')
        ->and($json['sources']['forms']['items'][0]['fields']['Üzenet'])->toBe('<script>alert(1)</script>')
        ->and(collect($names)->contains(fn (string $name): bool => str_ends_with($name, '/önéletrajz.pdf')))->toBeTrue()
        ->and(ActivityLogEntry::query()->where('action', 'privacy.exported')->value('meta'))->not->toContain('anna');
});

test('erasing deletes the sends with their files, and the log keeps no address', function (): void {
    $mine = ($this->send)('anna@pelda.hu', 'Első');
    ($this->send)('anna@pelda.hu', 'Második');
    $other = ($this->send)('bela@pelda.hu', 'Béla');

    $this->actingAs($this->admin)->post('/admin/site/privacy/erase', ['email' => 'anna@pelda.hu'])->assertSessionHasErrors('confirm');
    $this->actingAs($this->admin)->post('/admin/site/privacy/erase', ['email' => 'anna@pelda.hu', 'confirm' => true])->assertSessionHasNoErrors();

    expect(Submission::query()->pluck('id')->all())->toBe([$other->id])
        ->and(Storage::disk('local')->exists("form-uploads/{$mine->id}/cv.pdf"))->toBeFalse()
        ->and(Storage::disk('local')->exists("form-uploads/{$other->id}/cv.pdf"))->toBeTrue()
        ->and(json_encode(ActivityLogEntry::query()->where('action', 'privacy.erased')->first()?->meta))->toBe('{"count":2}');
});

test('the automatic deletion takes what is older than the months set, only when set', function (): void {
    $old = ($this->send)('anna@pelda.hu', 'Régi', now()->subMonths(13)->toDateTimeString());
    $new = ($this->send)('anna@pelda.hu', 'Új', now()->subMonths(2)->toDateTimeString());

    app(PersonalData::class)->purge();
    expect(Submission::query()->count())->toBe(2);

    $this->actingAs($this->admin)->put('/admin/site/privacy', ['retention' => ['forms' => 7]])->assertSessionHasErrors('retention.forms');
    $this->actingAs($this->admin)->put('/admin/site/privacy', ['retention' => ['forms' => 12]])->assertSessionHasNoErrors();
    expect(app(PersonalData::class)->purge())->toBe(['forms' => 1])
        ->and(Submission::query()->pluck('id')->all())->toBe([$new->id])
        ->and(Storage::disk('local')->exists("form-uploads/{$old->id}/cv.pdf"))->toBeFalse();
});

test('the activity log forgets the IP address after 90 days and the entry after the kept days', function (): void {
    app(ActivityLogger::class)->log('test.recent');
    app(ActivityLogger::class)->log('test.old');
    app(ActivityLogger::class)->log('test.ancient');
    ActivityLogEntry::query()->update(['ip' => '203.0.113.5']);
    ActivityLogEntry::query()->where('action', 'test.old')->update(['created_at' => now()->subDays(100)]);
    ActivityLogEntry::query()->where('action', 'test.ancient')->update(['created_at' => now()->subDays(800)]);

    app(ActivityLogger::class)->prune(app(Settings::class)->integer('log.retention_days'));

    expect(ActivityLogEntry::query()->where('action', 'like', 'test.%')->orderBy('action')->pluck('ip', 'action')->all())->toBe(['test.old' => null, 'test.recent' => '203.0.113.5']);
});

test('only those with the privacy right reach the tools', function (): void {
    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);
    $editor = User::factory()->create();

    foreach ([User::factory()->role('semmi')->create(), $editor] as $user) {
        $this->actingAs($user)->get('/admin/site/privacy')->assertForbidden();
        $this->actingAs($user)->postJson('/admin/site/privacy/find', ['email' => 'a@b.hu'])->assertForbidden();
        $this->actingAs($user)->post('/admin/site/privacy/export', ['email' => 'a@b.hu'])->assertForbidden();
        $this->actingAs($user)->post('/admin/site/privacy/erase', ['email' => 'a@b.hu', 'confirm' => true])->assertForbidden();
        $this->actingAs($user)->put('/admin/site/privacy', ['retention' => []])->assertForbidden();
    }

    $this->actingAs($this->admin)->get('/admin/site/privacy')->assertOk()
        ->assertInertia(fn ($page) => $page->where('sources', fn ($sources): bool => // Sends are kept for two years unless the site says otherwise.
        collect($sources)->firstWhere('key', 'forms')['retention'] === 24));
});

test('the page lists what the site keeps in a browser and who gets data, as it is set up now', function (): void {
    $names = fn (): array => collect($this->actingAs($this->admin)->get('/admin/site/privacy')->assertOk()->viewData('page')['props']['disclosures'])
        ->map(fn (array $items): array => array_column($items, 'name'))->all();

    expect($names()['storage'])->not->toContain('_ga, _ga_*')->not->toContain('cms_consent')
        ->and($names()['services'])->not->toContain('Google Tag Manager');

    app(Settings::class)->set(['tracking.ga4' => 'G-ABC1234567', 'tracking.gtm' => 'GTM-ABC1234']);

    expect($names()['storage'])->toContain('_ga, _ga_*')->toContain('cms_consent')
        ->and($names()['services'])->toContain('Google Tag Manager');
});

test('who was erased stays erased when an older backup comes back', function (): void {
    $ledger = app(ErasureLedger::class);
    File::delete(config()->string('cms.erasure_ledger'));
    $erased = [];

    app(PersonalData::class)->erase('Anna@Pelda.hu');

    // Kept outside the database, and not as plain text.
    expect((string) file_get_contents(config()->string('cms.erasure_ledger')))->not->toContain('anna@pelda.hu');
    expect($ledger->replay(function (string $email) use (&$erased): void {
        $erased[] = $email;
    }))->toBe(1)->and($erased)->toBe(['anna@pelda.hu']);

    // A restore does them again, without writing them down a second time.
    event(new Restored);
    expect($ledger->replay(fn (string $email) => null))->toBe(1);

    $this->travel(ErasureLedger::DAYS + 1)->days();
    $ledger->prune();
    expect($ledger->replay(fn (string $email) => null))->toBe(0);
    File::delete(config()->string('cms.erasure_ledger'));
});
