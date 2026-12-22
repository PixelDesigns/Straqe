<?php

declare(strict_types=1);

namespace App\Core\Backup\Jobs;

use App\Core\Backup\BackupRestore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;
use Throwable;

/** A piece of a restore (M14.2): about 20 seconds, then the next piece goes into the queue. */
final class RunRestore implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function handle(BackupRestore $restore): void
    {
        try {
            if (! $restore->step(microtime(true) + RunBackup::SECONDS)) {
                self::dispatch();
            }
        } catch (Throwable $exception) {
            $restore->fail($exception);
        }
    }

    /** Killed on the way (memory, the host's limit): the queue finds out later. */
    public function failed(?Throwable $exception): void
    {
        if (BackupRestore::isRunning()) {
            app(BackupRestore::class)->fail($exception ?? new RuntimeException('The restore was interrupted.'));
        }
    }
}
