<?php

declare(strict_types=1);

namespace App\Content\Events;

/**
 * An entry reached its expiry date and went back to draft (M13.1). With a
 * target its old address leads there; the redirects are the public site's
 * (Rendering), so it is said this way.
 */
final readonly class EntryExpired
{
    public function __construct(public string $path, public string $target) {}
}
