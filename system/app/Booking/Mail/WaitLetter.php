<?php

declare(strict_types=1);

namespace App\Booking\Mail;

use App\Booking\BookingSettings;
use App\Booking\Links;
use App\Booking\Models\Service;
use App\Booking\Models\Wait;
use App\Content\PublicUrls;
use App\Core\Calendar\Moments;
use App\Core\Http\SiteUrl;
use App\Core\Mail\PlainText;
use App\Core\Mail\QueuedMail;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To somebody on the waiting list: a time got free. */
class WaitLetter extends QueuedMail
{
    public function __construct(public string $waitId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('booking_public.mail.wait.subject'));
    }

    public function content(): Content
    {
        $wait = Wait::query()->findOrFail($this->waitId);
        $service = Service::query()->findOrFail($wait->service_id);
        $day = CarbonImmutable::parse($wait->day->format('Y-m-d'), app(BookingSettings::class)->zone());

        return new Content(markdown: 'booking.mail', with: [
            'text' => PlainText::html(strtr((string) __('booking_public.mail.wait.body'), ['{name}' => $wait->name])),
            'message_of_site' => '',
            'details' => [(string) __('booking_public.fields.service') => $service->name($wait->locale), (string) __('booking_public.fields.day') => Moments::day($day, $wait->locale)],
            'buttons' => [['url' => SiteUrl::to(app(PublicUrls::class)->to('/'.Links::PATH, $wait->locale)).'?'.http_build_query(array_filter(['service' => $service->id, 'place' => $wait->location_id, 'who' => $wait->staff_id, 'day' => $day->format('Y-m-d')])), 'text' => (string) __('booking_public.open')]],
            'google' => null,
        ]);
    }
}
