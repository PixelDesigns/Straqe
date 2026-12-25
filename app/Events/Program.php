<?php

declare(strict_types=1);

namespace App\Events;

use App\Content\Fields\MediaLibrary;
use App\Content\Fields\ReferenceField;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use Carbon\CarbonImmutable;

/** The program of an event, or the steps of a process, read from its fields. */
final readonly class Program
{
    public const string SPEAKER = 'speaker';

    public function __construct(private Occurrences $occurrences, private MediaLibrary $media) {}

    public static function isProcess(Entry $entry): bool
    {
        return ($entry->fields['mode'] ?? 'event') === 'process';
    }

    /**
     * On the days of the occurrence shown: the program of a recurring event moves with it.
     *
     * @return list<Slot>
     */
    public function of(Entry $entry): array
    {
        $rows = array_values(array_filter(is_array($entry->fields['program'] ?? null) ? $entry->fields['program'] : [], fn (mixed $row): bool => is_array($row) && self::text($row, 'title') !== ''));

        if ($rows === []) {
            return [];
        }

        $people = $this->speakers(array_merge([], ...array_map(fn (array $row): array => ReferenceField::ids($row['speakers'] ?? null), $rows)), $entry->locale);
        $zone = $this->occurrences->zone();
        $isProcess = self::isProcess($entry);
        $first = is_string($entry->fields['start'] ?? null) ? CarbonImmutable::parse($entry->fields['start'])->setTimezone($zone)->startOfDay() : null;
        $shown = $this->occurrences->current($entry)?->starts_at->setTimezone($zone)->startOfDay();
        $shift = $first !== null && $shown !== null ? (int) $first->diffInDays($shown) : 0;
        $times = [];
        $day = $first;

        foreach ($rows as $row) {
            $day = is_string($row['date'] ?? null) ? CarbonImmutable::parse($row['date'], $zone)->startOfDay() : $day;
            $at = $isProcess ? null : $day?->addDays($shift);
            $start = $at !== null && is_string($row['start'] ?? null) ? $at->setTimeFromTimeString($row['start']) : null;
            $end = $start !== null && is_string($row['end'] ?? null) ? $start->setTimeFromTimeString($row['end']) : null;
            // 23:00–01:00 ends on the next day.
            $times[] = [$at, $start, $end !== null && $end->lte($start) ? $end->addDay() : $end];
        }

        $slots = [];

        foreach ($rows as $index => $row) {
            [$at, $start, $end] = $times[$index];
            $slots[] = new Slot($index + 1, self::text($row, 'title'), $at, $start, $end, self::text($row, 'text'), self::text($row, 'place'), self::text($row, 'online'),
                array_values(array_filter(array_map(fn (string $id): ?Speaker => $people[$id] ?? null, ReferenceField::ids($row['speakers'] ?? null)))),
                self::text($row, 'track'), self::text($row, 'badge'), self::text($row, 'color'), self::text($row, 'note'), $times[$index + 1][1] ?? null);
        }

        return $slots;
    }

    /**
     * Only the published ones: the name of a draft stays inside.
     *
     * @param  list<string>  $ids
     * @return array<string, Speaker>
     */
    private function speakers(array $ids, string $locale): array
    {
        $entries = $ids === [] ? [] : Entry::query()->where('type', self::SPEAKER)->where('status', EntryStatus::Published)->whereNull('password')->whereKey(array_unique($ids))->get()->all();
        $photos = $this->media->pictures(array_merge([], ...array_map(fn (Entry $entry): array => ReferenceField::ids($entry->fields['photo'] ?? null), $entries)), $locale);
        $speakers = [];

        foreach ($entries as $entry) {
            $speakers[$entry->id] = new Speaker($entry->id, $entry->title, self::text($entry->fields, 'role'), self::text($entry->fields, 'company'), self::text($entry->fields, 'about'), self::text($entry->fields, 'website'),
                $photos[ReferenceField::ids($entry->fields['photo'] ?? null)[0] ?? ''] ?? null);
        }

        return $speakers;
    }

    /** @param array<mixed> $fields */
    private static function text(array $fields, string $key): string
    {
        return is_string($fields[$key] ?? null) ? trim($fields[$key]) : '';
    }
}
