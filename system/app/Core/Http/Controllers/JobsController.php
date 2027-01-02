<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * System → Background tasks (M11.3): what waits in the queue and what failed
 * (an e-mail not sent, a newsletter sign-up), to try again or let go. On a
 * shared host there is no other way to see it.
 */
final readonly class JobsController
{
    public function index(): Response
    {
        $name = fn (string $payload): string => Value::string(data_get(json_decode($payload, true), 'displayName'), '?');

        return Inertia::render('system/Jobs', [
            'pending' => DB::table('jobs')->orderBy('available_at')->limit(100)->get()->map(fn (object $job): array => [
                'id' => Value::int($job->id),
                'name' => self::short($name(Value::string($job->payload))),
                'queue' => Value::string($job->queue),
                'attempts' => Value::int($job->attempts),
                'available_at' => Carbon::createFromTimestamp(Value::int($job->available_at))->toIso8601String(),
                'reserved' => $job->reserved_at !== null,
            ]),
            'pendingCount' => DB::table('jobs')->count(),
            'failed' => DB::table('failed_jobs')->orderByDesc('failed_at')->limit(100)->get()->map(fn (object $job): array => [
                'uuid' => Value::string($job->uuid),
                'name' => self::short($name(Value::string($job->payload))),
                'error' => mb_strimwidth(strtok(Value::string($job->exception), "\n") ?: '', 0, 300, '…'),
                'failed_at' => Carbon::parse(Value::string($job->failed_at))->toIso8601String(),
            ]),
            'failedCount' => DB::table('failed_jobs')->count(),
        ]);
    }

    public function retry(string $uuid, ActivityLogger $log): RedirectResponse
    {
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->exists(), 404);
        // queue:retry puts it back in the queue (no process is started).
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        $log->log('system.job_retried');

        return $this->done('retried');
    }

    public function retryAll(ActivityLogger $log): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => ['all']]);
        $log->log('system.job_retried');

        return $this->done('retried_all');
    }

    public function forget(string $uuid, ActivityLogger $log): RedirectResponse
    {
        DB::table('failed_jobs')->where('uuid', $uuid)->delete();
        $log->log('system.job_forgotten');

        return $this->done('forgotten');
    }

    /** "App\Forms\Mail\SubmissionNotification" → "SubmissionNotification". */
    private static function short(string $class): string
    {
        return class_basename($class);
    }

    private function done(string $what): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __("core.jobs.{$what}")]);

        return back();
    }
}
