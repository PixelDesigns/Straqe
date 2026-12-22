<?php

declare(strict_types=1);

namespace App\Shop\Checkout;

use App\Shop\Cart\Basket;
use App\Shop\Cart\Line;
use App\Shop\Coupons\Discount;
use App\Shop\Tax\Taxation;

/** Everything the customer pays for, added up. */
final readonly class Quote
{
    /** @param string|null $couponProblem why the coupon of the cart cannot be used (any more) */
    public function __construct(public Basket $basket, public ?Method $shipping, public Method $payment, public Taxation $tax, public ?Discount $discount = null, public ?string $couponProblem = null) {}

    /** @return list<Line> the items, then what costs something beside them */
    public function lines(): array
    {
        return [...$this->basket->lines, ...($this->discount === null ? [] : $this->discount->lines), ...($this->shipping === null ? [] : [$this->shipping->line]), ...($this->payment->line->gross === 0 ? [] : [$this->payment->line])];
    }

    /** Why this VAT is in it: of the goods if there are any. */
    public function taxMode(): string
    {
        return $this->tax->mode($this->basket->kind());
    }

    public function gross(): int
    {
        return array_sum(array_map(fn (Line $line): int => $line->sign() * $line->gross, $this->lines()));
    }

    public function net(): int
    {
        return array_sum(array_map(fn (Line $line): int => $line->sign() * $line->net, $this->lines()));
    }
}
