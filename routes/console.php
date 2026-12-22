<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Core\Backup\Backup;
use App\Core\Backup\BackupRestore;
use App\Core\Backup\BackupService;
use App\Core\Install\Installation;
use App\Core\Settings\SiteTime;
use App\Core\System\Cron;
use App\Core\System\DailyMaintenance;
use App\Core\System\MinutePassed;
use App\Core\Update\Updater;
use App\Rendering\Cache\PageCache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Always use Schedule::call() here: Schedule::command() starts a child process
// through proc_open(), which shared hosting providers often disable (D-017).
// Everything runs every minute and has to cope with a cron that only comes
// every 5 minutes, so no task may depend on an exact time of day.
//
// Nothing runs during an update: the database is being saved or restored. The
// lock lets an update wait for the job that is running at the moment.
$whileNotUpdating = function (Closure $task): void {
    Cache::lock(Updater::BACKGROUND_LOCK, 600)->get(function () use ($task): void {
        // A restore (M14.2) replaces the database too: only its own queue goes on.
        if (! Updater::isRunning() && ! BackupRestore::isRunning()) {
            $task();
        }
    });
};

// The queue goes on during a restore: the restore is made by it.
$whileNotUpdatingQueue = function (Closure $task): void {
    Cache::lock(Updater::BACKGROUND_LOCK, 600)->get(function () use ($task): void {
        if (! Updater::isRunning()) {
            $task();
        }
    });
};

if (app(Installation::class)->isInstalled()) {
    Schedule::call(fn (Cron $cron) => $whileNotUpdating($cron->recordRun(...)))
        ->everyMinute()
        ->name('cron-heartbeat');

    Schedule::call(fn (EntryService $entries) => $whileNotUpdating(fn () => $entries->publishDue()))
        ->everyMinute()
        ->name('publish-scheduled');

    // Past their expiry date (M13.1): back to draft.
    Schedule::call(fn (EntryService $entries) => $whileNotUpdating(fn () => $entries->expireDue()))
        ->everyMinute()
        ->name('expire-entries');

    // A display condition with a date flipped (M12.3): the stored pages go.
    Schedule::call(fn (PageCache $cache, SiteTime $time) => $whileNotUpdating(fn () => $cache->clearIfExpired($time->toInput(now()))))
        ->everyMinute()
        ->name('page-cache-expiry');

    // The modules' own (the open payments of the webshop, M15.5).
    Schedule::call(fn () => $whileNotUpdating(fn () => event(new MinutePassed)))
        ->everyMinute()
        ->name('modules');

    Schedule::call(fn () => $whileNotUpdatingQueue(fn () => Artisan::call('queue:work', [
        '--stop-when-empty' => true,
        '--max-time' => 50,
        '--sleep' => 0,
        '--tries' => 3,
        '--backoff' => 60,
    ])))
        ->everyMinute()
        ->name('queue')
        ->withoutOverlapping(10);

    // The scheduled backup (M14): at night, once a day or a week; the queue makes it.
    Schedule::call(fn (BackupService $backups) => $whileNotUpdating(fn () => $backups->start(Backup::SCHEDULED, null)))
        ->everyMinute()
        ->when(fn (BackupService $backups): bool => $backups->isDue())
        ->name('scheduled-backup');

    Schedule::call(fn (DailyMaintenance $maintenance) => $whileNotUpdating($maintenance->run(...)))
        ->everyMinute()
        ->when(fn (DailyMaintenance $maintenance): bool => $maintenance->isDue())
        ->name('daily-maintenance')
        ->withoutOverlapping(60);
}
