<?php

declare(strict_types=1);

namespace App\Shop\Cart;

/** What is in a cart now, with today's prices and stock. */
final readonly class Basket
{
    /**
     * @param  list<Line>  $lines
     * @param  list<string>  $notes  what had to change since it was put in, for the visitor
     * @param  bool  $digital  nothing but downloads
     */
    public function __construct(public array $lines, public array $notes, public bool $needsShipping, public bool $digital = false) {}

    /** How the shipping and the fee are taxed: like what they come with. */
    public function kind(): string
    {
        return $this->needsShipping ? 'physical' : ($this->digital ? 'download' : 'service');
    }

    /** Something to download: its withdrawal needs the customer's consent first. */
    public function hasDownloads(): bool
    {
        return array_any($this->lines, fn (Line $line): bool => $line->productKind === 'download');
    }

    public function gross(): int
    {
        return array_sum(array_map(fn (Line $line): int => $line->gross, $this->lines));
    }

    /** In grams; an item without a weight counts as nothing. */
    public function weight(): int
    {
        return array_sum(array_map(fn (Line $line): int => $line->weight * $line->quantity, $this->lines));
    }

    public function count(): int
    {
        return array_sum(array_map(fn (Line $line): int => $line->quantity, $this->lines));
    }
}
