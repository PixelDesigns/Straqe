<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Booking;
use App\Booking\Models\Location;
use App\Booking\Models\Service;
use App\Booking\Models\Session;
use App\Booking\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/** Which days have something free, for every kind of service. */
final readonly class Availability
{
    public const string FREE = 'free';

    public const string FULL = 'full';

    public const string CLOSED = 'closed';

    public function __construct(private Slots $slots, private BookingSettings $settings) {}

    /** @return array<string, string> the days with FREE, FULL or CLOSED */
    public function days(Service $service, ?string $locationId, ?string $staffId, CarbonImmutable $first, int $days, int $units = 1, ?string $without = null): array
    {
        $first = $first->setTimezone($this->settings->zone())->startOfDay();
        $found = [];

        if ($service->kind === 'group') {
            foreach ($this->sessions($service, $locationId, $staffId, $first, $days) as $session) {
                $day = $session->starts_at->setTimezone($this->settings->zone())->format('Y-m-d');
                $found[$day] = $session->left() > 0 || ($found[$day] ?? '') === self::FREE ? self::FREE : self::FULL;
            }
        }

        $offers = $service->kind === 'time' || $service->kind === 'days' ? $this->slots->between($service, $locationId, $staffId, $first, $days, $units, $without) : [];
        $location = $locationId === null ? null : Location::query()->find($locationId);
        $staff = array_values($this->slots->staff($service, $locationId)->when($staffId !== null, fn ($all) => $all->where('id', $staffId))->all()) ?: [null];
        $states = [];

        for ($day = $first, $n = 0; $n < $days; $day = $day->addDay(), $n++) {
            $date = $day->format('Y-m-d');
            $states[$date] = match (true) {
                $service->kind === 'group' => $found[$date] ?? self::CLOSED,
                ($offers[$date] ?? []) !== [] => self::FREE,
                ! $this->isOpen($service, $day, $staff, $location, $units) => self::CLOSED,
                $service->kind === 'queue' => $this->numbersLeft($service, $locationId, $day) > 0 ? self::FREE : self::FULL,
                $service->kind === 'request' => self::FREE,
                default => self::FULL,
            };
        }

        return $states;
    }

    public function isFree(Service $service, ?string $locationId, ?string $staffId, CarbonImmutable $day): bool
    {
        return ($this->days($service, $locationId, $staffId, $day, 1, $service->kind === 'days' ? 1 : $service->units_min)[$day->setTimezone($this->settings->zone())->format('Y-m-d')] ?? '') === self::FREE;
    }

    /** @return Collection<int, Session> those of a group still to be booked, the full ones too */
    public function sessions(Service $service, ?string $locationId, ?string $staffId, CarbonImmutable $from, int $days): Collection
    {
        return Session::query()->where('service_id', $service->id)->where('cancelled', false)
            ->when($locationId !== null, fn ($sessions) => $sessions->where('location_id', $locationId))
            ->when($staffId !== null, fn ($sessions) => $sessions->where('staff_id', $staffId))
            ->where('starts_at', '>=', $from->max(now()->addHours($service->notice_hours))->utc())
            ->where('starts_at', '<', $from->addDays($days)->min(now()->addDays($service->horizon_days + 1))->utc())
            ->orderBy('starts_at')->get();
    }

    /** How many can still come that day. */
    public function numbersLeft(Service $service, ?string $locationId, CarbonImmutable $day): int
    {
        return max(0, $service->capacity - $this->queue($service, $locationId, $day)->count());
    }

    /** @return Collection<int, Booking> */
    public function queue(Service $service, ?string $locationId, CarbonImmutable $day): Collection
    {
        $day = $day->setTimezone($this->settings->zone())->startOfDay();

        return Booking::query()->taking()->where('service_id', $service->id)->where('location_id', $locationId)->where('starts_at', '>=', $day->utc())->where('starts_at', '<', $day->addDay()->utc())->get();
    }

    /**
     * Whether it could be had that day at all, if nobody had booked.
     *
     * @param  list<Staff|null>  $staff
     */
    private function isOpen(Service $service, CarbonImmutable $day, array $staff, ?Location $location, int $units): bool
    {
        $length = $service->kind === 'time' ? $service->minutes * $units : 0;

        foreach ($staff as $person) {
            $open = $this->slots->open($day, $service, $person, $location);
            $last = $open === [] ? null : Hours::at($day, $open[count($open) - 1][1])->subMinutes($length);

            if ($last !== null && $this->slots->inTime($service, $service->kind === 'days' ? Hours::at($day, $open[0][0]) : $last)) {
                return true;
            }
        }

        return false;
    }
}
