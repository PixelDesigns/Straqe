<?php

declare(strict_types=1);

use App\Core\Backup\Backup;
use App\Core\Backup\BackupCopies;
use App\Core\Backup\BackupService;
use App\Core\Backup\BackupStorage;
use App\Core\Backup\Destinations\FtpDestination;
use App\Core\Backup\Destinations\S3Destination;
use App\Core\Backup\Destinations\S3Signer;
use App\Core\Backup\Jobs\CopyBackup;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->storage = storage_path('framework/testing/storage-'.uniqid());
    File::ensureDirectoryExists($this->storage.'/backups');
    app()->useStoragePath($this->storage);
    config(['cms.backup_path' => $this->storage.'/backups', 'cms.media_path' => $this->storage.'/public-media']);
    Http::preventStrayRequests();
    $this->admin = User::factory()->admin()->create();
    $this->s3 = fn () => app(Settings::class)->set([
        S3Destination::SETTING => ['enabled' => true, 'endpoint' => 'https://s3.pelda.hu', 'region' => 'eu-1', 'bucket' => 'mentesek', 'path' => 'cms', 'key' => 'KULCS'],
        S3Destination::SECRET => 'titok',
    ]);
    $this->backup = function (int $bytes): Backup {
        $backup = Backup::query()->create(['kind' => Backup::MANUAL, 'status' => 'done']);
        $backup->forceFill(['file' => 'cms-mentes-proba.zip'])->save();
        $handle = fopen(app(BackupStorage::class)->path($backup), 'w');
        ftruncate($handle, $bytes);
        fclose($handle);

        return $backup;
    };
    // The page of the backups asks for the password first.
    $this->withSession(['auth.password_confirmed_at' => time()]);
});

afterEach(fn () => File::deleteDirectory($this->storage));

test('the S3 signature is the one of the AWS documentation', function (string $path, array $query, array $headers, string $signature): void {
    $signed = (new S3Signer('AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', 'us-east-1'))
        ->sign('GET', 'examplebucket.s3.amazonaws.com', $path, $query, $headers, hash('sha256', ''), gmmktime(0, 0, 0, 5, 24, 2013));

    expect($signed['authorization'])->toEndWith("Signature={$signature}");
})->with([
    'an object' => ['/test.txt', [], ['range' => 'bytes=0-9'], 'f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41'],
    'a query without a value' => ['/', ['lifecycle' => ''], [], 'fea454ca298b7da1c68078a5d1bdbfbbe0d65c699e0f91ac7a200a0136783543'],
]);

test('a finished backup goes to S3, and its copy is deleted with it', function (): void {
    ($this->s3)();
    Http::fake(['https://s3.pelda.hu/*' => Http::response('', 200)]);

    $backup = app(BackupService::class)->start(Backup::MANUAL, $this->admin)->fresh();
    $address = 'https://s3.pelda.hu/mentesek/cms/'.$backup->file;

    expect($backup->remote['s3']['status'])->toBe('done');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request->url() === $address
        && str_starts_with($request->header('authorization')[0], 'AWS4-HMAC-SHA256 Credential=KULCS/')
        && strlen($request->body()) === $backup->size);

    app(BackupService::class)->delete($backup, $this->admin);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && $request->url() === $address);
});

test('a big file goes in parts, each step going on with the next one', function (): void {
    ($this->s3)();
    Queue::fake();
    $backup = ($this->backup)(2 * S3Destination::PART + 100);
    Http::fake(fn (Request $request) => match (true) {
        str_contains($request->url(), '?uploads=') => Http::response('<InitiateMultipartUploadResult><UploadId>feltoltes-1</UploadId></InitiateMultipartUploadResult>'),
        $request->method() === 'PUT' => Http::response('', 200, ['ETag' => '"resz-'.preg_replace('/.*partNumber=(\d+).*/', '$1', $request->url()).'"']),
        default => Http::response('<CompleteMultipartUploadResult/>'),
    });

    app(BackupCopies::class)->send($backup, 's3');
    Queue::assertPushed(CopyBackup::class);
    // The deadline is over already: one part a step.
    expect(app(BackupCopies::class)->step($backup->fresh(), 's3', 0))->toBeFalse()
        ->and($backup->fresh()->remote['s3']['state']['tags'])->toBe(['"resz-1"'])
        ->and(app(BackupCopies::class)->step($backup->fresh(), 's3', 0))->toBeFalse()
        ->and(app(BackupCopies::class)->step($backup->fresh(), 's3', 0))->toBeTrue()
        ->and($backup->fresh()->remote['s3']['status'])->toBe('done');

    $parts = collect(Http::recorded())->map(fn (array $pair): Request => $pair[0])->filter(fn (Request $request): bool => $request->method() === 'PUT');
    expect($parts->map(fn (Request $request): int => strlen($request->body()))->values()->all())->toBe([S3Destination::PART, S3Destination::PART, 100]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && str_contains($request->body(), '<PartNumber>3</PartNumber><ETag>"resz-3"</ETag>'));
});

test('a refused copy says why, and can be sent again; the backup itself is fine', function (): void {
    ($this->s3)();
    Http::fakeSequence('https://s3.pelda.hu/*')
        ->push('<Error><Code>AccessDenied</Code><Message>Access Denied</Message></Error>', 403)
        ->push('', 200);
    $backup = ($this->backup)(100);
    app(BackupCopies::class)->start($backup);

    expect($backup->fresh()->remote['s3'])->toMatchArray(['status' => 'failed', 'error' => __('core.backups.remote_errors.denied').' (Access Denied)'])
        ->and($backup->fresh()->status)->toBe('done');

    $this->actingAs($this->admin)->post("/admin/system/backups/{$backup->id}/send/s3")->assertRedirect();
    expect($backup->fresh()->remote['s3']['status'])->toBe('done');
});

