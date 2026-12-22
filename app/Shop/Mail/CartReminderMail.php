<?php

declare(strict_types=1);

namespace App\Shop\Mail;

use App\Content\PublicUrls;
use App\Shop\Cart\Cart;
use App\Shop\Cart\CartService;
use App\Shop\Cart\Line;
use App\Shop\Pricing\Price;
use App\Shop\ShopSettings;
use App\Shop\Storefront\ShopPages;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** A cart left at the checkout, with the way back to it and out of the letters. */
class CartReminderMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $cartId, public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('shop_public.reminder.subject'));
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->link('leiratkozas').'>']);
    }

    public function content(): Content
    {
        $cart = Cart::query()->findOrFail($this->cartId);
        $basket = app(CartService::class)->basket($cart);
        $currency = app(ShopSettings::class)->currency();

        return new Content(markdown: 'shop.mail-reminder', with: [
            'name' => (string) ($cart->checkout['name'] ?? ''),
            'lines' => array_map(fn (Line $line): array => ['name' => trim($line->name.($line->variant === '' ? '' : " ({$line->variant})")), 'quantity' => $line->quantity, 'price' => Price::format($line->gross, $currency, $cart->locale)], $basket->lines),
            'back' => $this->link('vissza'),
            'unsubscribe' => $this->link('leiratkozas'),
        ]);
    }

    private function link(string $what): string
    {
        $cart = Cart::query()->findOrFail($this->cartId);

        return url(app(PublicUrls::class)->to('/'.ShopPages::CART."/{$what}/{$this->token}", $cart->locale));
    }
}
