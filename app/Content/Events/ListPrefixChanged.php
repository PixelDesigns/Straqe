<?php

declare(strict_types=1);

namespace App\Content\Events;

/**
 * A list got another address in a language (M13.3): "/en/blog" became
 * "/en/news". Everything below the old one leads to the new one; the
 * redirects are the public site's, so it is said this way.
 */
final readonly class ListPrefixChanged
{
    public function __construct(public string $from, public string $to) {}
}
