<?php

declare(strict_types=1);

namespace App\Shop\Coupons;

use App\Shop\Cart\Line;

/** What a coupon takes off a basket: one line by VAT rate, or the shipping. */
final readonly class Discount
{
    /** @param list<Line> $lines of the kind "discount", the amounts positive */
    public function __construct(public Coupon $coupon, public array $lines, public bool $freeShipping) {}

    public function gross(): int
    {
        return array_sum(array_map(fn (Line $line): int => $line->gross, $this->lines));
    }
}
