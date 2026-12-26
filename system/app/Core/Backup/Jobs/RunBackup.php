<?php

declare(strict_types=1);

namespace App\Core\Backup\Jobs;

use App\Core\Backup\Backup;
use App\Core\Backup\BackupService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;
use Throwable;

/**
 * A piece of a backup (M14.1): about 20 seconds of work, then the next piece
 * goes into the queue, so no step is longer than a shared host allows.
 */
final class RunBackup implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const int SECONDS = 20;

    /** It goes on where it stopped; trying a failed piece again would not help. */
    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public string $backupId) {}

    public function handle(BackupService $backups): void
    {
        $backup = Backup::query()->find($this->backupId);

        if ($backup === null || ! $backup->isActive()) {
            return;
        }

        try {
            if (! $backups->step($backup, microtime(true) + self::SECONDS)) {
                self::dispatch($this->backupId);
            }
        } catch (Throwable $exception) {
            $backups->fail($backup, $exception);
        }
    }

    /** Killed on the way (memory, the host's limit): the queue finds out later. */
    public function failed(?Throwable $exception): void
    {
        $backup = Backup::query()->find($this->backupId);

        if ($backup !== null && $backup->isActive()) {
            app(BackupService::class)->fail($backup, $exception ?? new RuntimeException('The backup was interrupted.'));
        }
    }
}
