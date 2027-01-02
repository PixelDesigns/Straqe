<?php

declare(strict_types=1);

namespace App\Core\Update\Standalone;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

/**
 * The critical part of an update, from the moment the site goes into
 * maintenance. public/index.php loads it before anything else, from a copy in
 * storage/, so it works even when the new version cannot start at all.
 *
 *     backup → swap → migrate → check → finish
 *        └───────┴───────┴────────┴──→ restore_files → restore_database → rolled back
 *
 * The browser asks for one step after the other. When it disappears, the next
 * visitor's request puts the old version back.
 *
 * Plain PHP on purpose: no Laravel and no Composer class may be used here,
 * except in migrate() and check(), which start the new version.
 */
final class UpdateRunner
{
    public const PATH = '/cms-update-runner';

    private const SLICE_SECONDS = 10;

    private const ABANDONED_AFTER_SECONDS = 180;

    private const FINAL = ['done', 'rolled_back'];

    /** Phases that can simply be started again after a crash. */
    private const REPEATABLE = ['backup', 'finish', 'restore_files', 'restore_database'];

    /** @var array<string, mixed> */
    private array $state = [];

    public function __construct(private readonly string $directory) {}

    /** Returns when the application may start normally, exits otherwise. */
    public function handle(): void
    {
        if (! $this->load()) {
            $this->removeHook();

            return;
        }

        $path = parse_url($this->sent('REQUEST_URI', '/'), PHP_URL_PATH);

        if ($path === self::PATH && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $this->answer();
        }

        // A rollback is driven by every visitor, the rest only by the browser
        // of the developer, unless that has been silent for too long.
        $isRollback = str_starts_with($this->text('phase'), 'restore_');
        $isAbandoned = time() - $this->number('updated_at') > self::ABANDONED_AFTER_SECONDS;

        for ($i = 0; $i < 4 && ! $this->isFinal() && ($isRollback || $isAbandoned); $i++) {
            $this->step(abandoned: true);
        }

        if ($this->isFinal()) {
            $this->removeHook();

            return;
        }

        $this->showMaintenancePage();
    }

    /** @return array{phase: string, busy: bool, stuck: bool, error: string|null} */
    public function step(bool $abandoned = false): array
    {
        $lock = fopen($this->directory.'/lock', 'c');

        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return $this->status(busy: true);
        }

        @set_time_limit(300);
        ignore_user_abort(true);

        if ($this->load() && ! $this->isFinal()) {
            $phase = $this->text('phase');
            $crashed = $this->state['running'] === $phase && ! in_array($phase, self::REPEATABLE, true);

            if ($crashed) {
                $this->fail("The step [{$phase}] was interrupted.");
            } elseif ($abandoned && ! in_array($phase, ['finish', 'restore_files', 'restore_database'], true)) {
                $this->fail('The browser was closed during the update.');
            } else {
                $this->run($phase);
            }
        }

        flock($lock, LOCK_UN);

