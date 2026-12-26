<?php

declare(strict_types=1);

namespace App\Events;

use App\Content\Fields\MediaLibrary;
use App\Content\Fields\ReferenceField;
use App\Content\Models\Entry;
use App\Content\Views\Listing;
use App\Content\Views\TypeView;
use App\Core\Settings\Settings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/** The events on the public pages (M16.1). */
final readonly class EventView implements TypeView
{
    /** Dates of a recurring event told to the search engines. */
    private const int DATES = 10;

    public function __construct(private Occurrences $occurrences, private Program $program, private EventMarkup $markup, private MediaLibrary $media, private Settings $settings) {}

    public function prepare(array $entries): void
    {
        $this->occurrences->prepare($entries);
    }

    public function sources(bool $whole): array
    {
        return [
            ...array_map(fn (string $key): array => ['key' => "event.{$key}", 'label' => (string) __("events.sources.{$key}"), 'kind' => 'text'], ['when', 'place']),
            ...array_map(fn (string $key): array => ['key' => "event.{$key}", 'label' => (string) __("events.sources.{$key}"), 'kind' => 'module'], ['info', ...($whole ? ['program'] : [])]),
        ];
    }

    public function values(Entry $entry, bool $whole): array
    {
        return [
            'event.when' => ['kind' => 'text', 'value' => $this->markup->when($entry)],
            'event.place' => ['kind' => 'text', 'value' => $this->markup->place($entry)],
            'event.info' => ['kind' => 'module', 'value' => $this->markup->info($entry)],
            'event.program' => ['kind' => 'module', 'value' => $whole ? $this->markup->program($entry) : ''],
        ];
    }

    public function listSources(): array
    {
        return [];
    }

    public function listValues(string $address, ?string $termId, Listing $listing): array
    {
        return [];
    }

    /** The archive starts with the next one; what is over comes after, the latest first. */
    public function listing(array $query): Listing
    {
        $now = now()->format('Y-m-d H:i:s');
        $next = 'select min(starts_at) from event_occurrences where entry_id = entries.id and ends_at > ?';

        return new Listing([], fn (Builder $entries) => null, function (Builder $entries) use ($next, $now): void {
            $entries->orderByRaw("({$next}) is null", [$now])->orderByRaw("({$next})", [$now])
                ->orderByRaw('(select max(starts_at) from event_occurrences where entry_id = entries.id) desc')->orderBy('entries.id');
        });
    }

    public function page(Entry $entry): array
    {
        return ['html' => $this->markup->page($entry), 'fields' => ['mode', 'state', 'start', 'end', 'place', 'address', 'online', 'link', 'summary', 'image', 'description', 'moderator', 'organizer']];
    }

    public function cards(array $entries): string
    {
        return $this->markup->cards($entries);
    }

    public function schema(Entry $entry, string $url, Closure $absolute): ?array
    {
        $slots = $this->program->of($entry);

        if (Program::isProcess($entry)) {
            return $slots === [] ? null : ['@type' => 'ItemList', '@id' => $url.'#steps', 'name' => $entry->title, 'itemListOrder' => 'https://schema.org/ItemListOrderAscending', 'numberOfItems' => count($slots),
                'itemListElement' => array_map(fn (Slot $slot): array => ['@type' => 'ListItem', 'position' => $slot->number, 'name' => $slot->title, ...($slot->text === '' ? [] : ['description' => $slot->text])], $slots)];
        }

        $shown = $this->occurrences->current($entry);

        if ($shown === null) {
            return null;
        }

        $text = fn (string $key): string => is_string($entry->fields[$key] ?? null) ? $entry->fields[$key] : '';
        $images = array_values(array_map(fn (array $picture): string => $absolute($picture['url']), $this->media->pictures(ReferenceField::ids($entry->fields['image'] ?? null), $entry->locale)));
        $about = [
            ...($text('summary') === '' ? [] : ['description' => $text('summary')]),
            ...($images === [] ? [] : ['image' => $images]),
            ...self::where($text('place') ?: $text('address'), $text('address'), $text('online')),
            'organizer' => ['@type' => 'Organization', 'name' => $text('organizer') ?: $this->settings->string('site.name'), 'url' => $absolute('/')],
        ];
        $talks = array_map(fn (Slot $slot): array => [
            '@type' => 'Event', 'name' => $slot->title, 'startDate' => (string) ($slot->start?->toIso8601String() ?? $slot->day?->format('Y-m-d')),
            ...($slot->end === null ? [] : ['endDate' => $slot->end->toIso8601String()]),
            ...($slot->text === '' ? [] : ['description' => $slot->text]),
            ...self::where($slot->place ?: $text('place') ?: $text('address'), $text('address'), $slot->online ?: $text('online')),
            ...($slot->speakers === [] ? [] : ['performer' => array_map(fn (Speaker $speaker): array => ['@type' => 'Person', 'name' => $speaker->name, ...($speaker->company === '' ? [] : ['affiliation' => ['@type' => 'Organization', 'name' => $speaker->company]])], $slot->speakers)]),
        ], $slots);
        $dates = $this->occurrences->of($entry)->filter(fn (Occurrence $one): bool => $one->ends_at->isFuture())->take(self::DATES);
        $series = $this->occurrences->of($entry)->count() > 1;

        if (! $series) {
            return ['@type' => 'Event', '@id' => $url.'#event', 'name' => $entry->title, 'url' => $url, ...$this->time($entry, $shown), ...$about, ...($talks === [] ? [] : ['subEvent' => $talks])];
        }

        return ['@type' => 'EventSeries', '@id' => $url.'#event', 'name' => $entry->title, 'url' => $url, ...$this->time($entry, $shown), ...$about,
            'subEvent' => array_values($dates->map(fn (Occurrence $one): array => ['@type' => 'Event', 'name' => $entry->title, 'url' => $url, ...$this->time($entry, $one), ...$about])->all())];
    }

    public function api(Entry $entry): array
    {
        return ['event' => ['occurrences' => array_values($this->occurrences->of($entry)->map(fn (Occurrence $one): array => [
            'starts_at' => $one->starts_at->toIso8601ZuluString(), 'ends_at' => $one->ends_at->toIso8601ZuluString(), 'all_day' => $one->all_day, 'cancelled' => $one->cancelled,
        ])->all())]];
    }

    /** @return array<string, string> */
    private function time(Entry $entry, Occurrence $one): array
    {
        $write = fn (CarbonImmutable $time): string => $one->all_day ? $time->setTimezone($this->occurrences->zone())->format('Y-m-d') : $time->setTimezone($this->occurrences->zone())->toIso8601String();
        $state = $one->cancelled ? 'cancelled' : ($entry->fields['state'] ?? 'scheduled');

        return [
            'startDate' => $write($one->starts_at),
            ...($one->all_day || is_string($entry->fields['end'] ?? null) ? ['endDate' => $write($one->all_day ? $one->ends_at->subSecond() : $one->ends_at)] : []),
            'eventStatus' => 'https://schema.org/'.match ($state) {
                'cancelled' => 'EventCancelled',
                'postponed' => 'EventPostponed',
                default => 'EventScheduled',
            },
        ];
    }

    /** @return array<string, mixed> on the spot, online or both */
    private static function where(string $name, string $address, string $online): array
    {
        $place = $name === '' ? null : ['@type' => 'Place', 'name' => $name, 'address' => $address ?: $name];
        $virtual = $online === '' ? null : ['@type' => 'VirtualLocation', 'url' => $online];

        return match (true) {
            $place !== null && $virtual !== null => ['eventAttendanceMode' => 'https://schema.org/MixedEventAttendanceMode', 'location' => [$place, $virtual]],
            $virtual !== null => ['eventAttendanceMode' => 'https://schema.org/OnlineEventAttendanceMode', 'location' => $virtual],
            $place !== null => ['eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode', 'location' => $place],
            default => [],
        };
    }
}
