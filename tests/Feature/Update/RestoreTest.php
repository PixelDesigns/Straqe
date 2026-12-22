<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Schema\SchemaRepository;
use App\Core\Backup\Backup;
use App\Core\Backup\BackupRestore;
use App\Core\Backup\BackupService;
use App\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

// A restore drops and makes tables: that ends any transaction, so this runs
// without one, on a fresh test database each time.
beforeEach(function (): void {
    cleanDatabase();
    $this->storage = storage_path('framework/testing/storage-'.uniqid());
    $site = $this->storage.'/site';
    File::ensureDirectoryExists($this->storage);
    File::copyDirectory(base_path('site.example'), $site);
    app()->useStoragePath($this->storage);
    config(['cms.backup_path' => $this->storage.'/backups']);
    // The site folder of the test is a copy: the restore swaps it.
    config(['cms.site_path' => ltrim(substr($site, strlen(base_path())), '/'), 'cms.media_path' => $this->storage.'/public-media']);
    File::ensureDirectoryExists($this->storage.'/public-media/2026/12');
    file_put_contents($this->storage.'/public-media/2026/12/kep.jpg', 'JPEG');
    $this->developer = User::factory()->developer()->create();
    // The page of the backups asks for the password first.
    $this->withSession(['auth.password_confirmed_at' => time()]);
});

afterEach(function (): void {
    File::deleteDirectory($this->storage);
    // The next test that needs a clean database builds it.
    RefreshDatabaseState::$migrated = false;
});

test('a backup comes back: the database, the files, and a backup of the state before', function (): void {
    $type = app(SchemaRepository::class)->get()->type('page');
    $page = app(EntryService::class)->create($type, 'Régi cím', $this->developer);
    $backup = app(BackupService::class)->start(Backup::MANUAL, $this->developer);
    expect($backup->fresh()->status)->toBe('done');

    // What happened since.
    $page->forceFill(['title' => 'Új cím'])->save();
    app(EntryService::class)->create($type, 'Később', $this->developer);
    unlink($this->storage.'/public-media/2026/12/kep.jpg');
    file_put_contents($this->storage.'/public-media/uj.jpg', 'JPEG');

    $token = $this->actingAs($this->developer)
        ->postJson("/admin/system/backups/{$backup->id}/restore", ['password' => 'password'])
        ->assertOk()->json('token');

    expect(Entry::query()->pluck('title')->all())->toBe(['Régi cím'])
        ->and(is_file($this->storage.'/public-media/2026/12/kep.jpg'))->toBeTrue()
        ->and(is_file($this->storage.'/public-media/uj.jpg'))->toBeFalse()
        ->and(glob($this->storage.'/public-media.*'))->toBe([])
        ->and(BackupRestore::read()['status'] ?? null)->toBe('done')
        ->and(Backup::query()->where('kind', Backup::SAFETY)->value('status'))->toBe('done')
        ->and(DB::table('sessions')->count())->toBe(0);

    // The page that waits, without signing in; another token gets nothing.
    auth()->logout();
    $this->getJson("/admin/system/restore/{$token}")->assertOk()->assertJson(['status' => 'done', 'progress' => 100]);
    $this->getJson('/admin/system/restore/'.str_repeat('a', 40))->assertNotFound();
});

test('a restore needs the password again, and it is the developer\'s', function (): void {
    $backup = app(BackupService::class)->start(Backup::MANUAL, $this->developer);

    $this->actingAs($this->developer)->postJson("/admin/system/backups/{$backup->id}/restore", ['password' => 'rossz'])
        ->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->actingAs(User::factory()->admin()->create())->postJson("/admin/system/backups/{$backup->id}/restore", ['password' => 'password'])
        ->assertForbidden();
    expect(BackupRestore::read())->toBeNull();
});

test('while it runs the site shows a maintenance page', function (): void {
    File::ensureDirectoryExists(dirname(BackupRestore::stateFile()));
    file_put_contents(BackupRestore::stateFile(), json_encode(['status' => 'running', 'phase' => 'database', 'token' => str_repeat('b', 40)]));

    $this->get('/')->assertStatus(503)->assertSee('Karbantartás');
    $this->actingAs($this->developer)->get('/admin')->assertStatus(503);
    $this->getJson('/admin/system/restore/'.str_repeat('b', 40))->assertOk()->assertJson(['status' => 'running', 'phase' => 'database']);

    file_put_contents(BackupRestore::stateFile(), json_encode(['status' => 'done', 'phase' => 'done', 'token' => str_repeat('b', 40)]));
    $this->get('/')->assertStatus(200);
});

test('a backup can be brought from the computer, in pieces', function (): void {
    $backup = app(BackupService::class)->start(Backup::MANUAL, $this->developer)->fresh();
    $bytes = (string) file_get_contents(app(BackupService::class)->path($backup));
    $half = intdiv(strlen($bytes), 2);
    $this->actingAs($this->developer);

    $this->call('POST', '/admin/system/backups/upload?offset=0', server: ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], content: substr($bytes, 0, $half))->assertOk();
    $this->call('POST', "/admin/system/backups/upload?offset={$half}", server: ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], content: substr($bytes, $half))->assertOk();
    $this->post('/admin/system/backups/uploaded')->assertRedirect()->assertSessionHasNoErrors();

    $uploaded = Backup::query()->where('kind', Backup::UPLOADED)->sole();
    expect($uploaded->size)->toBe(strlen($bytes))->and(md5_file(app(BackupService::class)->path($uploaded)))->toBe(md5($bytes));
});
