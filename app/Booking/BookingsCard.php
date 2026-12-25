<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Booking;
use App\Core\Calendar\Moments;
use App\Core\Dashboard\DashboardCard;

/** Today's bookings on the dashboard, and what waits for an answer. */
final readonly class BookingsCard
{
    public function __construct(private BookingSettings $settings) {}

    public function card(): DashboardCard
    {
        $today = now($this->settings->zone())->startOfDay();
        $count = Booking::query()->whereIn('status', ['confirmed', 'completed'])->where('starts_at', '>=', $today->utc())->where('starts_at', '<', $today->addDay()->utc())->count();
        $waiting = Booking::query()->where('status', 'pending')->count();
        $url = route('booking.index', absolute: false);

        return new DashboardCard((string) __('booking.card.title'), 'calendar', (string) $count, (string) __('booking.card.note'), $url, [
            ...($waiting === 0 ? [] : [['label' => (string) __('booking.card.waiting'), 'value' => (string) $waiting, 'url' => $url.'?view=pending']]),
            ...array_values(Booking::query()->where('status', 'confirmed')->where('starts_at', '>', now())->orderBy('starts_at')->limit(3)->get()->map(fn (Booking $one): array => [
                'label' => $one->service_name, 'value' => $one->starts_at === null ? '' : Moments::short($one->starts_at->setTimezone($this->settings->zone()), $one->kind !== 'time' && $one->kind !== 'group'), 'url' => $url,
            ])->all()),
        ]);
    }
}
