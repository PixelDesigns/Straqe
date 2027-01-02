<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\Activity\ActivityLogger;
use App\Core\Backup\Jobs\RunBackup;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Backups (M14, docs/BACKUP.md): started by hand or by the schedule, made
 * in the queue a piece at a time, kept as long as the settings say.
 */
final readonly class BackupService
{
    /** A backup that has not moved for this long is taken as stuck. */
    private const int STUCK_MINUTES = 30;

    public function __construct(
        private BackupRunner $runner,
        private BackupStorage $storage,
        private BackupCopies $copies,
        private Settings $settings,
        private ActivityLogger $log,
    ) {}

    /** @return Backup|null null when one is being made already */
    public function start(string $kind, ?User $user): ?Backup
    {
        $this->releaseStuck();

        if (Backup::query()->whereIn('status', ['pending', 'running'])->exists()) {
            return null;
        }

        $backup = Backup::query()->create(['kind' => $kind, 'status' => 'pending', 'created_by' => $user?->id]);
        RunBackup::dispatch($backup->id);
        $this->log->log('backup.started', meta: ['kind' => $kind], user: $user);

        return $backup;
    }

    /** One piece of the work; true when it is finished. */
    public function step(Backup $backup, float $deadline): bool
    {
        $done = $this->runner->step($backup, $deadline);

        if ($done) {
            $this->copies->start($backup);
            $this->prune();
        }

        return $done;
    }

    public function fail(Backup $backup, Throwable $exception): void
    {
        $backup->status = 'failed';
        $backup->error = mb_substr($exception->getMessage(), 0, 1000);
        $backup->save();
        $this->clean($backup);
        report($exception);
    }

    public function delete(Backup $backup, User $user): void
    {
        $this->copies->forget($backup);
        $this->clean($backup);
        $backup->delete();
        $this->log->log('backup.deleted', meta: ['file' => $backup->file], user: $user);
    }

    /**
     * Whether the schedule wants a backup now: between 2 and 6 at night (in
     * the site's time), once a day, or once a week. A cron every 5 minutes
     * still finds the window.
     */
    public function isDue(): bool
    {
        $schedule = $this->settings->string('backup.schedule');
        $zone = $this->settings->string('site.timezone');
        $now = now($zone);

        if ($schedule === 'off' || $now->hour < 2 || $now->hour >= 6) {
            return false;
        }

        $last = Backup::query()->where('kind', Backup::SCHEDULED)->whereIn('status', ['pending', 'running', 'done'])->latest('created_at')->first('created_at')?->created_at;

        if ($last === null) {
            return true;
        }

        $lastDay = $last->setTimezone($zone)->startOfDay();

        return $schedule === 'weekly' ? $lastDay->diffInDays($now->copy()->startOfDay()) >= 7 : ! $lastDay->isSameDay($now);
    }

    /** The scheduled ones beyond the number kept go, with their files; the others stay until deleted. */
    public function prune(): void
    {
        $keep = max(1, $this->settings->integer('backup.keep'));
        $old = Backup::query()->where('kind', Backup::SCHEDULED)->where('status', 'done')->latest('created_at')->latest('id')->skip($keep)->take(100)->get();

        foreach ($old as $backup) {
            $this->copies->forget($backup);
            $this->clean($backup);
            $backup->delete();
        }
    }

    public function path(Backup $backup): string
    {
        return $this->storage->path($backup);
    }

    private function releaseStuck(): void
    {
        foreach (Backup::query()->whereIn('status', ['pending', 'running'])->where('updated_at', '<', now()->subMinutes(self::STUCK_MINUTES))->get() as $backup) {
            $backup->status = 'failed';
            $backup->error = (string) __('core.backups.stuck');
            $backup->save();
            $this->clean($backup);
        }
    }

    /** Its work folder and its file. */
    private function clean(Backup $backup): void
    {
        File::deleteDirectory($this->storage->work($backup));

        if ($backup->file !== null) {
            File::delete($this->storage->path($backup));
        }
    }
}
