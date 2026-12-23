<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Schema\SchemaRepository;
use App\Core\Backup\Backup;
use App\Core\Backup\BackupArchive;
use App\Core\Backup\BackupPassword;
use App\Core\Backup\BackupService;
use App\Core\Backup\BackupStorage;
use App\Core\Backup\Jobs\RunBackup;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->storage = storage_path('framework/testing/storage-'.uniqid());
    File::ensureDirectoryExists($this->storage);
    app()->useStoragePath($this->storage);
    config(['cms.backup_path' => $this->storage.'/backups']);
    config(['cms.media_path' => $this->storage.'/public-media']);
    File::ensureDirectoryExists($this->storage.'/public-media/2026/12');
    file_put_contents($this->storage.'/public-media/2026/12/kep.jpg', 'JPEG');
    File::ensureDirectoryExists($this->storage.'/app/private/form-uploads/abc');
    file_put_contents($this->storage.'/app/private/form-uploads/abc/cv.pdf', '%PDF');
    $this->admin = User::factory()->admin()->create();
    // The page of the backups asks for the password first.
    $this->withSession(['auth.password_confirmed_at' => time()]);
});

afterEach(fn () => File::deleteDirectory($this->storage));

function zipEntries(string $path): array
{
    $zip = new ZipArchive;
    $zip->open($path);
    $names = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = (string) $zip->getNameIndex($i);
    }

    $zip->close();

    return $names;
}

test('a backup holds the database, the uploaded files and the site folder, without what is made again', function (): void {
    app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Mentendő oldal', $this->admin);

    $this->actingAs($this->admin)->post('/admin/system/backups')->assertRedirect();
    $backup = Backup::query()->sole();
    $path = app(BackupService::class)->path($backup);
    $names = zipEntries($path);

    expect($backup->status)->toBe('done')
        ->and($backup->size)->toBeGreaterThan(0)
        ->and($names)->toContain('manifest.json', 'files/media/2026/12/kep.jpg', 'files/form-uploads/abc/cv.pdf', 'files/site/schema/content-types/referencia.json')
        ->and($names)->toContain('database.sql')
        ->and(File::isDirectory(dirname($path).'/work-'.strtolower($backup->id)))->toBeFalse();

    $zip = new ZipArchive;
    $zip->open($path);
    $sql = (string) $zip->getFromName('database.sql');
    $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
    $zip->close();

    expect($sql)->toContain('CREATE TABLE `entries`')->toContain('Mentendő oldal')
        ->not->toContain('CREATE TABLE `sessions`')->not->toContain('CREATE TABLE `backups`')
        // One statement a line: it can be read back line by line.
        ->and(collect(explode("\n", trim($sql)))->every(fn (string $line): bool => str_ends_with($line, ';')))->toBeTrue()
        ->and($manifest['folders'])->toContain('media', 'form-uploads', 'site')
        ->and($manifest['files'])->toBeGreaterThan(2);
});

