<?php

declare(strict_types=1);

namespace App\Shop\Import;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** A piece of a products import; it puts the next one in the queue. */
class RunImport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(public string $importId) {}

    public function handle(ProductImport $imports): void
    {
        $import = ShopImport::query()->find($this->importId);

        if ($import !== null && in_array($import->status, ['waiting', 'running'], true)) {
            $imports->run($import);
        }
    }

    public function failed(): void
    {
        ShopImport::query()->whereKey($this->importId)->update(['status' => 'failed']);
    }
}
