<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Content\Views\Listing;
use Closure;

/**
 * What the page itself lists, for list elements set to "this page's
 * entries": an archive (a type), a term, or search results, with the page
 * number and the address of each page.
 */
final readonly class ListContext
{
    /**
     * @param  list<string>  $types  content types to list (one for an archive, all public for a search)
     * @param  Closure(int): string  $url  the address of a page of the list
     * @param  Listing|null  $listing  what the visitor asked of it (a filter)
     * @param  array<string, string>  $versions  its first page in every language it is in
     * @param  bool  $any  a search where one of the words is enough
     */
    public function __construct(
        public array $types,
        public Closure $url,
        public int $page = 1,
        public ?string $termId = null,
        public ?string $search = null,
        public ?Listing $listing = null,
        public array $versions = [],
        public bool $any = false,
    ) {}
}
