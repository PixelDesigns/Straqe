<?php

declare(strict_types=1);

namespace App\Shop\Orders;

/** A new order, in its own transaction still: what a listener writes is there with it, or neither is. */
final readonly class OrderPlaced
{
    public function __construct(public Order $order) {}
}