test('a big table is written in pieces across several steps', function (): void {
    Queue::fake();
    foreach (range(1, 1200) as $n) {
        DB::table('not_found_log')->insert(['path' => "/hianyzo-{$n}", 'hits' => 1, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    }

    $backup = app(BackupService::class)->start(Backup::MANUAL, $this->admin);
    Queue::assertPushed(RunBackup::class, 1);

    // Each step gives a moment only; the next one goes on where it stopped.
    for ($i = 0; $i < 500 && $backup->fresh()->status !== 'done'; $i++) {
        app(BackupService::class)->step($backup->fresh(), microtime(true) + 0.01);
    }

    $zip = new ZipArchive;
    $zip->open(app(BackupService::class)->path($backup->fresh()));
    $sql = (string) $zip->getFromName('database.sql');
    $zip->close();

    expect($backup->fresh()->status)->toBe('done')
        ->and(substr_count($sql, '/hianyzo-'))->toBe(1200)
        ->and(substr_count($sql, 'INSERT INTO `not_found_log`'))->toBe(3);
});

test('only one backup is made at a time', function (): void {
    Queue::fake();

    expect(app(BackupService::class)->start(Backup::MANUAL, $this->admin))->not->toBeNull()
        ->and(app(BackupService::class)->start(Backup::MANUAL, $this->admin))->toBeNull();
});

test('the schedule makes one a night, and keeps only as many as set', function (): void {
    Queue::fake();
    app(Settings::class)->set(['backup.schedule' => 'daily', 'backup.keep' => 2, 'site.timezone' => 'Europe/Budapest']);
    $this->travelTo(now('Europe/Budapest')->setTime(1, 0));
    expect(app(BackupService::class)->isDue())->toBeFalse();

    $this->travelTo(now('Europe/Budapest')->setTime(3, 0));
    expect(app(BackupService::class)->isDue())->toBeTrue();
    app(BackupService::class)->start(Backup::SCHEDULED, null);
    expect(app(BackupService::class)->isDue())->toBeFalse();

    // Not in the evening, only the next night.
    $this->travelTo(now('Europe/Budapest')->setTime(21, 0));
    expect(app(BackupService::class)->isDue())->toBeFalse();
    $this->travelTo(now('Europe/Budapest')->addDay()->setTime(2, 30));
    expect(app(BackupService::class)->isDue())->toBeTrue();

    Backup::query()->update(['status' => 'done']);
    $root = app(BackupStorage::class)->root();
    File::ensureDirectoryExists($root);

    foreach (range(1, 3) as $day) {
        $backup = Backup::query()->create(['kind' => Backup::SCHEDULED, 'status' => 'done']);
        $backup->forceFill(['file' => "regi-{$day}.zip", 'created_at' => now()->subDays($day)])->save();
        file_put_contents("{$root}/regi-{$day}.zip", 'zip');
    }

    $manual = Backup::query()->create(['kind' => Backup::MANUAL, 'status' => 'done']);
    $manual->forceFill(['created_at' => now()->subYear()])->save();
    app(BackupService::class)->prune();

    expect(Backup::query()->where('kind', Backup::SCHEDULED)->count())->toBe(2)
        ->and(is_file("{$root}/regi-1.zip"))->toBeTrue()
        ->and(is_file("{$root}/regi-3.zip"))->toBeFalse()
        ->and($manual->fresh())->not->toBeNull();

    app(Settings::class)->set(['backup.schedule' => 'off']);
    $this->travelTo(now('Europe/Budapest')->addDays(3)->setTime(3, 0));
    expect(app(BackupService::class)->isDue())->toBeFalse();
});

test('backups are for administrators, and a finished one can be downloaded', function (): void {
    $this->actingAs($this->admin)->post('/admin/system/backups');
    $backup = Backup::query()->sole();
    $editor = User::factory()->role(Role::EDITOR)->create();

    $this->actingAs($editor)->get('/admin/system/backups')->assertForbidden();
    $this->actingAs($editor)->post('/admin/system/backups')->assertForbidden();
    $this->actingAs($editor)->get("/admin/system/backups/{$backup->id}/download")->assertForbidden();
    $this->actingAs($editor)->delete("/admin/system/backups/{$backup->id}")->assertForbidden();

    $this->actingAs($this->admin)->get("/admin/system/backups/{$backup->id}/download")->assertOk()->assertDownload($backup->file);
    $this->actingAs($this->admin)->delete("/admin/system/backups/{$backup->id}")->assertRedirect();
    expect(Backup::query()->count())->toBe(0)->and(is_file(app(BackupService::class)->path($backup)))->toBeFalse();
});

test('only a safe backup of this version or older is taken', function (string $name, array $files, string $problem): void {
    $path = $this->storage.'/proba.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);

    foreach ($files as $entry => $content) {
        $zip->addFromString($entry, $content);
    }

    $zip->close();

    expect(BackupArchive::check($path))->toBe($problem);
})->with([
    'no manifest' => ['manifest', ['database.sql' => ''], 'manifest'],
    'outside its folder' => ['names', ['manifest.json' => '{"format":1,"cms":"0.0.1"}', 'database.sql' => '', 'files/media/../../.env' => 'x'], 'names'],
    'not in a folder' => ['names', ['manifest.json' => '{"format":1,"cms":"0.0.1"}', 'database.sql' => '', 'index.php' => 'x'], 'names'],
    'newer version' => ['newer', ['manifest.json' => '{"format":1,"cms":"99.0.0"}', 'database.sql' => ''], 'newer'],
]);

test('with a password the database and the files are unreadable without it; the manifest tells so', function (): void {
    $this->actingAs($this->admin)->put('/admin/system/backups/schedule', ['schedule' => 'off', 'keep' => 7, 'password' => 'rovid'])->assertSessionHasErrors('password');
    $this->put('/admin/system/backups/schedule', ['schedule' => 'off', 'keep' => 7, 'password' => 'egy-hosszu-jelszo-2026'])->assertSessionHasNoErrors();
    // The password never goes back to the browser, only that there is one.
    $this->get('/admin/system/backups')->assertOk()->assertInertia(fn ($page) => $page->where('schedule.encrypted', true))->assertDontSee('egy-hosszu-jelszo-2026');

    $this->post('/admin/system/backups')->assertRedirect();
    $path = app(BackupService::class)->path(Backup::query()->sole());
    $zip = new ZipArchive;
    $zip->open($path);

    expect(json_decode((string) $zip->getFromName('manifest.json'), true)['encrypted'])->toBeTrue()
        ->and($zip->getFromName('database.sql'))->toBeFalse()
        ->and($zip->getFromName('files/media/2026/12/kep.jpg'))->toBeFalse();

    $zip->setPassword('egy-hosszu-jelszo-2026');
    expect($zip->getFromName('files/media/2026/12/kep.jpg'))->toBe('JPEG')
        ->and((string) $zip->getFromName('database.sql'))->toContain('CREATE TABLE');
    $zip->close();

    // The site's own password opens it; another one, or none, is told in words.
    expect(BackupArchive::check($path, 'egy-hosszu-jelszo-2026'))->toBeArray()
        ->and(BackupArchive::check($path, 'masik-jelszo-123456'))->toBe('password')
        ->and(BackupArchive::check($path))->toBe('password');

    $this->put('/admin/system/backups/schedule', ['schedule' => 'off', 'keep' => 7, 'remove_password' => true])->assertSessionHasNoErrors();
    expect(app(BackupPassword::class)->isSet())->toBeFalse();
});
