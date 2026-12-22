<?php

declare(strict_types=1);

use App\Core\Backup\Backup;
use App\Core\Backup\BackupCopies;
use App\Core\Backup\BackupService;
use App\Core\Backup\BackupStorage;
use App\Core\Backup\Destinations\CloudDestination;
use App\Core\Backup\Destinations\Destinations;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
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
    $this->connected = fn (string $cloud) => app(Settings::class)->set([
        "backup.{$cloud}" => ['enabled' => true, 'client_id' => 'kliens-1', 'account' => 'anna@pelda.hu'],
        "backup.{$cloud}_secret" => 'titok', "backup.{$cloud}_token" => 'frissito',
    ]);
    // Bytes that differ, so a piece in the wrong place shows.
    $this->backup = function (int $bytes): Backup {
        $backup = Backup::query()->create(['kind' => Backup::MANUAL, 'status' => 'done']);
        $backup->forceFill(['file' => 'cms-mentes-proba.zip'])->save();
        file_put_contents(app(BackupStorage::class)->path($backup), substr(str_repeat(random_bytes(65521), intdiv($bytes, 65521) + 1), 0, $bytes));

        return $backup;
    };
    $this->until = function (Backup $backup, string $cloud): int {
        for ($steps = 1; $steps < 20 && ! app(BackupCopies::class)->step($backup->fresh(), $cloud, 0); $steps++);

        return $steps;
    };
    // The page of the backups asks for the password first.
    $this->withSession(['auth.password_confirmed_at' => time()]);
});

afterEach(fn () => File::deleteDirectory($this->storage));

