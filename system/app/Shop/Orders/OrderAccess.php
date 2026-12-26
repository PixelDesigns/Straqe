<?php

declare(strict_types=1);

namespace App\Shop\Orders;

use App\Shop\Customers\Customer;
use Illuminate\Http\Request;

/**
 * How long the secret link of an order opens everything (audit 2026-12,
 * D-132): for a while after the order it is the customer's way to pay, to
 * download and to withdraw; later a forwarded or leaked letter should not
 * show a name, an address and the invoices for ever. Then the page shows
 * the state only, and the rest opens for the customer's own account, or
 * with a key sent to the order's e-mail address, good for a day.
 */
final class OrderAccess
{
    /** The days the link alone is enough. */
    public const int DAYS = 90;

    /** The hours a key sent by e-mail is good for. */
    public const int KEY_HOURS = 24;

    /** The name of the key in the address. */
    public const string PARAM = 'kulcs';

    public function isOpen(Order $order, Request $request, ?Customer $customer): bool
    {
        if ($order->created_at->gte(now()->subDays(self::DAYS))) {
            return true;
        }

        if ($customer !== null && $order->customer_id !== null && $order->customer_id === $customer->id) {
            return true;
        }

        return $this->isValid($order, $request->query(self::PARAM));
    }

    /** The key for now: when it runs out, and a signature only this site can make. */
    public function key(Order $order): string
    {
        $until = now()->addHours(self::KEY_HOURS)->getTimestamp();

        return $until.'.'.$this->sign($order, $until);
    }

    /** The key in the address, if there is a good one: links of the page carry it on. */
    public function carried(Order $order, Request $request): ?string
    {
        $key = $request->query(self::PARAM);

        return is_string($key) && $this->isValid($order, $key) ? $key : null;
    }

    private function isValid(Order $order, mixed $key): bool
    {
        if (! is_string($key) || preg_match('/^(\d{10})\.([a-f0-9]{64})$/', $key, $match) !== 1) {
            return false;
        }

        return (int) $match[1] >= now()->getTimestamp() && hash_equals($this->sign($order, (int) $match[1]), $match[2]);
    }

    /** With the order's own secret in it: a new secret (anonymising) ends every key. */
    private function sign(Order $order, int $until): string
    {
        return hash_hmac('sha256', "{$order->id}|{$order->token}|{$until}", config()->string('app.key'));
    }
}
