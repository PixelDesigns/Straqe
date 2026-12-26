<?php

declare(strict_types=1);

namespace App\Shop\Cart;

use App\Shop\Mail\CartReminderMail;
use App\Shop\Orders\Order;
use App\Shop\ShopSettings;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * One letter about a cart left at the checkout, a day later, only to who
 * asked for it there (M15.10). Its link brings the cart back.
 */
final readonly class Reminders
{
    public const int AFTER_HOURS = 24;

    /** An older cart is not reminded of. */
    public const int UNTIL_DAYS = 7;

    /** Letters in one run of the cron. */
    private const int BATCH = 20;

    public function __construct(private ShopSettings $shop, private CartService $carts) {}

    /** What the customer said at the checkout: the consent, with its time, or none. */
    public function ask(Cart $cart, bool $wants, string $email): void
    {
        $wants = $wants && $this->shop->reminds();
        $cart->forceFill([
            'remind_from' => $wants ? ($cart->remind_from ?? now()) : null,
            'email_hash' => $wants ? self::hash($email) : null,
        ])->save();
    }

    /** @return int letters sent */
    public function send(): int
    {
        if (! $this->shop->reminds()) {
            return 0;
        }

        $sent = 0;
        $carts = Cart::query()->whereNotNull('remind_from')->whereNull('reminded_at')->whereNull('order_id')
            ->where('updated_at', '<=', now()->subHours(self::AFTER_HOURS))->where('updated_at', '>=', now()->subDays(self::UNTIL_DAYS))
            ->orderBy('updated_at')->limit(self::BATCH)->get();

        foreach ($carts as $cart) {
            $email = $cart->checkout['email'] ?? null;
            $token = Str::random(40);
            $basket = $this->carts->basket($cart);
            // Never twice, even if the letter cannot go.
            $cart->forceFill(['reminded_at' => now(), 'remind_token_hash' => hash('sha256', $token)])->save();

            // Ordered meanwhile in another browser.
            $hasOrdered = is_string($email) && Order::query()->where('email', $email)->where('created_at', '>=', $cart->created_at)->exists();

            if (is_string($email) && ! $hasOrdered && $basket->lines !== []) {
                Mail::to($email)->locale($cart->locale)->queue(new CartReminderMail($cart->id, $token));
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * The link of the letter: the cart comes back to this browser.
     *
     * @return list<Cookie>|null null when it is not there any more
     */
    public function restore(string $token): ?array
    {
        $cart = $this->find($token);

        return $cart === null ? null : $this->carts->reopen($token);
    }

    /** No more letters, and the address goes. */
    public function unsubscribe(string $token): bool
    {
        $cart = $this->find($token);
        $cart?->forceFill(['remind_from' => null, 'email_hash' => null])->save();

        return $cart !== null;
    }

    public static function hash(string $email): string
    {
        // Keyed with the site's own secret: a list of addresses cannot be tried against it elsewhere.
        return hash_hmac('sha256', mb_strtolower(trim($email)), config()->string('app.key'));
    }

    private function find(string $token): ?Cart
    {
        return preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1
            ? Cart::query()->where('remind_token_hash', hash('sha256', $token))->whereNull('order_id')->first()
            : null;
    }
}
