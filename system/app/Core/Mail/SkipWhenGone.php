<?php

declare(strict_types=1);

namespace App\Core\Mail;

use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Log;

/**
 * A letter about something deleted since (an erased person, an emptied trash)
 * has nobody to tell anything: it leaves the queue instead of failing, where
 * trying it again could never help.
 */
final class SkipWhenGone
{
    public function handle(SendQueuedMailable $job, Closure $next): void
    {
        try {
            $next($job);
        } catch (ModelNotFoundException $exception) {
            // Only what kind of letter it was: no address, no name.
            Log::info('A letter was dropped: what it is about has been deleted.', [
                'letter' => $job->displayName(),
                'model' => $exception->getModel(),
            ]);
        }
    }
}
