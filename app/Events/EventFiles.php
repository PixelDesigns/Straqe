<?php

declare(strict_types=1);

namespace App\Events;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Core\Calendar\Calendar;
use App\Core\Calendar\CalendarItem;
use Symfony\Component\HttpFoundation\Response;

/**
 * The calendar files: "/esemeny-naptar/osszes.ics" is every event of the
 * site to subscribe to, "/{id}.ics" one event, "/{id}/program.ics" its whole
 * program, "/{id}/3.ics" one item of it.
 */
final readonly class EventFiles
{
    public const string PATH = 'esemeny-naptar';

    public const string ALL = 'osszes';

    public function __construct(private Occurrences $occurrences, private Program $program, private EventMarkup $markup, private Locales $locales) {}

    public function show(string $rest): ?Response
    {
        if ($rest === self::ALL.'.ics') {
            $items = $this->occurrences->listed('all', $this->locales->current(), limit: 500)
                ->map(fn (Occurrence $one): ?CalendarItem => $one->entry === null ? null : $this->markup->item($one->entry, $one))->filter()->values()->all();

            return Calendar::response((string) __('events_public.title'), self::ALL, ...$items);
        }

        if (preg_match('~^([0-9a-z]{26})(?:/(program|[1-9][0-9]{0,2}))?\.ics$~', $rest, $match) !== 1) {
            return null;
        }

        $entry = Entry::query()->where('type', Occurrences::TYPE)->where('status', EntryStatus::Published)->whereNull('password')->find($match[1]);

        if ($entry === null) {
            return null;
        }

        if (! isset($match[2])) {
            // A recurring one goes with the dates to come.
            $left = $this->occurrences->of($entry)->filter(fn (Occurrence $one): bool => $one->ends_at->isFuture());
            $items = ($left->isEmpty() ? $this->occurrences->of($entry)->take(-1) : $left->take(100))->map(fn (Occurrence $one): CalendarItem => $this->markup->item($entry, $one))->values()->all();
        } else {
            $slots = array_filter($this->program->of($entry), fn (Slot $slot): bool => $match[2] === 'program' || $slot->number === (int) $match[2]);
            $items = array_values(array_filter(array_map(fn (Slot $slot): ?CalendarItem => $this->markup->slotItem($entry, $slot), $slots)));
        }

        return $items === [] ? null : Calendar::response($entry->title, $entry->slug, ...$items);
    }
}
