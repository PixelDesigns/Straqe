<?php

declare(strict_types=1);

namespace App\Shop\Mail;

use App\Core\Mail\QueuedMail;
use App\Shop\Orders\Order;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the shop: a new order. */
class NewOrderMail extends QueuedMail
{
    public function __construct(public string $orderId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('shop.mail.subject', ['number' => $this->order()->number]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'shop.mail-new-order', with: ['order' => $order = $this->order(), 'link' => route('shop.orders.show', $order)]);
    }

    private function order(): Order
    {
        return Order::query()->with('lines')->findOrFail($this->orderId);
    }
}
