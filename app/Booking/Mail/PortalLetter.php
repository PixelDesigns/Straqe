<?php

declare(strict_types=1);

namespace App\Booking\Mail;

use App\Core\Mail\PlainText;
use App\Core\Mail\QueuedMail;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The short-lived link to a customer's own bookings. */
class PortalLetter extends QueuedMail
{
    public function __construct(public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('booking_public.mail.portal.subject'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'booking.mail', with: [
            'text' => PlainText::html((string) __('booking_public.mail.portal.body')), 'message_of_site' => '', 'details' => [], 'google' => null,
            'buttons' => [['url' => $this->url, 'text' => (string) __('booking_public.mail.portal.button')]],
        ]);
    }
}
