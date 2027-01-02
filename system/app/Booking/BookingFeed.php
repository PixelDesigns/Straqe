<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Booking;
use App\Content\PublicUrls;
use App\Core\Calendar\Calendar;
use App\Core\Calendar\CalendarItem;
use App\Core\Http\SiteUrl;
use App\Core\Settings\Settings;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** The bookings in the calendar of the site's own people: a secret address to subscribe to. */
final readonly class BookingFeed
{
    public function __construct(private Settings $settings, private Words $words, private PublicUrls $urls) {}

    public function url(): ?string
    {
        $secret = $this->settings->string('booking.feed');

        return $secret === '' ? null : SiteUrl::to($this->urls->to('/'.Links::PATH.'/'.$secret.'.ics'));
    }

    /** A new address; the one before stops working. */
    public function renew(bool $on): void
    {
        $this->settings->set(['booking.feed' => $on ? Str::random(40) : '']);
    }

    public function show(string $secret): ?Response
    {
        $known = $this->settings->string('booking.feed');

        if ($known === '' || ! hash_equals($known, $secret)) {
            return null;
        }

        $bookings = Booking::query()->with(['staff', 'location'])->whereIn('status', ['confirmed', 'completed'])->where('starts_at', '>', now()->subDays(30))->orderBy('starts_at')->limit(1000)->get();
        $items = [];

        foreach ($bookings as $booking) {
            $item = $this->words->item($booking);

            if ($item !== null) {
                // This one is for the site: here the name of the customer belongs to it.
                $items[] = new CalendarItem($item->uid, "{$booking->service_name} – {$booking->name}", $item->start, $item->end, $item->allDay, $item->place, implode("\n", array_filter([$booking->staff->name ?? '', $booking->phone, (string) $booking->note])));
            }
        }

        return Calendar::response((string) __('booking.title'), 'foglalasok', ...$items);
    }
}
