<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Core\Money\Price;

/** A product as a customer may buy it: only its variants that are on and have a price. */
final readonly class Offer
{
    /**
     * @param  string  $productId  the same in every language: the pieces of a page find each other by it
     * @param  list<string>  $options  names, in the language drawn
     * @param  non-empty-list<OfferVariant>  $variants
     * @param  array<int, array{look: string, values: array<string, array{color: string|null, image: string|null}>}>  $looks  by the place of the option, for those that are not a plain list
     * @param  list<array{id: string, type: string, required: bool, label: string}>  $fields  what the customer gives, in the language drawn
     */
    public function __construct(
        public string $productId,
        public string $currency,
        public string $locale,
        public array $options,
        public array $variants,
        public array $fields = [],
        public array $looks = [],
    ) {}

    public function isAvailable(): bool
    {
        return array_any($this->variants, fn (OfferVariant $variant): bool => $variant->isAvailable());
    }

    public function lowest(): int
    {
        return min(array_map(fn (OfferVariant $variant): int => $variant->gross, $this->variants));
    }

    public function highest(): int
    {
        return max(array_map(fn (OfferVariant $variant): int => $variant->gross, $this->variants));
    }

    /** "9 990 Ft", or "8 990 Ft – 9 990 Ft". */
    public function price(): string
    {
        return $this->range(fn (OfferVariant $variant): int => $variant->gross);
    }

    public function netPrice(): string
    {
        return $this->range(fn (OfferVariant $variant): int => $variant->net);
    }

    public function format(int $amount): string
    {
        return Price::format($amount, $this->currency, $this->locale);
    }

    /** @param callable(OfferVariant): int $amount */
    private function range(callable $amount): string
    {
        $amounts = array_map($amount, $this->variants);
        $lowest = $this->format(min($amounts));
        $highest = $this->format(max($amounts));

        return $lowest === $highest ? $lowest : "{$lowest} – {$highest}";
    }
}
