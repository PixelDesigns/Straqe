<?php

declare(strict_types=1);

namespace App\Shop\Orders;

/** The state or the payment of an order changed (OrderService). */
final readonly class OrderChanged
{
    /** @param string $what "status" or "payment" */
    public function __construct(public Order $order, public string $what) {}
}
