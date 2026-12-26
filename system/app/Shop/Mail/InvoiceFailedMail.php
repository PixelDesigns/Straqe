<?php

declare(strict_types=1);

namespace App\Shop\Mail;

use App\Core\Mail\QueuedMail;
use App\Shop\Orders\Order;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the shop: the invoice of an order could not be made. */
class InvoiceFailedMail extends QueuedMail
{
    public function __construct(public string $orderId, public string $error) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('shop.invoice_mail.subject', ['number' => $this->order()->number]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'shop.mail-invoice-failed', with: [
            'text' => (string) __('shop.invoice_mail.text', ['number' => $this->order()->number]),
            'error' => $this->error,
            'link' => route('shop.orders.show', $this->order()),
        ]);
    }

    private function order(): Order
    {
        return Order::query()->findOrFail($this->orderId);
    }
}
