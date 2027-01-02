<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Booking;
use App\Booking\Models\Service;
use App\Booking\Models\Session;
use App\Core\Leads\LeadSources;
use App\Core\Money\Price;
use App\Core\System\Value;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Everything that happens to a booking goes through here. Whatever takes a
 * time looks at what is free once more, one after the other, so two people
 * can never get the same one.
 */
final readonly class Bookings
{
    /** Bookings still to come of one address: nobody fills up the calendar alone. */
    public const int OPEN_PER_ADDRESS = 12;

    /** How long an accepted booking waits for the money. */
    private const int PAY_HOURS = 24;

    public function __construct(private Slots $slots, private Availability $availability, private BookingSettings $settings, private BookingLetters $letters, private LeadSources $leads) {}

    /**
     * @param  array{name: string, email: string, phone: string, note: string}  $contact
     * @return Booking the first one, when it is for more weeks
     *
     * @throws BookingException
     */
    public function book(Choice $choice, array $contact, string $locale, ?string $gateway): Booking
    {
        $service = $choice->service;
        $email = mb_strtolower(trim($contact['email']));

        $first = $this->alone(function () use ($choice, $service, $contact, $email, $locale, $gateway): Booking {
            if (Booking::query()->where('email', $email)->whereIn('status', Booking::OPEN)->where(fn ($some) => $some->whereNull('starts_at')->orWhere('starts_at', '>', now()))->count() >= self::OPEN_PER_ADDRESS) {
                throw new BookingException('too_many');
            }

            $dates = $this->dates($choice);
            $total = $service->total($choice->units, $choice->people, count($dates));
            $due = $gateway === null || $service->kind === 'request' ? 0 : $this->due($service, $total ?? 0);
            $status = $service->approval || $service->kind === 'request' ? 'pending' : ($due > 0 ? 'unpaid' : 'confirmed');
            $series = count($dates) > 1 ? strtolower((string) Str::ulid()) : null;
            $first = null;

            foreach ($dates as $date) {
                $booking = new Booking;
                $booking->forceFill([
                    ...$date,
                    'service_id' => $service->id, 'service_name' => mb_substr($service->name(), 0, 160), 'kind' => $service->kind, 'location_id' => $choice->locationId ?? $choice->session?->location_id, 'series_id' => $series,
                    'status' => $status, 'holds' => $service->kind !== 'request' && ($status !== 'pending' || $service->holds), 'expires_at' => $status === 'unpaid' ? now()->addMinutes($this->settings->rules()['pay_minutes']) : null,
                    'units' => $choice->units, 'people' => $choice->people, 'name' => $contact['name'], 'email' => $email, 'phone' => $contact['phone'], 'note' => $contact['note'] === '' ? null : $contact['note'], 'locale' => $locale,
                    'price' => $service->total($choice->units, $choice->people, 1), 'currency' => $this->settings->currency(), 'gateway' => $due > 0 ? $gateway : null,
                    // The first one is paid, for all of them.
                    'due' => $first === null ? $due : 0,
                ])->save();

                // Once more with what is written since: a late payment may have brought one back (paid()).
                if ($booking->holds) {
                    $this->mustBeFree($booking);
                }

                $first ??= $booking;
            }

            return $first ?? throw new BookingException('taken');
        });

        // Until it is paid nobody is told: it is only a try.
        if ($first->status !== 'unpaid') {
            $this->letters->customer($first, $first->status === 'pending' ? 'received' : 'confirmed');
            $this->letters->site($first, 'new');
        }

        return $first;
    }

    /**
     * Written in by the site: any time that is nobody else's.
     *
     * @param  array{name: string, email: string, phone: string, note: string}  $contact
     *
     * @throws BookingException
     */
    public function write(Service $service, ?string $locationId, ?string $staffId, CarbonImmutable $start, int $units, array $contact, string $locale, bool $tell): Booking
    {
        $booking = new Booking;
        $end = $service->kind === 'days' ? $start->addDays($units - 1)->endOfDay()->startOfSecond() : $start->addMinutes($service->minutes * ($service->kind === 'time' ? $units : 1));
        $booking->forceFill([
            'service_id' => $service->id, 'service_name' => mb_substr($service->name($locale), 0, 160), 'kind' => $service->kind, 'staff_id' => $staffId, 'location_id' => $locationId, 'status' => 'confirmed',
            ...$this->times($service, $start, $end), 'holds' => true, 'units' => $units, ...$contact, 'email' => mb_strtolower($contact['email']), 'locale' => $locale, 'price' => $service->total($units, 1, 1), 'currency' => $this->settings->currency(),
        ]);
        $this->alone(function () use ($booking): void {
            $this->mustBeFree($booking);
            $booking->save();
        });

        if ($tell) {
            $this->letters->customer($booking, 'confirmed');
        }

        return $booking;
    }

    /**
     * The site accepts it; when it is paid online, now comes the payment.
     *
     * @throws BookingException when somebody else was accepted for the time since
     */
    public function accept(Booking $booking): void
    {
        $status = $this->alone(function () use ($booking): string {
            $all = $this->together($booking)->where('status', 'pending');

            if ($all->isEmpty()) {
                throw new BookingException('gone');
            }

            $all->each($this->mustBeFree(...));
            $owes = $all->sum('due') > $all->sum('paid');

            foreach ($all as $one) {
                $soon = now()->addHours(self::PAY_HOURS);
                $one->forceFill(['status' => $owes ? 'unpaid' : 'confirmed', 'holds' => $one->kind !== 'request', 'expires_at' => $owes ? ($one->starts_at === null ? $soon : $soon->min($one->starts_at)) : null])->save();
            }

            return $owes ? 'unpaid' : 'confirmed';
        });

        $booking->refresh();
        $this->letters->customer($booking, $status === 'unpaid' ? 'pay' : 'confirmed');
    }

    /** The money came. @return string|null what a person has to look at */
    public function paid(Booking $booking, int $amount): ?string
    {
        // Called inside the transaction of the payment.
        $all = $this->together($booking);
        $booking = $all->firstWhere('id', $booking->id) ?? $booking;

        if ($booking->paid > 0) {
            return 'twice';
        }

        $booking->forceFill(['paid' => $amount])->save();

        // It ran out in the meantime: it is good again if nobody else took the time. Called off by a person it is not.
        if (! in_array($booking->status, ['unpaid', 'cancelled'], true) || $booking->expires_at === null
            || ($booking->expires_at->isPast() && $all->contains(fn (Booking $one): bool => ! $this->hasRoom($one)))) {
            return 'cancelled';
        }

        foreach ($all->whereIn('status', ['unpaid', 'cancelled'])->whereNotNull('expires_at') as $one) {
            $one->forceFill(['status' => 'confirmed', 'holds' => true, 'expires_at' => null])->save();
        }

        $booking->refresh();
        $this->letters->customer($booking, 'confirmed');
        $this->letters->site($booking, 'new');

        return null;
    }

    /**
     * @param  string  $message  of the site to the customer
     */
    public function cancel(Booking $booking, bool $byCustomer, string $message = '', bool $tell = true): void
    {
        // Before it is accepted or paid the dates of a series belong together.
        $all = in_array($booking->status, ['pending', 'unpaid'], true) ? $this->together($booking) : new Collection([$booking]);

        foreach ($all->whereIn('status', Booking::OPEN) as $one) {
            $one->forceFill(['status' => 'cancelled', 'holds' => false, 'expires_at' => null])->save();
        }

        $booking->refresh();

        if ($tell) {
            $this->letters->customer($booking, 'cancelled', $message);
        }

        if ($byCustomer) {
            $this->letters->site($booking, 'cancelled');
        }
    }

    public function complete(Booking $booking): void
    {
        $booking->forceFill(['status' => 'completed'])->save();
        $this->letters->customer($booking, 'completed');
    }

    /**
     * To another time of the same service.
     *
     * @throws BookingException
     */
    public function move(Booking $booking, CarbonImmutable $start, ?string $staffId, bool $byCustomer): void
    {
        $service = $booking->service ?? throw new BookingException('gone');

        if ($booking->kind !== 'time' || ! in_array($booking->status, ['pending', 'confirmed'], true)) {
            throw new BookingException('gone');
        }

        $this->alone(function () use ($booking, $service, $start, $staffId, $byCustomer): void {
            if ($byCustomer) {
                $offer = $this->slots->at($service, $booking->location_id, $staffId, $start, $booking->units, $booking->id) ?? throw new BookingException('taken');
                $staffId = in_array($booking->staff_id, $offer->staff, true) ? $booking->staff_id : $this->freest($offer->staff, $offer->start);
            }

            $booking->forceFill(['staff_id' => $staffId, 'reminded_at' => null, ...$this->times($service, $start, $start->addMinutes($service->minutes * $booking->units))]);
            $this->mustBeFree($booking);
            $booking->save();
        });

        $booking->refresh();
        $this->letters->customer($booking, 'moved');

        if ($byCustomer) {
            $this->letters->site($booking, 'moved');
        }
    }

    /** Whether the customer can still call it off or move it. */
    public function isChangeable(Booking $booking): bool
    {
        return in_array($booking->status, Booking::OPEN, true) && ($booking->starts_at === null || $booking->starts_at > now()->addHours($this->settings->rules()['cancel_hours']));
    }

    /** From the cron: the unpaid ones run out, the past ones are done, the coming ones are reminded. */
    public function tick(): void
    {
        foreach (Booking::query()->where('status', 'unpaid')->where('expires_at', '<=', now())->limit(100)->get() as $one) {
            // The date stays: a payment that comes later is known by it.
            $one->forceFill(['status' => 'cancelled', 'holds' => false])->save();
        }

        foreach (Booking::query()->where('status', 'confirmed')->where('ends_at', '<', now()->subHour())->limit(50)->get() as $one) {
            $this->complete($one);
        }

        $hours = $this->settings->rules()['reminder_hours'];

        if ($hours > 0) {
            foreach (Booking::query()->where('status', 'confirmed')->whereNull('reminded_at')->whereBetween('starts_at', [now(), now()->addHours($hours)])->limit(50)->get() as $one) {
                $one->forceFill(['reminded_at' => now()])->save();

                // Who booked for tomorrow a minute ago knows about it.
                if ($one->starts_at !== null && $one->created_at < $one->starts_at->subHours($hours)) {
                    $this->letters->customer($one, 'reminder');
                }
            }
        }
    }

    /** @param list<string> $ids */
    public function delete(array $ids): int
    {
        $this->leads->forget('booking', $ids);

        return Value::int(Booking::query()->whereKey($ids)->delete());
    }

    /** What is paid online of a price. */
    public function due(Service $service, int $total): int
    {
        $due = match ($service->payment) {
            'full' => $total,
            'percent' => intdiv($total * min(100, (int) $service->deposit), 100),
            'fixed' => min($total, (int) $service->deposit),
            default => 0,
        };
        $step = 10 ** (4 - Price::CURRENCIES[$this->settings->currency()]);

        return intdiv(2 * $due + $step, 2 * $step) * $step;
    }

    /** @return Collection<int, Booking> the dates booked in one go */
    public function together(Booking $booking): Collection
    {
        return $booking->series_id === null ? Booking::query()->whereKey($booking->id)->get() : Booking::query()->where('series_id', $booking->series_id)->orderBy('starts_at')->get();
    }

    /**
     * What is taken, for each date.
     *
     * @return list<array<string, mixed>>
     */
    private function dates(Choice $choice): array
    {
        $service = $choice->service;
        $start = $choice->start?->setTimezone($this->settings->zone());

        if ($service->kind === 'request') {
            return [['wanted_day' => $start?->format('Y-m-d'), 'wanted_part' => $choice->part, 'staff_id' => $choice->staffId]];
        }

        if ($service->kind === 'group') {
            $session = $choice->session === null ? null : Session::query()->where('service_id', $service->id)->where('cancelled', false)->find($choice->session->id);

            if ($session === null || ! $this->slots->inTime($service, $session->starts_at) || $session->left() < $choice->people) {
                throw new BookingException('taken');
            }

            return [['session_id' => $session->id, 'staff_id' => $session->staff_id, ...$this->times($service, $session->starts_at, $session->ends_at)]];
        }

        if ($start === null) {
            throw new BookingException('taken');
        }

        if ($service->kind === 'queue') {
            if ($this->availability->days($service, $choice->locationId, null, $start, 1)[$start->format('Y-m-d')] !== Availability::FREE) {
                throw new BookingException('taken');
            }

            $location = $choice->locationId === null ? null : $this->slots->locations($service)->find($choice->locationId);
            $open = $this->slots->open($start, $service, null, $location);
            [$from, $to] = $open === [] ? [$start->startOfDay(), $start->addDay()->startOfDay()] : [Hours::at($start, $open[0][0]), Hours::at($start, $open[count($open) - 1][1])];
            $last = Value::int(Booking::query()->where('service_id', $service->id)->where('location_id', $choice->locationId)->where('starts_at', '>=', $start->startOfDay()->utc())->where('starts_at', '<', $start->addDay()->startOfDay()->utc())->max('queue_number'));

            // It takes nobody's time, only a number.
            return [['queue_number' => $last + 1, 'starts_at' => $from->utc(), 'ends_at' => $to->utc()]];
        }

        if ($service->kind === 'days') {
            $offer = $this->slots->days($service, $choice->locationId, $choice->staffId, $start, $choice->units) ?? throw new BookingException('taken');

            return [['staff_id' => $this->freest($offer->staff, $offer->start), ...$this->times($service, $offer->start, $offer->end)]];
        }

        $offers = [];

        for ($week = 0; $week < $choice->weeks; $week++) {
            // The same hour by the clock, also when it is changed in between.
            $offers[] = $this->slots->at($service, $choice->locationId, $choice->staffId, $start->addWeeks($week), $choice->units) ?? throw new BookingException($week === 0 ? 'taken' : 'week_taken');
        }

        // Every week the same person, if it can be.
        $always = array_values(array_intersect(...array_map(fn (Offer $offer): array => $offer->staff, $offers), ...[$offers[0]->staff]));

        return array_map(fn (Offer $offer): array => ['staff_id' => $always === [] ? $this->freest($offer->staff, $offer->start) : $this->freest($always, $offers[0]->start), ...$this->times($service, $offer->start, $offer->end)], $offers);
    }

    /**
     * Of those who are free, who has the least to do that day.
     *
     * @param  list<string|null>  $staff
     */
    private function freest(array $staff, CarbonImmutable $day): ?string
    {
        if (count($staff) < 2) {
            return $staff[0] ?? null;
        }

        $counts = Booking::query()->taking()->whereIn('staff_id', $staff)->where('starts_at', '>=', $day->startOfDay()->utc())->where('starts_at', '<', $day->addDay()->startOfDay()->utc())->toBase()->groupBy('staff_id')->selectRaw('staff_id, count(*) as aggregate')->pluck('aggregate', 'staff_id');

        return collect($staff)->sortBy(fn (?string $id): int => Value::int($counts[$id ?? ''] ?? 0))->first();
    }

    /** @return array<string, CarbonImmutable> */
    private function times(Service $service, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $days = $service->kind === 'days';

        return [
            'starts_at' => $start->utc(), 'ends_at' => $end->utc(),
            'blocks_from' => ($days ? $start->startOfDay() : $start->subMinutes($service->buffer_before))->utc(),
            'blocks_to' => ($days ? $end->subSecond()->addDay()->startOfDay() : $end->addMinutes($service->buffer_after))->utc(),
        ];
    }

    private function hasRoom(Booking $booking): bool
    {
        if ($booking->session_id !== null) {
            $session = Session::query()->where('cancelled', false)->find($booking->session_id);

            return $session !== null && $session->left($booking->id) >= $booking->people;
        }

        return in_array($booking->kind, ['queue', 'request'], true) || $this->slots->isFree($booking);
    }

    private function mustBeFree(Booking $booking): void
    {
        if (! $this->hasRoom($booking)) {
            throw new BookingException('taken');
        }
    }

    /**
     * One after the other.
     *
     * @template T
     *
     * @param  Closure(): T  $run
     * @return T
     */
    private function alone(Closure $run): mixed
    {
        try {
            return Cache::lock('booking', 20)->block(8, fn (): mixed => DB::transaction($run, 3));
        } catch (LockTimeoutException) {
            throw new BookingException('busy');
        }
    }
}
