<?php

declare(strict_types=1);

namespace App\Core\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Every letter sent from the queue: it carries the id of what it is about and
 * reads it when it is sent, so it may find it deleted by then.
 */
abstract class QueuedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @return list<object> */
    public function middleware(): array
    {
        return [new SkipWhenGone];
    }
}
