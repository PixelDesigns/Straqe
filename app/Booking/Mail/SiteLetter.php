<?php

declare(strict_types=1);

namespace App\Booking\Mail;

use App\Booking\Links;
use App\Booking\Models\Booking;
use App\Booking\Words;
use App\Core\Mail\QueuedMail;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the site's people: a booking came, or something happened to one. */
class SiteLetter extends QueuedMail
{
    /** @param string $what new, cancelled, moved, or the problem of a payment (payments.problems) */
    public function __construct(public string $bookingId, public string $what) {}

    public function envelope(): Envelope
    {
        $booking = $this->booking();
        $key = $this->isPayment() ? 'problem' : ($this->what === 'new' && $booking->status === 'pending' ? 'pending' : $this->what);

        return new Envelope(subject: (string) __("booking.mail.{$key}", ['service' => $booking->service_name, 'when' => app(Words::class)->when($booking)]));
    }

    public function content(): Content
    {
        $booking = $this->booking();

        return new Content(markdown: 'booking.mail', with: [
            'text' => e((string) ($this->isPayment() ? __("payments.problems.{$this->what}") : __("booking.mail.{$this->what}_text"))),
            'message_of_site' => '',
            'details' => [...app(Words::class)->details($booking), ...array_filter([
                (string) __('booking_public.fields.name') => $booking->name, (string) __('booking_public.fields.email') => $booking->email, (string) __('booking_public.fields.phone') => $booking->phone, (string) __('booking_public.fields.note') => (string) $booking->note,
            ])],
            'buttons' => [
                ...($this->what === 'new' && $booking->status === 'pending' ? [['url' => app(Links::class)->decide($booking), 'text' => (string) __('booking.mail.decide')]] : []),
                ['url' => route('booking.index'), 'text' => (string) __('booking.mail.button')],
            ],
            'google' => null,
        ]);
    }

    private function isPayment(): bool
    {
        return ! in_array($this->what, ['new', 'cancelled', 'moved'], true);
    }

    private function booking(): Booking
    {
        return Booking::query()->with(['staff', 'location'])->findOrFail($this->bookingId);
    }
}