/** Google Drive as its documentation describes it: one resumable session, a folder, files by name. */
function fakeGoogle(stdClass $drive): void
{
    $drive->bytes = '';
    $drive->files = [];
    $drive->gone = false;
    Http::fake(function (Request $request) use ($drive) {
        $url = $request->url();

        if (str_starts_with($url, 'https://oauth2.googleapis.com/token')) {
            return Http::response(['access_token' => 'hozzaferes', 'expires_in' => 3599, 'refresh_token' => 'frissito', 'scope' => 'https://www.googleapis.com/auth/drive.file']);
        }

        if ($url === 'https://oauth2.googleapis.com/revoke') {
            return Http::response('{}');
        }

        if ($request->header('Authorization')[0] !== 'Bearer hozzaferes') {
            return Http::response(['error' => ['message' => 'Invalid Credentials']], 401);
        }

        if (str_contains($url, '/drive/v3/about')) {
            return Http::response(['user' => ['emailAddress' => 'anna@pelda.hu']]);
        }

        if (str_contains($url, 'uploadType=resumable')) {
            $drive->name = $request->data()['name'];
            $drive->parents = $request->data()['parents'];
            $drive->bytes = '';
            $drive->gone = false;

            return Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/drive/v3/files?upload_id=munkamenet']);
        }

        if (str_contains($url, 'upload_id=munkamenet')) {
            if ($drive->gone) {
                return Http::response('', 404);
            }

            preg_match('#^bytes (?:\*|(\d+)-(\d+))/(\d+)$#', $request->header('Content-Range')[0], $range);

            if ($range[1] !== '') {
                expect((int) $range[1])->toBe(strlen($drive->bytes))->and((int) $range[2] - (int) $range[1] + 1)->toBe(strlen($request->body()));
                $drive->bytes .= $request->body();
            }

            if (strlen($drive->bytes) === (int) $range[3]) {
                $drive->files['fajl-1'] = $drive->name;

                return Http::response(['id' => 'fajl-1']);
            }

            return Http::response('', 308, $drive->bytes === '' ? [] : ['Range' => 'bytes=0-'.(strlen($drive->bytes) - 1)]);
        }

        if ($request->method() === 'DELETE') {
            unset($drive->files[basename($url)]);

            return Http::response('', 204);
        }

        if ($request->method() === 'POST') {
            $drive->files['mappa-1'] = $request->data()['name'];

            return Http::response(['id' => 'mappa-1']);
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $found = array_filter($drive->files, fn (string $name): bool => str_contains($query['q'], "name = '{$name}'"));

        return Http::response(['files' => array_map(fn (string $id): array => ['id' => $id], array_keys($found))]);
    });
}

/** Dropbox as its documentation describes it: an upload session and one folder. */
function fakeDropbox(stdClass $box): void
{
    $box->bytes = '';
    $box->files = [];
    Http::fake(function (Request $request) use ($box) {
        $url = $request->url();

        if (str_contains($url, '/oauth2/token')) {
            return Http::response(['access_token' => 'hozzaferes', 'expires_in' => 14400, 'refresh_token' => 'frissito', 'scope' => 'account_info.read files.content.write']);
        }

        $argument = json_decode($request->header('Dropbox-API-Arg')[0] ?? 'null', true);

        switch (basename($url)) {
            case 'get_current_account':
                return Http::response(['email' => 'anna@pelda.hu']);
            case 'start':
                $box->bytes = '';

                return Http::response(['session_id' => 'munkamenet']);
            case 'append_v2':
                if ($argument['cursor']['offset'] !== strlen($box->bytes)) {
                    return Http::response(['error_summary' => 'incorrect_offset/..', 'error' => ['.tag' => 'incorrect_offset', 'correct_offset' => strlen($box->bytes)]], 409);
                }

                $box->bytes .= $request->body();

                return Http::response('{}');
            case 'finish':
                expect($argument['cursor']['offset'])->toBe(strlen($box->bytes));
                $box->files[$argument['commit']['path']] = strlen($box->bytes);

                return Http::response(['id' => 'id:1']);
            case 'delete_v2':
                $path = $request->data()['path'];

                if (! isset($box->files[$path])) {
                    return Http::response(['error_summary' => 'path_lookup/not_found/', 'error' => ['.tag' => 'path_lookup', 'path_lookup' => ['.tag' => 'not_found']]], 409);
                }

                unset($box->files[$path]);

                return Http::response(['metadata' => []]);
            default:
                return Http::response('{}');
        }
    });
}

test('a big backup goes to Google Drive in pieces, into its own folder, and is deleted there', function (): void {
    ($this->connected)('google');
    Queue::fake();
    $drive = new stdClass;
    fakeGoogle($drive);
    $backup = ($this->backup)(2 * CloudDestination::PART + 1234);
    app(BackupCopies::class)->send($backup, 'google');

    expect(($this->until)($backup, 'google'))->toBe(3)
        ->and(md5($drive->bytes))->toBe(md5_file(app(BackupStorage::class)->path($backup)))
        ->and($drive->name)->toBe('cms-mentes-proba.zip')
        ->and($drive->parents)->toBe(['mappa-1'])
        ->and($drive->files['mappa-1'])->toStartWith('Straqe backups – ')
        ->and($backup->fresh()->remote['google']['status'])->toBe('done');

    app(Destinations::class)->find('google')->delete('cms-mentes-proba.zip');
    expect(array_keys($drive->files))->toBe(['mappa-1']);
});

test('an upload Google has forgotten begins again', function (): void {
    ($this->connected)('google');
    Queue::fake();
    $drive = new stdClass;
    fakeGoogle($drive);
    $backup = ($this->backup)(CloudDestination::PART + 10);
    app(BackupCopies::class)->send($backup, 'google');
    app(BackupCopies::class)->step($backup->fresh(), 'google', 0);
    $drive->gone = true;

    ($this->until)($backup, 'google');
    expect($backup->fresh()->remote['google']['status'])->toBe('done')
        ->and(md5($drive->bytes))->toBe(md5_file(app(BackupStorage::class)->path($backup)));
});

test('a big backup goes to Dropbox, even when the answer to a piece was lost', function (): void {
    ($this->connected)('dropbox');
    Queue::fake();
    $box = new stdClass;
    fakeDropbox($box);
    $backup = ($this->backup)(2 * CloudDestination::PART + 1234);
    app(BackupCopies::class)->send($backup, 'dropbox');
    app(BackupCopies::class)->step($backup->fresh(), 'dropbox', 0);
    // The second piece got there, but here nobody knows.
    $box->bytes .= substr((string) file_get_contents(app(BackupStorage::class)->path($backup)), CloudDestination::PART, CloudDestination::PART);

    ($this->until)($backup, 'dropbox');
    expect($backup->fresh()->remote['dropbox']['status'])->toBe('done')
        ->and(md5($box->bytes))->toBe(md5_file(app(BackupStorage::class)->path($backup)))
        ->and(array_keys($box->files))->toBe(['/cms-mentes-proba.zip']);

    $dropbox = app(Destinations::class)->find('dropbox');
    $dropbox->delete('cms-mentes-proba.zip');
    expect($box->files)->toBe([]);
    // Gone already: nothing to do, not an error.
    $dropbox->delete('cms-mentes-proba.zip');
});

test('network trouble is tried again, then told; a withdrawn right is told at once', function (): void {
    ($this->connected)('dropbox');
    Queue::fake();
    Http::fake(['https://api.dropboxapi.com/oauth2/token' => Http::response(['access_token' => 'a', 'expires_in' => 14400]), '*' => Http::response('', 503)]);
    $backup = ($this->backup)(100);
    app(BackupCopies::class)->send($backup, 'dropbox');

    expect(app(BackupCopies::class)->step($backup->fresh(), 'dropbox', 0))->toBeFalse()
        ->and($backup->fresh()->remote['dropbox'])->toMatchArray(['status' => 'running', 'tries' => 1])
        ->and(($this->until)($backup, 'dropbox'))->toBe(3)
        ->and($backup->fresh()->remote['dropbox']['status'])->toBe('failed');

    ($this->connected)('google');
    Http::swap(new Factory);
    Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);
    app(BackupCopies::class)->send($backup, 'google');

    expect(app(BackupCopies::class)->step($backup->fresh(), 'google', 0))->toBeTrue()
        ->and($backup->fresh()->remote['google']['error'])->toBe(__('core.backups.remote_errors.reconnect'));
});

