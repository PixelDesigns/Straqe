<?php

declare(strict_types=1);

namespace App\Booking\Mail;

use App\Booking\BookingSettings;
use App\Booking\Links;
use App\Booking\Models\Booking;
use App\Booking\Words;
use App\Core\Calendar\Calendar;
use App\Core\Mail\PlainText;
use App\Core\Mail\QueuedMail;
use App\Core\Settings\Settings;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the customer, in the words of the site if it wrote some (Booking settings → Letters). */
class CustomerLetter extends QueuedMail
{
    /** What a letter can be written with. */
    public const array TAGS = ['name', 'service', 'when', 'staff', 'place', 'number', 'site'];

    /** @param string $message of the site, with a cancellation */
    public function __construct(public string $bookingId, public string $kind, public string $message = '') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: trim((string) preg_replace('/\s+/u', ' ', $this->write('subject'))));
    }

    public function content(): Content
    {
        $booking = $this->booking();
        $links = app(Links::class);
        $isOpen = in_array($booking->status, Booking::OPEN, true);
        $item = in_array($this->kind, ['confirmed', 'moved', 'reminder'], true) ? app(Words::class)->item($booking, $links->of($booking)) : null;

        return new Content(markdown: 'booking.mail', with: [
            'text' => PlainText::html($this->write('body')),
            'message_of_site' => $this->message === '' ? '' : PlainText::html($this->message),
            'details' => app(Words::class)->details($booking, $booking->locale),
            'buttons' => $isOpen ? [['url' => $links->of($booking), 'text' => (string) __($this->kind === 'pay' ? 'booking_public.mail.pay_button' : 'booking_public.mail.button')]] : [],
            'google' => $item === null ? null : Calendar::googleUrl($item),
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $booking = $this->booking();
        $item = in_array($this->kind, ['confirmed', 'moved', 'reminder'], true) ? app(Words::class)->item($booking, app(Links::class)->of($booking)) : null;

        return $item === null ? [] : [Attachment::fromData(fn (): string => Calendar::file($booking->service_name, [$item]), "{$booking->number()}.ics")->withMime('text/calendar')];
    }

    private function write(string $part): string
    {
        $booking = $this->booking();
        $own = app(BookingSettings::class)->letter($this->kind, $booking->locale)[$part === 'subject' ? 'subject' : 'body'];
        $values = [
            '{name}' => $booking->name, '{service}' => $booking->service_name, '{when}' => app(Words::class)->when($booking, $booking->locale), '{staff}' => $booking->staff->name ?? '',
            '{place}' => $booking->location->name ?? '', '{number}' => $booking->number(), '{site}' => app(Settings::class)->string('site.name'),
        ];

        return strtr($own ?: (string) __("booking_public.mail.{$this->kind}.{$part}"), $values);
    }

    private function booking(): Booking
    {
        return Booking::query()->with(['staff', 'location'])->findOrFail($this->bookingId);
    }
}
