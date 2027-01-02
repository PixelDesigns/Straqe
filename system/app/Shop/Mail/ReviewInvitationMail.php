<?php

declare(strict_types=1);

namespace App\Shop\Mail;

use App\Content\Models\Entry;
use App\Core\Http\SiteUrl;
use App\Core\Mail\QueuedMail;
use App\Shop\Orders\Order;
use App\Shop\Reviews\Invitations;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** One letter to a customer who asked for it: how was what they bought? */
class ReviewInvitationMail extends QueuedMail
{
    public function __construct(public string $orderId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('shop_public.reviews.mail.subject'));
    }

    public function content(): Content
    {
        $order = Order::query()->findOrFail($this->orderId);
        $invitations = app(Invitations::class);

        return new Content(markdown: 'shop.mail-review-invitation', with: [
            'name' => $order->name,
            'products' => array_map(fn (Entry $entry): string => $entry->title, $invitations->waiting($order)),
            'link' => SiteUrl::to($invitations->address($order)),
        ]);
    }
}
