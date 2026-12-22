<?php

declare(strict_types=1);

namespace App\Shop\Mail;

use App\Content\PublicUrls;
use App\Shop\Checkout\Methods;
use App\Shop\Downloads\Downloads;
use App\Shop\Orders\Order;
use App\Shop\ShopSettings;
use App\Shop\Storefront\ShopPages;
use App\Shop\Storefront\WithdrawalPage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the customer: the order came in ("placed"), or something happened to it. */
class OrderMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $orderId, public string $what, public string $amount = '') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __("shop_public.mail.{$this->what}.subject", ['number' => $this->order()->number]));
    }

    public function content(): Content
    {
        $order = $this->order();
        $notes = app(ShopSettings::class)->payments()[$order->payment_key]['notes'] ?? [];

        return new Content(markdown: 'shop.mail-order', with: [
            'order' => $order,
            'what' => $this->what,
            'amount' => $this->amount,
            'unpaid' => $this->what === 'placed' && Methods::isOnline($order->payment_key),
            'downloads' => $this->what === 'downloads' ? app(Downloads::class)->links($order) : [],
            'instructions' => $this->what === 'placed' ? ($notes[$order->locale] ?? array_values($notes)[0] ?? '') : '',
            'withdrawal' => url(app(PublicUrls::class)->to('/'.WithdrawalPage::PATH.'/'.$order->token, $order->locale)),
            'link' => url(app(PublicUrls::class)->to('/'.ShopPages::ORDER.'/'.$order->token, $order->locale)),
        ]);
    }

    private function order(): Order
    {
        return Order::query()->with('lines')->findOrFail($this->orderId);
    }
}
