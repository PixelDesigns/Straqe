<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Booking;
use App\Booking\Models\DayOff;
use App\Booking\Models\Location;
use App\Booking\Models\Service;
use App\Booking\Models\Session;
use App\Booking\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * What is free. The day is not cut into a grid: a service goes into the gaps
 * between what is booked already, so services of any length fit after each
 * other. With no "step" the starts are back to back from the opening (fixed bands).
 *
 * @phpstan-type Taken array{from: int, to: int}
 */
final readonly class Slots
{
    /** The furthest month anybody can look at. */
    private const int DAYS = 62;

    public function __construct(private BookingSettings $settings) {}

    /** @return Collection<int, Location> where the service can be had */
    public function locations(Service $service): Collection
    {
        return Location::query()->where('enabled', true)->when($service->locations !== null, fn ($places) => $places->whereKey($service->locations))->orderBy('position')->orderBy('id')->get();
    }

    /** @return Collection<int, Staff> who does the service there */
    public function staff(Service $service, ?string $locationId): Collection
    {
        return Staff::query()->where('enabled', true)->when($service->staff !== null, fn ($staff) => $staff->whereKey($service->staff))->orderBy('position')->orderBy('id')->get()
            ->filter(fn (Staff $one): bool => $locationId === null || $one->locations === null || in_array($locationId, $one->locations, true))->values();
    }

    /**
     * The free times of some days, by day. For whole days the offer is the day itself.
     *
     * @param  string|null  $staffId  null: anybody
     * @param  string|null  $without  a booking whose own time counts as free (it is being moved)
     * @return array<string, list<Offer>> every day asked for, also the ones with nothing
     */
    public function between(Service $service, ?string $locationId, ?string $staffId, CarbonImmutable $first, int $days, int $units = 1, ?string $without = null): array
    {
        $zone = $this->settings->zone();
        $first = $first->setTimezone($zone)->startOfDay();
        $days = min($days, self::DAYS);
        $last = $first->addDays($days);
        $staff = $this->staff($service, $locationId)->when($staffId !== null, fn ($all) => $all->where('id', $staffId));
        // A site without staff has one of everything.
        $people = $staff->isNotEmpty() ? $staff->values()->all() : ($staffId === null && $service->staff === null && ! Staff::query()->where('enabled', true)->exists() ? [null] : []);
        $location = $locationId === null ? null : Location::query()->find($locationId);
        $off = DayOff::query()->where('last', '>=', $first->format('Y-m-d'))->where('first', '<', $last->format('Y-m-d'))->get();
        $taken = $this->taken($first, $last, $without);
        $found = [];

        for ($day = $first; $day < $last; $day = $day->addDay()) {
            $offers = [];

            foreach ($people as $person) {
                $open = $this->open($day, $service, $person, $location, $off);
                $mine = $taken[$person->id ?? ''] ?? [];

                foreach ($service->kind === 'days' ? $this->whole($day, $open, $mine) : $this->times($day, $open, $mine, $service, $units) as [$start, $end]) {
                    if (! $this->inTime($service, $start)) {
                        continue;
                    }

                    $key = $start->getTimestamp();
                    $offers[$key] = new Offer($start, $end, [...($offers[$key]->staff ?? []), $person?->id]);
                }
            }

            ksort($offers);
            $found[$day->format('Y-m-d')] = array_values($offers);
        }

        return $found;
    }

    /** One time, if it can (still) be booked. */
    public function at(Service $service, ?string $locationId, ?string $staffId, CarbonImmutable $start, int $units = 1, ?string $without = null): ?Offer
    {
        foreach (array_merge([], ...array_values($this->between($service, $locationId, $staffId, $start, 1, $units, $without))) as $offer) {
            if ($offer->start->getTimestamp() === $start->getTimestamp()) {
                return $offer;
            }
        }

        return null;
    }

    /**
     * Whole days after each other; between the first and the last one a closed day does no harm, a day off does.
     *
     * @return Offer|null null when somebody has one of them
     */
    public function days(Service $service, ?string $locationId, ?string $staffId, CarbonImmutable $first, int $units, ?string $without = null): ?Offer
    {
        $days = array_values($this->between($service, $locationId, $staffId, $first, $units, 1, $without));
        $start = $days[0][0] ?? null;
        $end = $days[$units - 1][0] ?? null;

        if ($start === null || $end === null) {
            return null;
        }

        $from = $start->start->startOfDay();
        $to = $end->start->addDay()->startOfDay();
        $taken = $this->taken($from, $to, $without);
        $off = DayOff::query()->where('last', '>=', $from->format('Y-m-d'))->where('first', '<', $to->format('Y-m-d'))->get();
        $location = $locationId === null ? null : Location::query()->find($locationId);
        $staff = array_values(array_filter(array_intersect($start->staff, $end->staff), fn (?string $id): bool => ($taken[$id ?? ''] ?? []) === []
            && ! $off->contains(fn (DayOff $one): bool => $this->concerns($one, $id, $location))));

        return $staff === [] ? null : new Offer($start->start, $end->end, $staff);
    }

    /** Whether the time of a booking is still nobody else's; inside a transaction, with what others have just written. */
    public function isFree(Booking $booking): bool
    {
        if ($booking->blocks_from === null || $booking->blocks_to === null) {
            return true;
        }

        foreach ($this->taken($booking->blocks_from, $booking->blocks_to, $booking->id, true)[$booking->staff_id ?? ''] ?? [] as $other) {
            if ($other['from'] < $booking->blocks_to->getTimestamp() && $other['to'] > $booking->blocks_from->getTimestamp()) {
                return false;
            }
        }

        return true;
    }

    /** Not too soon, not too far. */
    public function inTime(Service $service, CarbonImmutable $start): bool
    {
        return $start >= now()->addHours($service->notice_hours) && $start < now($this->settings->zone())->startOfDay()->addDays($service->horizon_days + 1);
    }

    /**
     * When it is open that day for this service, by this person, there.
     *
     * @param  Collection<int, DayOff>|null  $off
     * @return list<array{string, string}>
     */
    public function open(CarbonImmutable $day, ?Service $service, ?Staff $person, ?Location $location, ?Collection $off = null): array
    {
        $date = $day->format('Y-m-d');
        $off ??= DayOff::query()->where('last', '>=', $date)->where('first', '<=', $date)->get();

        if ($off->contains(fn (DayOff $one): bool => $one->first->format('Y-m-d') <= $date && $one->last->format('Y-m-d') >= $date && $this->concerns($one, $person?->id, $location))) {
            return [];
        }

        $key = Hours::key($day);
        $open = ($location?->hours === null ? $this->settings->hours() : Hours::clean($location->hours))[$key] ?? [];

        if ($person?->hours !== null) {
            $own = Hours::clean($person->hours)[$key] ?? [];
            // Somebody may work outside the general hours, but not in a place that is closed.
            $open = $location?->hours === null ? $own : Hours::both($open, $own);
        }

        return $service?->hours === null ? $open : Hours::both($open, Hours::clean($service->hours)[$key] ?? []);
    }

    private function concerns(DayOff $off, ?string $staffId, ?Location $location): bool
    {
        return ($off->staff_id === null || $off->staff_id === $staffId) && ($off->location_id === null || $off->location_id === $location?->id);
    }

    /**
     * What is taken, by staff ("" for nobody's): the bookings with their breaks, and the sessions of the groups.
     *
     * @return array<string, list<Taken>>
     */
    private function taken(CarbonImmutable $from, CarbonImmutable $to, ?string $without, bool $sure = false): array
    {
        $taken = [];
        // A break may reach over midnight.
        [$from, $to] = [$from->utc()->subDay(), $to->utc()->addDay()];

        foreach (Booking::query()->taking()->whereNull('session_id')->where('blocks_from', '<', $to)->where('blocks_to', '>', $from)->when($without !== null, fn ($all) => $all->whereKeyNot($without))->when($sure, fn ($all) => $all->lockForUpdate())->get(['staff_id', 'blocks_from', 'blocks_to']) as $one) {
            $taken[$one->staff_id ?? ''][] = ['from' => (int) $one->blocks_from?->getTimestamp(), 'to' => (int) $one->blocks_to?->getTimestamp()];
        }

        foreach (Session::query()->where('cancelled', false)->where('starts_at', '<', $to)->where('ends_at', '>', $from)->get(['staff_id', 'starts_at', 'ends_at']) as $one) {
            $taken[$one->staff_id ?? ''][] = ['from' => $one->starts_at->getTimestamp(), 'to' => $one->ends_at->getTimestamp()];
        }

        return array_map(function (array $list): array {
            usort($list, fn (array $a, array $b): int => $a['from'] <=> $b['from']);

            return $list;
        }, $taken);
    }

    /**
     * @param  list<array{string, string}>  $open
     * @param  list<Taken>  $taken
     * @return list<array{CarbonImmutable, CarbonImmutable}>
     */
    private function times(CarbonImmutable $day, array $open, array $taken, Service $service, int $units): array
    {
        $length = $service->minutes * $units * 60;
        [$before, $after] = [$service->buffer_before * 60, $service->buffer_after * 60];
        $found = [];

        foreach ($open as [$from, $to]) {
            $from = Hours::at($day, $from)->getTimestamp();
            $to = Hours::at($day, $to)->getTimestamp();

            // The gaps: from the opening or from the end of something, to the next one.
            $starts = [$from];

            foreach ($taken as $one) {
                if ($from < $one['to'] + $before && $to > $one['to'] + $before) {
                    // To five minutes, so nobody is offered 10:07.
                    $starts[] = (int) (ceil(($one['to'] + $before) / 300) * 300);
                }
            }

            foreach ($starts as $gap) {
                // In fixed bands only the opening counts, whatever is taken.
                if ($service->step === null && $gap !== $from) {
                    continue;
                }

                $step = $service->step === null ? $length + $before + $after : $service->step * 60;

                for ($start = $gap; $start + $length <= $to; $start += $step) {
                    foreach ($taken as $one) {
                        if ($start - $before < $one['to'] && $start + $length + $after > $one['from']) {
                            // Fixed bands go on after it; a gap ends here, the next one starts by itself.
                            if ($service->step === null) {
                                continue 2;
                            }

                            break 2;
                        }
                    }

                    $found[$start] = true;
                }
            }
        }

        ksort($found);

        return array_map(fn (int $start): array => [CarbonImmutable::createFromTimestamp($start, $day->getTimezone()), CarbonImmutable::createFromTimestamp($start + $length, $day->getTimezone())], array_keys($found));
    }

    /**
     * @param  list<array{string, string}>  $open
     * @param  list<Taken>  $taken
     * @return list<array{CarbonImmutable, CarbonImmutable}>
     */
    private function whole(CarbonImmutable $day, array $open, array $taken): array
    {
        [$from, $to] = [$day->startOfDay()->getTimestamp(), $day->addDay()->startOfDay()->getTimestamp()];

        foreach ($taken as $one) {
            if ($one['from'] < $to && $one['to'] > $from) {
                return [];
            }
        }

        return $open === [] ? [] : [[Hours::at($day, $open[0][0]), Hours::at($day, $open[count($open) - 1][1])]];
    }
}