test('connecting an account: there, back, and only the one this session asked for', function (string $cloud, string $host): void {
    $cloud === 'google' ? fakeGoogle(new stdClass) : fakeDropbox(new stdClass);
    $this->actingAs($this->admin)->put("/admin/system/backups/cloud/{$cloud}", ['enabled' => false, 'client_id' => 'kliens-1', 'client_secret' => 'titok'])->assertSessionHasNoErrors();

    $away = $this->post("/admin/system/backups/cloud/{$cloud}/connect", [], ['X-Inertia' => 'true'])->assertStatus(409)->headers->get('X-Inertia-Location');
    parse_str((string) parse_url((string) $away, PHP_URL_QUERY), $query);
    expect(parse_url((string) $away, PHP_URL_HOST))->toBe($host)
        ->and($query)->toMatchArray(['client_id' => 'kliens-1', 'response_type' => 'code', 'redirect_uri' => url("/admin/system/backups/cloud/{$cloud}/callback")])
        ->and($away)->not->toContain('titok');

    // Somebody else's link: refused, and the word is used up.
    $this->get("/admin/system/backups/cloud/{$cloud}/callback?code=idegen&state=mas")->assertRedirect('/admin/system/backups');
    expect(app(Settings::class)->string("backup.{$cloud}_token"))->toBe('');
    $this->get("/admin/system/backups/cloud/{$cloud}/callback?code=k&state={$query['state']}");
    expect(app(Settings::class)->string("backup.{$cloud}_token"))->toBe('');

    $away = $this->post("/admin/system/backups/cloud/{$cloud}/connect", [], ['X-Inertia' => 'true'])->headers->get('X-Inertia-Location');
    parse_str((string) parse_url((string) $away, PHP_URL_QUERY), $query);
    $this->get("/admin/system/backups/cloud/{$cloud}/callback?code=jo&state={$query['state']}")->assertRedirect('/admin/system/backups');

    $place = app(Destinations::class)->clouds()[$cloud];
    expect($place->isEnabled())->toBeTrue()->and($place->config()['account'])->toBe('anna@pelda.hu')
        ->and((string) DB::table('settings')->where('key', "backup.{$cloud}_token")->value('value'))->not->toContain('frissito')
        ->and((string) Cache::get("backup.access.{$cloud}"))->not->toContain('hozzaferes');
    $page = $this->get('/admin/system/backups')->assertOk();
    expect($page->inertiaProps("destinations.{$cloud}.connected"))->toBeTrue()
        ->and($page->getContent())->not->toContain('frissito')->not->toContain('titok');

    // Another client is another application: the account goes.
    $this->put("/admin/system/backups/cloud/{$cloud}", ['enabled' => true, 'client_id' => 'kliens-2'])->assertSessionHasErrors('client_secret');
    $this->put("/admin/system/backups/cloud/{$cloud}", ['enabled' => true, 'client_id' => 'kliens-2', 'client_secret' => 'uj'])->assertSessionHasNoErrors();
    expect($place->isConnected())->toBeFalse()->and($place->config()['enabled'])->toBeFalse();
})->with(['google' => ['google', 'accounts.google.com'], 'dropbox' => ['dropbox', 'www.dropbox.com']]);

test('without the right to write files the account is not connected', function (): void {
    ($this->connected)('google');
    app(Settings::class)->set(['backup.google_token' => '']);
    Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'a', 'refresh_token' => 'f', 'expires_in' => 3599, 'scope' => 'openid'])]);

    expect(fn () => app(Destinations::class)->clouds()['google']->connect('kod', 'https://pelda.hu'))->toThrow(__('core.backups.remote_errors.scope'))
        ->and(app(Destinations::class)->clouds()['google']->isConnected())->toBeFalse();
});

test('taking the account off forgets it, and a new backup does not go there', function (): void {
    ($this->connected)('google');
    fakeGoogle(new stdClass);
    $this->actingAs($this->admin)->delete('/admin/system/backups/cloud/google')->assertRedirect();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://oauth2.googleapis.com/revoke' && $request['token'] === 'frissito');
    expect(app(Settings::class)->string('backup.google_token'))->toBe('')
        ->and(app(BackupService::class)->start(Backup::MANUAL, $this->admin)->fresh()->remote)->toBeNull();
});

test('the accounts are for those who manage the backups', function (): void {
    $this->actingAs(User::factory()->role(Role::EDITOR)->create());

    $this->put('/admin/system/backups/cloud/google', [])->assertForbidden();
    $this->post('/admin/system/backups/cloud/google/connect')->assertForbidden();
    $this->get('/admin/system/backups/cloud/google/callback')->assertForbidden();
    $this->delete('/admin/system/backups/cloud/google')->assertForbidden();
    $this->actingAs($this->admin)->put('/admin/system/backups/cloud/masik', [])->assertMethodNotAllowed();
});
