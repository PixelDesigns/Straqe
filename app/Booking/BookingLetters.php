<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Mail\CustomerLetter;
use App\Booking\Mail\SiteLetter;
use App\Booking\Models\Booking;
use App\Core\Language\AdminLanguage;
use Illuminate\Support\Facades\Mail;

/** The letters about a booking, through the queue: nobody waits for the mail server. */
final readonly class BookingLetters
{
    public function __construct(private BookingSettings $settings, private AdminLanguage $languages) {}

    /** @param string $kind one of BookingSettings::LETTERS, or "pay" and "moved", which always go */
    public function customer(Booking $booking, string $kind, string $message = ''): void
    {
        if ($booking->email !== '' && (! in_array($kind, BookingSettings::LETTERS, true) || $this->settings->letter($kind, $booking->locale)['enabled'])) {
            Mail::to($booking->email)->locale($booking->locale)->queue(new CustomerLetter($booking->id, $kind, $message));
        }
    }

    /** @param string $what new, cancelled, moved, or the problem of a payment */
    public function site(Booking $booking, string $what): void
    {
        foreach (array_unique(array_filter([$this->settings->notify(), $booking->staff->email ?? ''])) as $address) {
            Mail::to($address)->locale($this->languages->ofAddress($address))->queue(new SiteLetter($booking->id, $what));
        }
    }
}
