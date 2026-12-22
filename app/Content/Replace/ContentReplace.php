<?php

declare(strict_types=1);

namespace App\Content\Replace;

use App\Content\Entries\EntryLock;
use App\Content\Entries\EntryService;
use App\Content\Fields\HtmlCleaner;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Search and replace over all content (M13.2, D-104): first the places it
 * is found, then the replacement in the entries picked from them, each one
 * through EntryService with a revision, so it can be undone one by one.
 */
final readonly class ContentReplace
{
    public const int MAX_ENTRIES = 200;

    public function __construct(
        private ReplaceTargets $targets,
        private EntryService $entries,
        private EntryLock $lock,
        private HtmlCleaner $cleaner,
    ) {}

    /**
     * @param  list<string>  $types
     * @param  list<string>  $parts
     * @return array{entries: list<array{id: string, type: string, title: string, locale: string, status: string, count: int, places: list<array{where: array<string, string>, snippets: list<array{before: string, match: string, after: string}>}>}>, total: int, more: bool}
     */
    public function find(TextSearch $search, array $types, ?string $locale, array $parts): array
    {
        $found = [];
        $total = 0;
        $more = false;

        $this->query($types, $locale)->chunkById(50, function ($chunk) use ($search, $parts, &$found, &$total, &$more): bool {
            foreach ($chunk as $entry) {
                $places = [];
                $count = 0;
                $this->targets->walk($entry, $parts, function (array $where, string $text) use ($search, &$places, &$count): string {
                    if ($search->found($text)) {
                        $count += $search->count($text);
                        $places[] = ['where' => $where, 'snippets' => $search->snippets($text)];
                    }

                    return $text;
                });

                if ($count === 0) {
                    continue;
                }

                if (count($found) >= self::MAX_ENTRIES) {
                    $more = true;

                    return false;
                }

                $total += $count;
                $found[] = [
                    'id' => $entry->id,
                    'type' => $entry->type,
                    'title' => $entry->title,
                    'locale' => $entry->locale,
                    'status' => $entry->status->value,
                    'count' => $count,
                    'places' => $places,
                ];
            }

            return true;
        });

        return ['entries' => $found, 'total' => $total, 'more' => $more];
    }

    /**
     * @param  list<string>  $types
     * @param  list<string>  $parts
     * @param  list<string>  $ids  the entries picked from the preview
     * @return array{changed: int, locked: list<string>}
     */
    public function replace(TextSearch $search, array $types, ?string $locale, array $parts, array $ids, User $user): array
    {
        $changed = 0;
        $locked = [];

        foreach ($this->query($types, $locale)->whereKey($ids)->get() as $entry) {
            // Somebody has it open: their save would bring the old words back.
            if ($this->lock->heldByOther($entry, $user) !== null) {
                $locked[] = $entry->title;

                continue;
            }

            $done = $this->entries->replaceText($entry, fn (Entry $entry) => $this->targets->walk(
                $entry,
                $parts,
                function (array $where, string $text, bool $html) use ($search): string {
                    if (! $search->found($text)) {
                        return $text;
                    }

                    $new = $search->replaced($text);

                    return $html ? $this->cleaner->clean($new) : $new;
                },
            ), $user);

            $changed += $done ? 1 : 0;
        }

        return ['changed' => $changed, 'locked' => $locked];
    }

    /**
     * @param  list<string>  $types
     * @return Builder<Entry>
     */
    private function query(array $types, ?string $locale): Builder
    {
        return Entry::query()
            ->whereIn('type', $types)
            ->whereNot('status', EntryStatus::Trash)
            ->when($locale !== null, fn (Builder $query) => $query->where('locale', $locale))
            ->orderBy('id');
    }
}
