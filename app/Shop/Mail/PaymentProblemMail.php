<?php

declare(strict_types=1);

namespace App\Shop\Mail;

use App\Core\Mail\QueuedMail;
use App\Shop\Orders\Order;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the shop: money came that it has to look at (paid twice, paid after it was cancelled, another amount). */
class PaymentProblemMail extends QueuedMail
{
    public function __construct(public string $orderId, public string $problem) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('shop.payment_mail.subject', ['number' => $this->order()->number]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'shop.mail-payment-problem', with: [
            'text' => (string) __("shop.payment_mail.{$this->problem}", ['number' => $this->order()->number]),
            'link' => route('shop.orders.show', $this->order()),
        ]);
    }

    private function order(): Order
    {
        return Order::query()->findOrFail($this->orderId);
    }
}
