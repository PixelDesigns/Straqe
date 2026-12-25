<?php

declare(strict_types=1);

namespace App\Shop\Cart;

use App\Core\Money\Price;

/** Something to pay for: an item, the shipping or the fee of the payment. */
final readonly class Line
{
    public int $gross;

    public int $net;

    public function __construct(
        public string $kind,
        public string $name,
        public int $quantity,
        public int $unitNet,
        public int $unitGross,
        public int $rate,
        public string $vat,
        public string $variant = '',
        public ?string $variantId = null,
        public ?string $sku = null,
        public ?string $url = null,
        public ?string $media = null,
        /** The most that can be had of it; null when the stock is not kept. */
        public ?int $most = null,
        /** Made to order or the like: there is no right to withdraw. */
        public bool $noWithdrawal = false,
        /** physical, service or download */
        public string $productKind = 'physical',
        /** The cart item, for changing its quantity. */
        public ?string $key = null,
        /** @var list<array{id: string, type: string, label: string, value: string, upload?: string}> what the customer gave for it */
        public array $custom = [],
        /** The product's entry, for the coupons of a category. */
        public ?string $entry = null,
        /** At a sale price: some coupons do not take from it. */
        public bool $onSale = false,
        /** Of one, in grams. */
        public int $weight = 0,
    ) {
        $this->gross = $unitGross * $quantity;
        // From what is paid, so that net and VAT always add up to it.
        $this->net = Price::net($this->gross, $rate);
    }

    /** A discount is taken off: the amounts are kept positive, the sign is here. */
    public function sign(): int
    {
        return $this->kind === 'discount' ? -1 : 1;
    }
}
