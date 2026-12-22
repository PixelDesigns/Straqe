<?php

declare(strict_types=1);

namespace App\Core\Update;

use App\Core\Activity\ActivityLogger;
use App\Core\Install\Installation;
use App\Core\Language\AdminLanguage;
use App\Core\Models\User;
use App\Core\Update\Standalone\DatabaseDump;
use App\Core\Update\Standalone\FileSwap;
use App\Core\Update\Standalone\UpdateRunner;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * The part of an update that happens while the site is running: receiving,
 * checking and unpacking the release. start() then hands over to UpdateRunner.
 */
final readonly class Updater
{
    /** Held by the scheduler while it works, and by start(). */
    public const string BACKGROUND_LOCK = 'cms.background';

    private const int MAX_PACKAGE_BYTES = 200 * 1024 * 1024;

    private const int SLICE_SECONDS = 10;

    public function __construct(private ActivityLogger $log) {}

    public static function isRunning(): bool
    {
        return is_file(self::hook());
    }

    /** A development copy would lose its Git history and uncommitted work. */
    public function isAvailable(): bool
    {
        return ! is_dir(base_path('.git')) && ! config()->boolean('app.debug');
    }

    /** @return int size of the package so far */
    public function receive(int $offset, string $chunk): int
    {
        $this->ensureAvailable();
        File::ensureDirectoryExists($this->path(), 0700);
        $package = $this->path('package.zip');

        if ($offset === 0) {
            $this->clean();
        }

        clearstatcache(true, $package);
        $size = is_file($package) ? (int) filesize($package) : 0;

        // Sent again after a lost answer: the part is already here.
        if ($offset + strlen($chunk) === $size && $offset !== $size) {
            return $size;
        }

        if ($offset !== $size || $size + strlen($chunk) > self::MAX_PACKAGE_BYTES) {
            throw UpdateException::because('upload');
        }

        if (@file_put_contents($package, $chunk, FILE_APPEND | LOCK_EX) !== strlen($chunk)) {
            throw UpdateException::because('disk');
        }

        return $size + strlen($chunk);
    }

    /** @return array{from: string, to: string} */
    public function verify(): array
    {
        $this->ensureAvailable();
        $package = $this->package();
        $package->ensureFits(Installation::version());
        File::put($this->path('package.json'), json_encode([
            'version' => $package->version(),
            // Any later change of the file makes it unusable.
            'hash' => hash_file('sha256', $this->path('package.zip')),
            'extracted' => 0,
            'total' => $package->fileCount(),
        ], JSON_THROW_ON_ERROR));

        return ['from' => Installation::version(), 'to' => $package->version()];
    }

    /** @return array{extracted: int, total: int} */
    public function extract(): array
    {
        $this->ensureAvailable();
        $info = $this->verified();

        $info['extracted'] = $this->package()->extract(
            $this->path('staging'),
            $info['extracted'],
            microtime(true) + self::SLICE_SECONDS,
        );
        File::put($this->path('package.json'), json_encode($info, JSON_THROW_ON_ERROR));

        return ['extracted' => $info['extracted'], 'total' => $info['total']];
    }

    /**
     * Puts the site into maintenance. Everything after this is done by the
     * runner, at UpdateRunner::PATH with the returned token.
     *
     * @return string|null token, null when a background job is still running
     */
    public function start(User $user): ?string
    {
        $this->ensureAvailable();
        $info = $this->verified();

        if ($info['extracted'] !== $info['total']) {
            throw UpdateException::because('not_ready');
        }

        $this->ensureReplaceable();

        /** @var Lock $lock */
        $lock = Cache::lock(self::BACKGROUND_LOCK, 60);

        if (! $lock->get()) {
            return null;
        }

        try {
            // Logs the previous outcome, in case nobody has looked at it.
            $this->lastResult();
            $token = Str::random(64);
            $this->installRunner();
            $this->log->log('system.update_started', meta: ['from' => Installation::version(), 'to' => $info['version']], user: $user);
            $this->writeState($token, $info['version'], $user);
            // The last step: from the next request on only the runner answers.
            $this->writeFile(self::hook(), "<?php\n\nrequire __DIR__.'/../app/private/update/runner/run.php';\n");
        } finally {
            $lock->release();
        }

        return $token;
    }

    /**
     * Outcome of the last update, and its entry in the activity log.
     *
     * @return array{status: string, from: string, to: string, error: string|null}|null
     */
    public function lastResult(): ?array
    {
        $file = $this->path('result.json');

        /** @var array{status: string, from: string, to: string, error: string|null, user_id: int, logged?: bool}|null $result */
        $result = json_decode((string) @file_get_contents($file), true);

        if (! is_array($result)) {
            return null;
        }

        if (! ($result['logged'] ?? false)) {
            $this->log->log(
                $result['status'] === 'done' ? 'system.updated' : 'system.update_failed',
                meta: ['from' => $result['from'], 'to' => $result['to']],
                user: User::query()->find($result['user_id']),
            );
            File::put($file, json_encode([...$result, 'logged' => true], JSON_THROW_ON_ERROR));
        }

        return ['status' => $result['status'], 'from' => $result['from'], 'to' => $result['to'], 'error' => $result['error']];
    }

    private function ensureAvailable(): void
    {
        if (! $this->isAvailable()) {
            throw UpdateException::because('development');
        }
    }

    private function package(): UpdatePackage
    {
        return new UpdatePackage($this->path('package.zip'), config()->string('cms.release_public_key'));
    }

    /** @return array{version: string, hash: string, extracted: int, total: int} */
    private function verified(): array
    {
        /** @var array{version: string, hash: string, extracted: int, total: int}|null $info */
        $info = json_decode((string) @file_get_contents($this->path('package.json')), true);

        if (! is_array($info) || hash_file('sha256', $this->path('package.zip')) !== $info['hash']) {
            throw UpdateException::because('not_ready');
        }

        return $info;
    }

    /** Finds permission problems while the site is still untouched. */
    private function ensureReplaceable(): void
    {
        $staging = $this->path('staging');
        $targets = [base_path(), public_path()];

        foreach ($targets as $folder) {
            $probe = $folder.'/.cms-update-probe';
            FileSwap::remove($probe);

            // Renaming has to work from storage/, it fails across file systems.
            if (! @mkdir($staging.'/.probe') || ! @rename($staging.'/.probe', $probe)) {
                @rmdir($staging.'/.probe');

                throw UpdateException::because('not_replaceable', ['folder' => $folder]);
            }

            rmdir($probe);
        }

        foreach (File::directories($staging) as $new) {
            $live = base_path(basename($new));

            if (! in_array(basename($new), ['public', 'storage'], true) && is_dir($live) && ! is_writable($live)) {
                throw UpdateException::because('not_replaceable', ['folder' => $live]);
            }
        }
    }

    /** The runner works from a copy, because app/ itself gets replaced. */
    private function installRunner(): void
    {
        $folder = $this->path('runner');
        File::ensureDirectoryExists($folder);

        foreach ([DatabaseDump::class, FileSwap::class, UpdateRunner::class] as $class) {
            $name = class_basename($class).'.php';
            $this->writeFile("{$folder}/{$name}", File::get(app_path("Core/Update/Standalone/{$name}")));
        }

        $this->writeFile("{$folder}/run.php", <<<'PHP'
            <?php

            require_once __DIR__.'/DatabaseDump.php';
            require_once __DIR__.'/FileSwap.php';
            require_once __DIR__.'/UpdateRunner.php';

            (new App\Core\Update\Standalone\UpdateRunner(dirname(__DIR__)))->handle();

            PHP);
    }

    private function writeState(string $token, string $version, User $user): void
    {
        FileSwap::remove($this->path('files'));
        FileSwap::remove($this->path('journal'));
        File::delete([$this->path('result.json'), $this->path('database.sql')]);

        $database = config()->array('database.connections.mariadb');
        $language = app(AdminLanguage::class)->ofSite();
        $file = $this->path('state.json');
        File::delete($file);
        touch($file);
        chmod($file, 0600);
        $this->writeFile($file, json_encode([
            'phase' => 'backup',
            'running' => null,
            'token' => $token,
            'from' => Installation::version(),
            'to' => $version,
            'user_id' => $user->id,
            'updated_at' => time(),
            'base' => base_path(),
            'public' => public_path(),
            'storage' => storage_path(),
            'check_url' => route('login'),
            'db' => [
                'host' => $database['host'],
                'port' => (int) $database['port'],
                'database' => $database['database'],
                'username' => $database['username'],
                'password' => $database['password'],
                'socket' => (string) $database['unix_socket'],
            ],
            // For the visitors, so not in the language of who updates.
            'texts' => ['title' => __('update.maintenance_title', [], $language), 'text' => __('update.maintenance_text', [], $language), 'language' => $language],
            'dump' => null,
            'migrated' => false,
            'restore' => 0,
            'restoring' => false,
            'restore_failures' => 0,
            'error' => null,
        ], JSON_THROW_ON_ERROR));
    }

    private function clean(): void
    {
        foreach (['package.zip', 'package.json', 'staging', 'files', 'journal'] as $entry) {
            FileSwap::remove($this->path($entry));
        }
    }

    private function writeFile(string $path, string $content): void
    {
        if (@file_put_contents($path, $content) !== strlen($content)) {
            throw UpdateException::because('disk');
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }

    private function path(string $entry = ''): string
    {
        return rtrim(storage_path('app/private/update/'.$entry), '/');
    }

    private static function hook(): string
    {
        return storage_path('framework/maintenance.php');
    }
}
