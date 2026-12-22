<?php

declare(strict_types=1);

namespace App\Core\Backup\Jobs;

use App\Core\Backup\Destinations\Destinations;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** A deleted backup's copy elsewhere goes too (M14.3); tried again when the place does not answer. */
final class DeleteCopy implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public string $destination, public string $file) {}

    public function handle(Destinations $destinations): void
    {
        $destination = $destinations->find($this->destination);

        if ($destination !== null && $destination->isEnabled()) {
            $destination->delete($this->file);
        }
    }
}
