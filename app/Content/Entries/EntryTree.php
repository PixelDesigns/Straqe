<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use Illuminate\Support\Collection;

/** Hierarchical entries as a flat list in display order, with their depth. */
final class EntryTree
{
    /**
     * @param  string|null  $without  leaves out this entry with everything below it
     * @return list<array{entry: Entry, depth: int}>
     */
    public function of(string $type, ?string $without = null, ?string $locale = null): array
    {
        $entries = Entry::query()
            ->select(['id', 'type', 'parent_id', 'title', 'path', 'status', 'author_id', 'sort_order', 'published_at'])
            ->where('type', $type)
            ->when($locale !== null, fn ($query) => $query->where('locale', $locale))
            ->whereNot('status', EntryStatus::Trash)
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get()
            ->groupBy(fn (Entry $entry): string => (string) $entry->parent_id);

        return $this->branch($entries, '', 0, $without);
    }

    /**
     * @param  Collection<string, \Illuminate\Database\Eloquent\Collection<int, Entry>>  $entries
     * @return list<array{entry: Entry, depth: int}>
     */
    private function branch(Collection $entries, string $parentId, int $depth, ?string $without): array
    {
        $rows = [];

        foreach ($entries[$parentId] ?? [] as $entry) {
            if ($entry->id !== $without) {
                $rows = [...$rows, ['entry' => $entry, 'depth' => $depth], ...$this->branch($entries, $entry->id, $depth + 1, $without)];
            }
        }

        return $rows;
    }
}