test('the backup made before a restore stays here', function (): void {
    ($this->s3)();
    Queue::fake();
    $backup = ($this->backup)(100);
    $backup->forceFill(['kind' => Backup::SAFETY])->save();
    app(BackupCopies::class)->start($backup);

    Queue::assertNothingPushed();
});

test('the secrets are stored encrypted and never go back to the browser', function (): void {
    $this->actingAs($this->admin)->put('/admin/system/backups/s3', [
        'enabled' => true, 'endpoint' => 'https://s3.pelda.hu', 'region' => 'eu-1', 'bucket' => 'mentesek', 'path' => '', 'key' => 'KULCS', 'secret' => 'nagyon-titkos',
    ])->assertSessionHasNoErrors();

    $page = $this->get('/admin/system/backups')->assertOk();
    expect($page->inertiaProps('destinations.s3.has_secret'))->toBeTrue()
        ->and($page->getContent())->not->toContain('nagyon-titkos')
        ->and((string) DB::table('settings')->where('key', S3Destination::SECRET)->value('value'))->not->toContain('nagyon-titkos')
        ->and(app(Settings::class)->string(S3Destination::SECRET))->toBe('nagyon-titkos');

    // Only an https address, and nothing that could hide another one.
    $this->put('/admin/system/backups/s3', ['enabled' => true, 'endpoint' => 'http://s3.pelda.hu', 'bucket' => 'b', 'key' => 'k'])->assertSessionHasErrors('endpoint');
    $this->put('/admin/system/backups/s3', ['enabled' => true, 'endpoint' => 'https://a@b.hu', 'bucket' => 'b', 'key' => 'k'])->assertSessionHasErrors('endpoint');
});

test('the stored password does not go to another server by itself', function (): void {
    $form = ['enabled' => true, 'protocol' => 'sftp', 'host' => 'mentes.pelda.hu', 'port' => 22, 'username' => 'cms', 'path' => 'mentesek'];
    $this->actingAs($this->admin)->put('/admin/system/backups/ftp', [...$form, 'password' => 'jelszo-1'])->assertSessionHasNoErrors();
    app(Settings::class)->set([FtpDestination::SETTING => [...app(FtpDestination::class)->config(), 'fingerprint' => 'SHA256:regi']]);

    // The same server: the password stays, the server's key too.
    $this->put('/admin/system/backups/ftp', [...$form, 'path' => 'mashova'])->assertSessionHasNoErrors();
    expect(app(Settings::class)->string(FtpDestination::PASSWORD))->toBe('jelszo-1')
        ->and(app(FtpDestination::class)->config()['fingerprint'])->toBe('SHA256:regi');

    $this->put('/admin/system/backups/ftp', [...$form, 'host' => 'tamado.pelda.hu'])->assertSessionHasErrors('password');
    $this->put('/admin/system/backups/ftp', [...$form, 'host' => 'uj.pelda.hu', 'password' => 'jelszo-2'])->assertSessionHasNoErrors();
    expect(app(FtpDestination::class)->config())->toMatchArray(['host' => 'uj.pelda.hu', 'fingerprint' => '']);

    $this->put('/admin/system/backups/ftp', [...$form, 'path' => '../masik'])->assertSessionHasErrors('path');
});

test('a server that does not answer is told in words', function (string $protocol): void {
    app(Settings::class)->set([
        FtpDestination::SETTING => ['enabled' => true, 'protocol' => $protocol, 'host' => '127.0.0.1', 'port' => 1, 'username' => 'cms', 'path' => ''],
        FtpDestination::PASSWORD => 'x',
    ]);

    $this->actingAs($this->admin)->postJson('/admin/system/backups/test/ftp')->assertOk()
        ->assertJson(['ok' => false])->assertJsonPath('message', fn (string $message): bool => str_starts_with($message, __('core.backups.remote_errors.connection')));
})->with(['sftp', 'ftps']);

test('plain FTP is refused: a whole database does not travel in the clear', function (): void {
    app(Settings::class)->set([
        FtpDestination::SETTING => ['enabled' => true, 'protocol' => 'ftp', 'host' => '127.0.0.1', 'port' => 1, 'username' => 'cms', 'path' => ''],
        FtpDestination::PASSWORD => 'x',
    ]);

    $this->actingAs($this->admin)->postJson('/admin/system/backups/test/ftp')->assertOk()
        ->assertJson(['ok' => false, 'message' => __('core.backups.remote_errors.insecure')]);
    // And it cannot be chosen any more.
    $this->put('/admin/system/backups/ftp', ['enabled' => true, 'protocol' => 'ftp', 'host' => 'pelda.hu', 'port' => 21, 'username' => 'cms', 'password' => 'x', 'path' => ''])->assertSessionHasErrors('protocol');
});

test('the places are for those who manage the backups', function (): void {
    $this->actingAs(User::factory()->role(Role::EDITOR)->create());
    $backup = ($this->backup)(10);

    $this->put('/admin/system/backups/s3', [])->assertForbidden();
    $this->put('/admin/system/backups/ftp', [])->assertForbidden();
    $this->post('/admin/system/backups/test/s3')->assertForbidden();
    $this->post("/admin/system/backups/{$backup->id}/send/s3")->assertForbidden();
});
