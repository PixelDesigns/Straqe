<?php

declare(strict_types=1);

namespace App\Shop\Jobs;

use App\Shop\Shipping\DpdLists;
use App\Shop\Shipping\PickupPointException;
use App\Shop\Shipping\PickupPoints;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** One large list of DPD's points (DpdLists), away from the visitors. */
class DownloadPoints implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;

    public int $tries = 1;

    /** Under the "retry_after" of the queue. */
    public int $timeout = 85;

    public int $uniqueFor = 600;

    public function __construct(public string $country) {}

    public function uniqueId(): string
    {
        return $this->country;
    }

    public function handle(PickupPoints $points, DpdLists $lists): void
    {
        // Removed while it was waiting.
        if (! in_array($this->country, $lists->wanted(), true)) {
            return;
        }

        try {
            $points->refresh('dpd', $this->country);
        } catch (PickupPointException $error) {
            // The old list stays; every night it is tried again.
            $lists->failed($this->country, $error->getMessage());
        }
    }

    /** Stopped by the time limit, or by the server. */
    public function failed(?Throwable $error): void
    {
        app(DpdLists::class)->failed($this->country, $error === null ? 'dpd' : class_basename($error));
    }
}
