<?php

declare(strict_types=1);

namespace App\Core\System;

use App\Core\Activity\ActivityLogger;
use App\Core\Privacy\PersonalData;
use App\Core\Security\AdminWatch;
use App\Core\Settings\Settings;
use App\Core\Update\Releases;
use App\Core\Users\AccessRules;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Runs once a night. The scheduler's dailyAt() only fires in the exact minute,
 * which a cron running every 5 minutes can miss for ever, so this keeps track
 * of the last day itself.
 */
final readonly class DailyMaintenance
{
    /** A failed task stays this long for somebody to look at it. */
    private const int FAILED_JOB_DAYS = 30;

    private const int HOUR = 3;

    public function __construct(private Settings $settings, private ActivityLogger $log) {}

    public function isDue(): bool
    {
        $now = now($this->settings->string('site.timezone'));

        return $now->hour >= self::HOUR
            && $this->settings->string('system.maintenance_last_day') !== $now->toDateString();
    }

    public function run(): void
    {
        // Saved first: a failing step must not repeat every minute.
        $this->settings->set([
            'system.maintenance_last_day' => now($this->settings->string('site.timezone'))->toDateString(),
        ]);

        $this->log->prune($this->settings->integer('log.retention_days'));
        app(PersonalData::class)->purge();
        app(AdminWatch::class)->check();
        app(AccessRules::class)->warn();
        app(Releases::class)->checkWeekly();
        DB::table('password_reset_tokens')->where('created_at', '<', now()->subDay())->delete();
        $this->forgetStale();
        $exposed = app(WebExposure::class)->check(config()->string('app.url'));
        $this->settings->set(['system.exposed' => match ($exposed) {
            true => 'yes',
            false => 'no',
            null => '',
        }]);
        $this->deleteOldBackup();
        // An update brings the installer of the package along: it has nothing to do on a running site.
        foreach (['installer.php', 'manifest.sig'] as $leftover) {
            @unlink(app()->basePath($leftover));
        }
        Event::dispatch(new MaintenanceRan);
        $this->settings->set(['system.disk_usage' => $this->diskUsage()]);
    }

    /** The database as it was before the last update. */
    /**
     * What only piles up otherwise, with visitors' data in it: the limiter
     * keys in the cache table hold addresses (the database store deletes a
     * row only when the same key is read again), a failed job holds the
     * recipient of a letter.
     */
    private function forgetStale(): void
    {
        if (config('cache.default') === 'database') {
            DB::table(config()->string('cache.stores.database.table', 'cache'))->where('expiration', '<', now()->getTimestamp())->delete();
        }

        DB::table('failed_jobs')->where('failed_at', '<', now()->subDays(self::FAILED_JOB_DAYS))->delete();
    }

    private function deleteOldBackup(): void
    {
        $file = storage_path('app/private/update/database.sql');

        if (is_file($file) && filemtime($file) < now()->subDays(30)->getTimestamp()) {
            unlink($file);
        }

        // A personal data ZIP is sent and deleted at once; one left behind by a broken download goes after a day.
        foreach (glob(storage_path('app/private/privacy-*.zip')) ?: [] as $zip) {
            if (filemtime($zip) < now()->subDay()->getTimestamp()) {
                unlink($zip);
            }
        }
    }

    private function diskUsage(): int
    {
        $bytes = 0;

        foreach ([storage_path(), public_path('media')] as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            );

            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                $bytes += (int) $file->getSize();
            }
        }

        return $bytes;
    }
}
