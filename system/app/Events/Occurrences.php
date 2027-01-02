<?php

declare(strict_types=1);

namespace App\Events;

use App\Content\Events\PublicContentChanged;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** When the events are: written when an event is saved, read by the lists, the calendar and the event's page. */
final class Occurrences
{
    public const string TYPE = 'event';

    /** How far a recurring event without an end is counted; the nightly run moves it on. */
    private const int MONTHS_AHEAD = 24;

    private const int MONTHS_BACK = 12;

    /** @var array<string, Collection<int, Occurrence>> */
    private array $of = [];

    public function __construct(private readonly Settings $settings) {}

    public function zone(): string
    {
        return $this->settings->string('site.timezone');
    }

    /** Writes them again from the fields of the event. */
    public function sync(Entry $entry): void
    {
        unset($this->of[$entry->id]);
        $rows = [];

        foreach ($this->count($entry) as $row) {
            $rows[$row['starts_at']] = $row;
        }

        Occurrence::query()->where('entry_id', $entry->id)->whereNotIn('starts_at', array_keys($rows))->delete();

        foreach (array_chunk(array_values($rows), 200) as $chunk) {
            Occurrence::query()->upsert($chunk, ['entry_id', 'starts_at'], ['ends_at', 'all_day', 'cancelled']);
        }
    }

    /** The recurring ones move on by a day (nightly). */
    public function extend(): void
    {
        Entry::query()->where('type', self::TYPE)->lazyById(100)->each(function (Entry $entry): void {
            if (! in_array(Value::array($entry->fields['repeat'] ?? null)['every'] ?? 'never', ['never', null], true)) {
                $this->sync($entry);
            }
        });
    }

    /** What ended since the last run of the cron is no longer the next one: the stored pages are drawn again. */
    public function pass(CarbonImmutable $since): void
    {
        if (Occurrence::query()->where('ends_at', '>', $since)->where('ends_at', '<=', now())->exists()) {
            event(new PublicContentChanged);
        }
    }

    /** @return Collection<int, Occurrence> of one event, in order */
    public function of(Entry $entry): Collection
    {
        return $this->of[$entry->id] ??= Occurrence::query()->where('entry_id', $entry->id)->orderBy('starts_at')->get();
    }

    /** The one its page is about: on now or the next; when all are over, the last. */
    public function current(Entry $entry): ?Occurrence
    {
        $all = $this->of($entry);
        $left = $all->filter(fn (Occurrence $one): bool => $one->ends_at->isFuture());

        return $left->first(fn (Occurrence $one): bool => ! $one->cancelled) ?? $left->first() ?? $all->last();
    }

    /** @param Collection<int, Entry>|list<Entry> $entries read in one go for a list */
    public function prepare(Collection|array $entries): void
    {
        $ids = array_values(array_filter(Value::strings(collect($entries)->pluck('id')->all()), fn (string $id): bool => ! isset($this->of[$id])));
        /** @var Collection<string, Collection<int, Occurrence>> $found */
        $found = $ids === [] ? collect() : Occurrence::query()->whereIn('entry_id', $ids)->orderBy('starts_at')->get()->groupBy('entry_id');

        foreach ($ids as $id) {
            $this->of[$id] = $found->get($id) ?? new Collection;
        }
    }

    /**
     * What a visitor may see, with its event.
     *
     * @param  'upcoming'|'past'|'all'  $which
     * @return Collection<int, Occurrence>
     */
    public function listed(string $which, string $locale, ?string $termId = null, int $limit = 200): Collection
    {
        $now = CarbonImmutable::now();

        return Occurrence::query()->with('entry')
            ->whereHas('entry', function (Builder $entry) use ($locale, $termId): void {
                $entry->where('type', self::TYPE)->where('locale', $locale)->where('status', EntryStatus::Published)->open()
                    ->when($termId, fn (Builder $entry) => $entry->whereHas('terms', fn (Builder $terms) => $terms->whereKey($termId)));
            })
            ->when($which === 'upcoming', fn (Builder $query) => $query->where('ends_at', '>', $now))
            ->when($which === 'past', fn (Builder $query) => $query->where('ends_at', '<=', $now))
            ->when($which === 'all', fn (Builder $query) => $query->where('ends_at', '>', $now->subMonths(self::MONTHS_BACK)))
            ->orderBy('starts_at', $which === 'past' ? 'desc' : 'asc')->orderBy('id')->limit($limit)->get();
    }

    /**
     * What is counted from the fields: UTC, as the database takes it.
     *
     * @return list<array{entry_id: string, starts_at: string, ends_at: string, all_day: bool, cancelled: bool}>
     */
    private function count(Entry $entry): array
    {
        $fields = $entry->fields;
        $start = is_string($fields['start'] ?? null) ? CarbonImmutable::parse($fields['start'])->setTimezone($this->zone()) : null;

        if ($start === null || ($fields['mode'] ?? 'event') === 'process') {
            return [];
        }

        $end = is_string($fields['end'] ?? null) ? CarbonImmutable::parse($fields['end'])->setTimezone($this->zone()) : null;
        $end = $end === null || $end->lt($start) ? null : $end;
        $allDay = ($fields['all_day'] ?? false) === true;

        if ($allDay) {
            $start = $start->startOfDay();
            $end = ($end ?? $start)->startOfDay()->addDay();
        } else {
            // Without an end it takes an hour in the calendars.
            $end ??= $start->addHour();
        }

        // By days and the time of the day, so a change of the clocks moves nothing.
        $days = (int) $start->startOfDay()->diffInDays($end->startOfDay());
        $repeat = is_array($fields['repeat'] ?? null) ? $fields['repeat'] : [];
        $skipped = is_array($repeat['skipped'] ?? null) ? array_column(array_filter($repeat['skipped'], is_array(...)), 'date') : [];
        $isOff = ($fields['state'] ?? 'scheduled') === 'cancelled';
        $now = CarbonImmutable::now($this->zone());
        $starts = Recurrence::of($repeat)->starts($start, $now->subMonths(self::MONTHS_BACK), $now->addMonths(self::MONTHS_AHEAD));

        return array_map(fn (CarbonImmutable $at): array => [
            'entry_id' => $entry->id,
            'starts_at' => $at->utc()->format('Y-m-d H:i:s'),
            'ends_at' => $at->startOfDay()->addDays($days)->setTimeFrom($end)->utc()->format('Y-m-d H:i:s'),
            'all_day' => $allDay,
            'cancelled' => $isOff || in_array($at->format('Y-m-d'), $skipped, true),
        ], $starts);
    }
}
