<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\System\Value;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Makes a backup a piece at a time (M14.1, docs/BACKUP.md): the database
 * table by table, 500 rows a go, then the files, then the ZIP is closed.
 * Each call goes on where the last one stopped (the state is in the
 * backup's row) and stops near the deadline, so a shared host's 30 seconds
 * and 128 MB are enough.
 */
final readonly class BackupRunner
{
    /** Files added to the ZIP in one go, and their size: closing the ZIP writes them. */
    private const int FILES_PER_STEP = 300;

    private const int BYTES_PER_STEP = 150 * 1024 * 1024;

    /** Not in a backup: what is made again by itself, or would bring back an old state. */
    public const array SKIPPED_TABLES = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'backups'];

    /** Already packed: stored as they are, it is much quicker. */
    private const array STORED = ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif', 'mp4', 'webm', 'mov', 'mp3', 'zip', 'gz', 'pdf', 'woff', 'woff2', 'docx', 'xlsx', 'odt', 'ods'];

    public function __construct(private BackupFolders $folders, private BackupStorage $storage, private BackupPassword $password) {}

    /** @return bool whether it is finished */
    public function step(Backup $backup, float $deadline): bool
    {
        $state = $backup->state ?? ['phase' => 'start'];

        while (microtime(true) < $deadline) {
            $state = match ($state['phase']) {
                'start' => $this->start($backup, $state),
                'database' => $this->database($backup, $state, $deadline),
                'files' => $this->files($backup, $state, $deadline),
                'finish' => $this->finish($backup, $state),
                default => throw new RuntimeException('Unknown backup phase.'),
            };

            $backup->state = $state;
            $backup->save();

            if ($state['phase'] === 'done') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function start(Backup $backup, array $state): array
    {
        $work = $this->storage->work($backup);
        File::ensureDirectoryExists($work, 0700);
        $tables = array_values(array_diff(self::tables(), self::SKIPPED_TABLES));
        $backup->file = 'cms-mentes-'.now()->format('Ymd-His').'-'.strtolower(substr($backup->id, -6)).'.zip';
        $backup->status = 'running';

        return [...$state, 'phase' => 'database', 'tables' => $tables, 'table' => 0];
    }

    /**
     * The database into one file, one statement a line, the way the updater
     * saves it (SqlDump): it stops and goes on anywhere, and
     * comes back line by line.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function database(Backup $backup, array $state, float $deadline): array
    {
        /** @var array{tables: list<string>, table: int, row: int, bytes: int} $position */
        $position = $state['dump'] ?? ['tables' => $state['tables'], 'table' => 0, 'row' => 0, 'bytes' => 0];
        $result = SqlDump::save($this->storage->work($backup).'/database.sql', $position, $deadline);
        $state['table'] = $result['table'];
        $state['dump'] = $result;

        if ($result['table'] >= count($result['tables'])) {
            $state = [...$state, 'phase' => 'files', 'total' => $this->listFiles($backup), 'file' => 0, 'files' => 0];
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function files(Backup $backup, array $state, float $deadline): array
    {
        $list = file($this->storage->work($backup).'/files.txt', FILE_IGNORE_NEW_LINES) ?: [];
        $folders = $this->folders->all();
        $zip = $this->open($backup);
        $added = 0;
        $bytes = 0;

        // At least one file a step, so it always moves on; then while there is time left to close the ZIP.
        while (Value::int($state['file']) < count($list) && ($added === 0 || ($added < self::FILES_PER_STEP && $bytes < self::BYTES_PER_STEP && microtime(true) < $deadline - 5))) {
            [$name, $relative] = explode("\t", $list[Value::int($state['file'])], 2) + [1 => ''];
            $path = ($folders[$name] ?? '').'/'.$relative;
            $state['file'] = Value::int($state['file']) + 1;

            // Gone since the list was made: nothing to keep.
            if (! isset($folders[$name]) || ! is_file($path)) {
                continue;
            }

            $entry = "files/{$name}/{$relative}";
            $zip->addFile($path, $entry);
            $this->password->protect($zip, $entry);

            if (in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::STORED, true)) {
                $zip->setCompressionName($entry, ZipArchive::CM_STORE);
            }

            $added++;
            $bytes += (int) filesize($path);
            $state['files'] = Value::int($state['files']) + 1;
        }

        $this->close($zip);
        @chmod($this->storage->path($backup), 0600);

        if (Value::int($state['file']) >= count($list)) {
            $state['phase'] = 'finish';
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function finish(Backup $backup, array $state): array
    {
        $work = $this->storage->work($backup);
        $zip = $this->open($backup);

        $zip->addFile($work.'/database.sql', 'database.sql');
        $this->password->protect($zip, 'database.sql');

        $zip->addFromString('manifest.json', (string) json_encode([
            'format' => 1,
            // The database and the files are readable only with the password of the site that made it.
            'encrypted' => $this->password->isSet(),
            'cms' => trim((string) @file_get_contents(base_path('VERSION'))),
            'created_at' => now()->toIso8601String(),
            'site' => config('app.url'),
            'tables' => $state['tables'],
            'folders' => array_keys($this->folders->all()),
            'files' => $state['files'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $this->close($zip);
        @chmod($this->storage->path($backup), 0600);
        File::deleteDirectory($work);

        $backup->size = (int) filesize($this->storage->path($backup));
        $backup->status = 'done';
        $backup->finished_at = now()->toImmutable();

        return ['phase' => 'done', 'files' => $state['files']];
    }

    /** Every file of the folders, one line each: "media\t2026/12/kep.jpg". Returns how many. */
    private function listFiles(Backup $backup): int
    {
        $count = 0;

        $handle = fopen($this->storage->work($backup).'/files.txt', 'w');

        if ($handle === false) {
            throw new RuntimeException('The list of files cannot be written.');
        }

        foreach ($this->folders->all() as $name => $root) {
            if (! is_dir($root)) {
                continue;
            }

            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                // Links could lead out of the folder: only plain files.
                if ($file instanceof \SplFileInfo && $file->isFile() && ! $file->isLink()) {
                    fwrite($handle, $name."\t".substr($file->getPathname(), strlen($root) + 1)."\n");
                    $count++;
                }
            }
        }

        fclose($handle);

        return $count;
    }

    private function open(Backup $backup): ZipArchive
    {
        $zip = new ZipArchive;
        $path = $this->storage->path($backup);
        File::ensureDirectoryExists(dirname($path));

        if ($zip->open($path, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('The backup file cannot be opened.');
        }

        return $zip;
    }

    private function close(ZipArchive $zip): void
    {
        if (! $zip->close()) {
            throw new RuntimeException('The backup file cannot be written: '.$zip->getStatusString());
        }
    }

    /** @return list<string> */
    public static function tables(): array
    {
        return array_values(array_map(fn (mixed $row): string => Value::string(array_values((array) $row)[0] ?? ''), DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")));
    }
}
