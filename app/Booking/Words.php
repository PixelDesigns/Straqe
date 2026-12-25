<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Booking;
use App\Booking\Models\Service;
use App\Core\Calendar\CalendarItem;
use App\Core\Calendar\Moments;
use App\Core\Money\Price;
use Carbon\CarbonImmutable;

/** The bookings in words: when, how long, how much. */
final readonly class Words
{
    public function __construct(private BookingSettings $settings) {}

    /** "1 óra 30 perc" */
    public static function length(int $minutes): string
    {
        $hours = intdiv($minutes, 60);

        return implode(' ', array_filter([
            $hours > 0 ? trans_choice('booking_public.hours', $hours, ['count' => $hours]) : '',
            $minutes % 60 > 0 || $hours === 0 ? (string) __('booking_public.minutes', ['count' => $minutes % 60]) : '',
        ]));
    }

    public function money(int $amount, ?string $currency = null): string
    {
        return Price::format($amount, $currency ?? $this->settings->currency());
    }

    /** "12 000 Ft / fő"; empty without a price. */
    public function price(Service $service): string
    {
        if ($service->price === null) {
            return '';
        }

        $per = match (true) {
            $service->price === 0, $service->kind === 'queue' => '',
            $service->kind === 'days' => (string) __('booking_public.per_day'),
            $service->kind === 'group' => (string) __('booking_public.per_person'),
            $service->hasLength() => self::length($service->minutes),
            default => '',
        };

        return $service->price === 0 ? (string) __('booking_public.free') : $this->money($service->price).($per === '' ? '' : ' / '.$per);
    }

    /** When a booking is, as the site's clock says; for a request what was asked for. */
    public function when(Booking $booking, ?string $locale = null): string
    {
        if ($booking->starts_at === null) {
            $part = $booking->wanted_part === null ? '' : (string) __("booking_public.parts.{$booking->wanted_part}", [], $locale);

            return trim(($booking->wanted_day === null ? '' : Moments::day($booking->wanted_day, $locale)).' '.($part === '' ? '' : mb_strtolower($part))) ?: (string) __('booking_public.any_time', [], $locale);
        }

        $start = $booking->starts_at->setTimezone($this->settings->zone());
        $end = $booking->ends_at?->setTimezone($this->settings->zone());

        return match ($booking->kind) {
            'days' => Moments::range($start, $end, true, $locale),
            'queue' => Moments::day($start, $locale).' – '.__('booking_public.queue_number', ['number' => $booking->queue_number], $locale),
            default => Moments::range($start, $end, false, $locale),
        };
    }

    /**
     * What is known of a booking, for its page and the letters.
     *
     * @return array<string, string>
     */
    public function details(Booking $booking, ?string $locale = null): array
    {
        $many = $booking->series_id === null ? 1 : Booking::query()->where('series_id', $booking->series_id)->count();
        $say = fn (string $key): string => (string) __("booking_public.fields.{$key}", [], $locale);

        return array_filter([
            $say('service') => $booking->service_name,
            $say('when') => $this->when($booking, $locale),
            $say('staff') => $booking->staff->name ?? '',
            $say('place') => $booking->location === null ? '' : implode(', ', array_filter([$booking->location->name, $booking->location->address])),
            $say('people') => $booking->people > 1 ? (string) $booking->people : '',
            $say('price') => $booking->price === null || $booking->price === 0 ? '' : $this->money($booking->price, $booking->currency).($many > 1 ? " × {$many}" : ''),
            $say('due') => $booking->due > 0 && $booking->paid === 0 ? $this->money($booking->due, $booking->currency) : '',
            $say('paid') => $booking->paid > 0 ? $this->money($booking->paid, $booking->currency) : '',
            $say('number') => $booking->number(),
        ], fn (string $text): bool => $text !== '');
    }

    /** For the customer's calendar: the service and its time, nothing of the customer. */
    public function item(Booking $booking, string $url = ''): ?CalendarItem
    {
        if ($booking->starts_at === null || $booking->ends_at === null || $booking->kind === 'queue') {
            return null;
        }

        [$start, $end] = [$booking->starts_at->setTimezone($this->settings->zone()), $booking->ends_at->setTimezone($this->settings->zone())];

        return new CalendarItem('booking-'.strtolower($booking->id), $booking->service_name, $booking->kind === 'days' ? $start->startOfDay() : $start, $booking->kind === 'days' ? $end->subSecond()->addDay()->startOfDay() : $end, $booking->kind === 'days',
            $booking->location === null ? '' : implode(', ', array_filter([$booking->location->name, $booking->location->address])), $booking->staff->name ?? '', $url, $booking->status === 'cancelled');
    }

    public function day(string $date): ?CarbonImmutable
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $match) === 1 && checkdate((int) $match[2], (int) $match[3], (int) $match[1]) ? CarbonImmutable::parse($date, $this->settings->zone())->startOfDay() : null;
    }
}
