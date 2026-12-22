<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

final readonly class OfferVariant
{
    /**
     * @param  list<string>  $values  names of the chosen values, in the order of the options
     * @param  int|null  $stock  null when the stock is not kept
     */
    public function __construct(
        public string $id,
        public array $values,
        public ?string $sku,
        public int $net,
        public int $gross,
        public ?int $stock,
        public ?string $media,
        /** On sale: the lowest gross price of the 30 days before it, when it was more. */
        public ?int $was = null,
    ) {}

    public function isAvailable(): bool
    {
        return $this->stock === null || $this->stock > 0;
    }

    public function name(): string
    {
        return implode(' / ', $this->values);
    }
}