        return $this->status();
    }

    private function run(string $phase): void
    {
        $this->save(['running' => $phase]);

        try {
            match ($phase) {
                'backup' => $this->backup(),
                'swap' => $this->swap(),
                'migrate' => $this->migrate(),
                'check' => $this->check(),
                'finish' => $this->finish(),
                'restore_files' => $this->restoreFiles(),
                'restore_database' => $this->restoreDatabase(),
                default => throw new RuntimeException("Unknown phase [{$phase}]."),
            };
            $this->save(['running' => null]);
        } catch (Throwable $exception) {
            if (str_starts_with($phase, 'restore_')) {
                // Nothing to fall back to: try again, and say so after a while.
                $this->save([
                    'running' => null,
                    'restore_failures' => $this->number('restore_failures') + 1,
                    'restore' => 0,
                    'error' => $exception->getMessage(),
                ]);
            } else {
                $this->fail($exception->getMessage());
            }
        }
    }

    private function backup(): void
    {
        /** @var array{tables: list<string>, table: int, row: int, bytes: int}|null $position */
        $position = $this->state['dump'];
        $position = $this->dump()->save($position, microtime(true) + self::SLICE_SECONDS);

        $this->save(['dump' => $position, 'phase' => $position['done'] ? 'swap' : 'backup']);
    }

    private function swap(): void
    {
        $this->files()->apply();
        $this->forgetOldCode();
        $this->save(['phase' => 'migrate']);
    }

    private function migrate(): void
    {
        // From here on the old version needs its old tables back.
        $this->save(['migrated' => true]);

        $app = $this->startNewVersion();
        $kernel = $app->make(Kernel::class);
        $kernel->bootstrap();

        if ($kernel->call('migrate', ['--force' => true]) !== 0) {
            throw new RuntimeException('The migrations have failed: '.trim($kernel->output()));
        }

        $this->save(['phase' => 'check']);
    }

    /** Opens the login page of the new version inside this request. */
    private function check(): void
    {
        $app = $this->startNewVersion();
        $response = $app->make(\Illuminate\Contracts\Http\Kernel::class)
            ->handle(Request::create($this->text('check_url')));

        if ($response->getStatusCode() !== 200) {
            // Only Laravel's own response classes carry the exception.
            $exception = get_object_vars($response)['exception'] ?? null;
            $reason = $exception instanceof Throwable ? $exception->getMessage() : 'HTTP '.$response->getStatusCode();

            throw new RuntimeException("The new version does not work: {$reason}");
        }

        $this->save(['phase' => 'finish']);
    }

    private function finish(): void
    {
        $this->conclude('done');
    }

    private function restoreFiles(): void
    {
        $this->files()->undo();
        $this->forgetOldCode();

        if ($this->state['migrated'] === true) {
            $this->save(['phase' => 'restore_database']);
        } else {
            $this->conclude('rolled_back');
        }
    }

    private function restoreDatabase(): void
    {
        // A crash in the middle starts again from the beginning.
        $offset = $this->state['restoring'] === true ? 0 : $this->number('restore');
        $this->save(['restoring' => true]);
        $next = $this->dump()->restore($offset, microtime(true) + self::SLICE_SECONDS);

        if ($next === null) {
            $this->conclude('rolled_back');
        } else {
            $this->save(['restore' => $next, 'restoring' => false]);
        }
    }

    private function conclude(string $phase): void
    {
        $this->writeJson($this->directory.'/result.json', [
            'status' => $phase,
            'from' => $this->state['from'],
            'to' => $this->state['to'],
            'user_id' => $this->state['user_id'],
            'error' => $this->state['error'],
            'finished_at' => time(),
        ]);
        $this->save(['phase' => $phase, 'running' => null, 'db' => null]);
        $this->removeHook();

        foreach (['staging', 'files', 'journal', 'package.zip', 'package.json'] as $entry) {
            FileSwap::remove($this->directory.'/'.$entry);
        }
    }

    private function fail(string $error): void
    {
        $this->save(['phase' => 'restore_files', 'running' => null, 'error' => mb_substr($error, 0, 1000)]);
    }

    /** @return Application */
    private function startNewVersion()
    {
        $base = $this->text('base');

        require $base.'/vendor/autoload.php';

        /** @var Application $app */
        $app = require $base.'/bootstrap/app.php';
        $app->usePublicPath($this->text('public'));

        return $app;
    }

    /** Compiled templates and cached settings may not fit the other version. */
    private function forgetOldCode(): void
    {
        $storage = $this->text('storage');

        foreach (glob($storage.'/framework/views/*.php') ?: [] as $view) {
            @unlink($view);
        }

        foreach (glob($storage.'/framework/cache/data/*', GLOB_ONLYDIR) ?: [] as $folder) {
            FileSwap::remove($folder);
        }

        if (! function_exists('opcache_reset') || ! @opcache_reset()) {
            // OPcache looks at the file times every two seconds by default.
            sleep(3);
        }
    }

    private function files(): FileSwap
    {
        return new FileSwap(
            $this->text('base'),
            $this->text('public'),
            $this->directory.'/staging',
            $this->directory.'/files',
            $this->directory.'/journal',
        );
    }

    private function dump(): DatabaseDump
    {
        /** @var array{host: string, port: int, database: string, username: string, password: string, socket: string} $credentials */
        $credentials = $this->state['db'];

        return new DatabaseDump($credentials, $this->directory.'/database.sql');
    }

    private function answer(): never
    {
        $token = $this->sent('HTTP_X_UPDATE_TOKEN');

        header('Content-Type: application/json');
        header('Cache-Control: no-store');

        if ($token === '' || ! hash_equals($this->text('token'), $token)) {
            http_response_code(403);
            exit('{}');
        }

        // Whatever the new version prints must not get into the answer.
        ob_start();
        $status = $this->isFinal() ? $this->status() : $this->step();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        http_response_code(200);
        exit(json_encode($status, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function showMaintenancePage(): never
    {
        /** @var array{title: string, text: string, language?: string} $texts */
        $texts = $this->state['texts'];
        $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        http_response_code(503);
        header('Retry-After: 60');
        header('Cache-Control: no-store');
        header('Content-Type: text/html; charset=utf-8');
        exit('<!DOCTYPE html><html lang="'.$escape($texts['language'] ?? 'hu').'"><head><meta charset="utf-8">'
            .'<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            .'<meta http-equiv="refresh" content="15"><title>'.$escape($texts['title']).'</title>'
            .'<style>:root{color-scheme:light dark}body{margin:0;min-height:100vh;display:grid;place-content:center;'
            .'padding:1.5rem;font-family:system-ui,sans-serif;text-align:center}h1{margin:0 0 .5rem;font-size:1.75rem}p{margin:0}</style>'
            .'</head><body><main><h1>'.$escape($texts['title']).'</h1><p>'.$escape($texts['text']).'</p></main></body></html>');
    }

    /** @return array{phase: string, busy: bool, stuck: bool, error: string|null} */
    private function status(bool $busy = false): array
    {
        return [
            'phase' => $this->text('phase'),
            'busy' => $busy,
            'stuck' => $this->number('restore_failures') >= 5,
            'error' => is_string($this->state['error']) ? $this->state['error'] : null,
        ];
    }

    /** A text of the state; nothing may stop the updater on a strange value. */
    private function text(string $key): string
    {
        $value = $this->state[$key] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    private function number(string $key): int
    {
        $value = $this->state[$key] ?? null;

        return is_scalar($value) ? (int) $value : 0;
    }

    private function sent(string $key, string $default = ''): string
    {
        $value = $_SERVER[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    private function isFinal(): bool
    {
        return in_array($this->state['phase'], self::FINAL, true);
    }

    private function load(): bool
    {
        $state = json_decode((string) @file_get_contents($this->directory.'/state.json'), true);

        if (! is_array($state) || ! isset($state['phase'])) {
            return false;
        }

        $this->state = array_filter($state, is_string(...), ARRAY_FILTER_USE_KEY);

        return true;
    }

    /** @param array<string, mixed> $changes */
    private function save(array $changes): void
    {
        $this->state = [...$this->state, ...$changes, 'updated_at' => time()];
        $this->writeJson($this->directory.'/state.json', $this->state);
    }

    /** @param array<string, mixed> $data */
    private function writeJson(string $path, array $data): void
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        if (file_put_contents($path.'.new', $json) !== strlen($json)) {
            throw new RuntimeException('The state of the update cannot be saved. Is the disk full?');
        }

        chmod($path.'.new', 0600);
        rename($path.'.new', $path);
    }

    private function removeHook(): void
    {
        @unlink(dirname($this->directory, 3).'/framework/maintenance.php');
    }
}
