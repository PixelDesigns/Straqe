<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\Activity\ActivityLogger;
use App\Core\Backup\Jobs\RunRestore;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Brings a backup back (M14.2, docs/BACKUP.md), a piece at a time in the
 * queue: first a backup of the present state, then the database line by
 * line, the migrations, the files of each folder into a new folder beside
 * it, and last the folders change places. While it runs the site shows a
 * maintenance page (BlockWhileRestoring); the state is a file, not a row,
 * because the database is the one being replaced.
 */
final readonly class BackupRestore
{
    private const int STUCK_SECONDS = 3600;

    public function __construct(
        private BackupRunner $runner,
        private BackupStorage $storage,
        private BackupFolders $folders,
        private ActivityLogger $log,
        private Settings $settings,
    ) {}

    public static function stateFile(): string
    {
        return BackupStorage::folder().'/restore.json';
    }

    public static function isRunning(): bool
    {
        $state = self::read();

        // Killed for good (the cron stopped, the host shut it down): the site must not stay closed for ever.
        return ($state['status'] ?? null) === 'running' && filemtime(self::stateFile()) > time() - self::STUCK_SECONDS;
    }

    /** @return array<string, mixed>|null */
    public static function read(): ?array
    {
        $json = @file_get_contents(self::stateFile());
        $state = $json === false ? null : json_decode($json, true);

        return is_array($state) ? Value::map($state) : null;
    }

    /**
     * @return string|null the token that shows how it goes; null when it cannot start now
     *
     * @throws RuntimeException with a key of core.restore.invalid when the backup is not right
     */
    public function start(Backup $backup, User $user): ?string
    {
        if (self::isRunning() || Backup::query()->whereIn('status', ['pending', 'running'])->exists()) {
            return null;
        }

        $checked = BackupArchive::check($this->storage->path($backup), app(BackupPassword::class)->get());

        if (is_string($checked)) {
            throw new RuntimeException($checked);
        }

        $token = Str::random(40);
        $this->write([
            'token' => $token,
            'status' => 'running',
            'phase' => 'safety',
            'backup' => $backup->id,
            'file' => $backup->file,
            'by' => $user->name,
            'by_id' => $user->id,
            'folders' => array_values(array_intersect(Value::strings($checked['manifest']['folders']), array_keys($this->folders->all()))),
            'tables' => (array) $checked['manifest']['tables'],
            'entries' => $checked['entries'],
            'started_at' => now()->toIso8601String(),
        ]);
        $this->log->log('backup.restore_started', meta: ['file' => $backup->file], user: $user);
        RunRestore::dispatch();

        return $token;
    }

    /** One piece of the work; true when it is over. */
    public function step(float $deadline): bool
    {
        $state = self::read();

        if (($state['status'] ?? null) !== 'running') {
            return true;
        }

        while (microtime(true) < $deadline && $state['status'] === 'running') {
            $state = match ($state['phase']) {
                'safety' => $this->safety($state, $deadline),
                'check' => $this->extractDatabase($state),
                'tables' => $this->dropNewTables($state),
                'database' => $this->database($state, $deadline),
                'migrate' => $this->migrate($state),
                'files' => $this->files($state, $deadline),
                'swap' => $this->swap($state),
                'finish' => $this->finish($state),
                default => throw new RuntimeException('Unknown restore phase.'),
            };
            $this->write($state);
        }

        return $state['status'] !== 'running';
    }

    public function fail(Throwable $exception): void
    {
        $state = self::read() ?? [];
        $this->write([...$state, 'status' => 'failed', 'error' => mb_substr($exception->getMessage(), 0, 1000)]);
        File::deleteDirectory($this->work($state));

        foreach ((array) ($state['folders'] ?? []) as $name) {
            if (isset($this->folders->all()[Value::string($name)])) {
                File::deleteDirectory($this->folders->all()[Value::string($name)].'.restore-'.Value::string($state['token'] ?? ''));
            }
        }

        report($exception);
    }

    /**
     * About how far it is, for the page that waits.
     *
     * @param  array<string, mixed>  $state
     */
    public static function progress(array $state): int
    {
        return match ($state['phase'] ?? null) {
            'safety' => 5,
            'check', 'tables' => 30,
            'database' => 30 + (int) round(40 * Value::int($state['offset'] ?? 0) / max(1, Value::int($state['size'] ?? 1))),
            'migrate' => 72,
            'files' => 75 + (int) round(20 * Value::int($state['entry'] ?? 0) / max(1, Value::int($state['entries'] ?? 1))),
            'swap', 'finish' => 97,
            default => 100,
        };
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function safety(array $state, float $deadline): array
    {
        $safety = isset($state['safety']) ? Backup::query()->find(Value::string($state['safety'])) : null;

        if ($safety === null) {
            $safety = Backup::query()->create(['kind' => Backup::SAFETY, 'status' => 'pending', 'created_by' => $state['by_id'] ?? null]);
            $state['safety'] = $safety->id;
        }

        if ($this->runner->step($safety, $deadline)) {
            $state['phase'] = 'check';
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function extractDatabase(array $state): array
    {
        $work = $this->work($state);
        File::ensureDirectoryExists($work, 0700);
        $zip = $this->open($state);
        $source = $zip->getStream('database.sql');
        $target = fopen($work.'/database.sql', 'w');

        if ($source === false || $target === false || stream_copy_to_stream($source, $target) === false) {
            throw new RuntimeException('The database of the backup cannot be read.');
        }

        fclose($source);
        fclose($target);
        $zip->close();
        @chmod($work.'/database.sql', 0600);

        return [...$state, 'phase' => 'tables', 'size' => (int) filesize($work.'/database.sql'), 'offset' => 0];
    }

    /**
     * The tables the backup does not know (made by a later migration) go:
     * the migrations make them again, empty, after the database is back.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function dropNewTables(array $state): array
    {
        $keep = [...(array) $state['tables'], ...BackupRunner::SKIPPED_TABLES];
        $pdo = DB::connection()->getPdo();
        $pdo->exec(SqlDump::SESSION);

        foreach (BackupRunner::tables() as $table) {
            if (! in_array($table, $keep, true)) {
                $pdo->exec('DROP TABLE IF EXISTS '.SqlDump::name($table));
            }
        }

        return [...$state, 'phase' => 'database'];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function database(array $state, float $deadline): array
    {
        $next = SqlDump::run($this->work($state).'/database.sql', Value::int($state['offset']), $deadline, array_values(array_diff(Value::strings($state['tables']), BackupRunner::SKIPPED_TABLES)));

        return $next === null ? [...$state, 'phase' => 'migrate', 'offset' => $state['size']] : [...$state, 'offset' => $next];
    }

    /**
     * An older backup: its database is brought up to this version.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function migrate(array $state): array
    {
        Artisan::call('migrate', ['--force' => true]);

        return [...$state, 'phase' => 'files', 'entry' => 0];
    }

    /**
     * The files of each folder into a new folder beside it; the old one stays
     * as it is until the swap.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function files(array $state, float $deadline): array
    {
        $zip = $this->open($state);
        $roots = $this->folders->all();
        $done = 0;

        while (Value::int($state['entry']) < $zip->numFiles && ($done === 0 || microtime(true) < $deadline)) {
            $index = Value::int($state['entry']);
            $state['entry'] = $index + 1;
            $name = (string) $zip->getNameIndex($index);
            $where = BackupArchive::where($name);

            if ($where === null) {
                throw new RuntimeException('The backup has a file with a name that is not safe.');
            }

            [$folder, $relative] = $where;

            if ($folder === '' || str_ends_with($name, '/') || ! in_array($folder, (array) $state['folders'], true) || ! $this->folders->accepts($folder, $relative)) {
                continue;
            }

            $target = $roots[$folder].'.restore-'.Value::string($state['token']).'/'.$relative;
            File::ensureDirectoryExists(dirname($target));
            $source = $zip->getStream($name);
            $handle = fopen($target, 'w');

            if ($source === false || $handle === false || stream_copy_to_stream($source, $handle) === false) {
                throw new RuntimeException("A file of the backup cannot be written: {$relative}");
            }

            fclose($source);
            fclose($handle);
            $done++;
        }

        $finished = Value::int($state['entry']) >= $zip->numFiles;
        $zip->close();

        return $finished ? [...$state, 'phase' => 'swap'] : $state;
    }

    /**
     * Each folder changes place with its restored one; a folder the backup
     * has no files for becomes empty, as it was then.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function swap(array $state): array
    {
        foreach (Value::strings($state['folders']) as $name) {
            $root = $this->folders->all()[$name];
            $restored = $root.'.restore-'.Value::string($state['token']);
            $old = $root.'.old-'.Value::string($state['token']);
            File::ensureDirectoryExists($restored);

            // The server's rules for the folder are this site's, not the backup's.
            if (is_file($root.'/.htaccess')) {
                File::copy($root.'/.htaccess', $restored.'/.htaccess');
            }

            if (is_dir($root) && ! @rename($root, $old)) {
                throw new RuntimeException("The folder cannot be replaced: {$name}");
            }

            if (! @rename($restored, $root)) {
                // Puts the old one back, so the site still has its files.
                @rename($old, $root);

                throw new RuntimeException("The folder cannot be replaced: {$name}");
            }

            File::deleteDirectory($old);
        }

        return [...$state, 'phase' => 'finish'];
    }

    /**
     * Everyone signs in again (the people may be others now), and every
     * stored copy goes: settings, cache, the public pages.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function finish(array $state): array
    {
        DB::table('sessions')->delete();
        Cache::flush();
        $this->settings->flush();
        event(new Restored);
        File::deleteDirectory($this->work($state));
        $this->log->log('backup.restored', meta: ['file' => $state['file'], 'by' => $state['by']]);

        return [...$state, 'phase' => 'done', 'status' => 'done', 'finished_at' => now()->toIso8601String()];
    }

    /** @param  array<string, mixed>  $state */
    private function open(array $state): ZipArchive
    {
        $backup = Backup::query()->find(Value::string($state['backup']));
        $zip = new ZipArchive;

        if ($backup === null || $zip->open($this->storage->path($backup), ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The backup file cannot be opened.');
        }

        app(BackupPassword::class)->unlock($zip);

        return $zip;
    }

    /** @param  array<string, mixed>  $state */
    private function work(array $state): string
    {
        return $this->storage->root().'/restore-'.Value::string($state['token'] ?? 'x');
    }

    /** @param  array<string, mixed>  $state */
    private function write(array $state): void
    {
        File::ensureDirectoryExists(dirname(self::stateFile()));
        file_put_contents(self::stateFile(), (string) json_encode($state, JSON_UNESCAPED_UNICODE), LOCK_EX);
        @chmod(self::stateFile(), 0600);
    }
}
