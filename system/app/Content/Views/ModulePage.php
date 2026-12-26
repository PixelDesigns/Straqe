<?php

declare(strict_types=1);

namespace App\Content\Views;

use Symfony\Component\HttpFoundation\Cookie;

/** A page a module draws itself (the cart); it gets the header and the footer of the site. Never stored, never indexed. */
final readonly class ModulePage
{
    /**
     * @param  string  $html  already escaped
     * @param  list<Cookie>  $cookies
     * @param  bool  $private  its address or content is the visitor's own: no measuring codes on it
     * @param  string|null  $embed  "kind:id" of the embed that shows it in a builder template ("shop-page:cart"); null: no template
     */
    public function __construct(
        public string $title,
        public string $html,
        public int $status = 200,
        public array $cookies = [],
        public bool $private = false,
        public ?string $embed = null,
    ) {}
}
