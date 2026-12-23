<?php

declare(strict_types=1);

namespace App\Shop\Mail;

use App\Content\PublicUrls;
use App\Core\Mail\QueuedMail;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderAccess;
use App\Shop\Storefront\ShopPages;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the customer: a link that opens the details of an old order for a day (OrderAccess). */
class OrderLinkMail extends QueuedMail
{
    public function __construct(public string $orderId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('shop_public.order.link.subject', ['number' => $this->order()->number]));
    }

    public function content(): Content
    {
        $order = $this->order();

        return new Content(markdown: 'shop.mail-order-link', with: [
            'order' => $order,
            'hours' => OrderAccess::KEY_HOURS,
            'link' => app(PublicUrls::class)->to('/'.ShopPages::ORDER."/{$order->token}").'?'.OrderAccess::PARAM.'='.app(OrderAccess::class)->key($order),
        ]);
    }

    private function order(): Order
    {
        return Order::query()->findOrFail($this->orderId);
    }
}
