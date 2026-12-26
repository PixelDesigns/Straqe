<?php

declare(strict_types=1);

namespace App\Content\Views;

use App\Content\Models\Entry;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/** What a visitor asked of a list in its address: which entries, in which order (TypeView::listing). */
final readonly class Listing
{
    /**
     * @param  array<string, mixed>  $query  the part of the address it was read from, cleaned; empty when nothing was asked
     * @param  Closure(Builder<Entry>): void  $narrow
     * @param  (Closure(Builder<Entry>): void)|null  $order  null for the list's own order
     */
    public function __construct(public array $query, public Closure $narrow, public ?Closure $order = null) {}

    /** The address of a page of the list, with what was asked. */
    public function url(string $address): string
    {
        return $this->query === [] ? $address : $address.'?'.http_build_query($this->query);
    }
}
