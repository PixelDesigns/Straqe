<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Content\Views\Listing;
use Closure;

/**
 * A page that lists entries (FRONTEND.md 5.): the archive of a type
 * (/referenciak), the pages of a term (/kategoria/hirek) or the search.
 */
final readonly class ListPage
{
    /**
     * @param  string  $template  key of its list template: a type, or "taxonomy:{key}"
     * @param  list<string>  $types  the content types it lists
     * @param  Closure(int): string  $url  the address of a page of it, without what was asked of it
     * @param  Listing|null  $listing  what the visitor asked of it (the filter of the products)
     * @param  array<string, string>  $versions  its first page in every language it is in
     * @param  bool  $any  a search where one of the words is enough
     * @param  list<string>  $within  the content types a search was narrowed to
     */
    public function __construct(
        public string $template,
        public string $frameType,
        public string $title,
        public string $description,
        public array $types,
        public Closure $url,
        public int $page = 1,
        public ?string $termId = null,
        public ?string $search = null,
        public ?Listing $listing = null,
        public array $versions = [],
        public bool $any = false,
        public array $within = [],
    ) {}

    /** The address of a page of it as it is now, with what was asked. */
    public function address(int $number): string
    {
        $address = ($this->url)($number);

        return $this->listing === null ? $address : $this->listing->url($address);
    }

    public function isFiltered(): bool
    {
        return $this->listing !== null && $this->listing->query !== [];
    }
}
