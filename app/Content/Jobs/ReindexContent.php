<?php

declare(strict_types=1);

namespace App\Content\Jobs;

use App\Content\Entries\EntryIndexer;
use App\Content\Entries\EntryPaths;
use App\Content\Models\Entry;
use App\Content\Schema\SchemaRepository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds the paths and the search tables, for when a definition has changed:
 * a field became indexed, or a type got another URL prefix. Works in small
 * parts, each one queues the next.
 */
class ReindexContent implements ShouldQueue
{
    use Queueable;

    private const int BATCH = 50;

    public function __construct(private readonly string $after = '') {}

    public function handle(SchemaRepository $schema, EntryIndexer $indexer, EntryPaths $paths): void
    {
        $entries = Entry::query()->where('id', '>', $this->after)->orderBy('id')->limit(self::BATCH)->get();

        foreach ($entries as $entry) {
            $type = $schema->get()->type($entry->type);

            if ($type === null) {
                continue;
            }

            DB::transaction(function () use ($entry, $type, $indexer, $paths): void {
                $oldPath = $entry->path;
                $paths->assign($entry);
                $indexer->fillSearchText($entry, $type);
                $entry->timestamps = false;
                $entry->save();
                $indexer->sync($entry, $type, null);
                $paths->moved($entry, $oldPath);
            });
        }

        if ($entries->count() === self::BATCH) {
            self::dispatch((string) $entries->last()?->id);
        }
    }
}
