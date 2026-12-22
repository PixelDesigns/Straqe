<?php

declare(strict_types=1);

namespace App\Core\Backup\Jobs;

use App\Core\Backup\Backup;
use App\Core\Backup\BackupCopies;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** A piece of a copy to another place (M14.3), about 20 seconds; then the next one goes into the queue. */
final class CopyBackup implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    /** One S3 part on a slow host takes longer than the step. */
    public int $timeout = 300;

    public function __construct(public string $backupId, public string $destination) {}

    public function failed(): void
    {
        $backup = Backup::query()->find($this->backupId);

        if ($backup !== null) {
            app(BackupCopies::class)->interrupted($backup, $this->destination);
        }
    }

    public function handle(BackupCopies $copies): void
    {
        $backup = Backup::query()->find($this->backupId);

        if ($backup !== null && ! $copies->step($backup, $this->destination, microtime(true) + RunBackup::SECONDS)) {
            // After a failed try a minute later, otherwise at once.
            self::dispatch($this->backupId, $this->destination)->delay(isset($backup->remote[$this->destination]['tries']) ? 60 : 0);
        }
    }
}
