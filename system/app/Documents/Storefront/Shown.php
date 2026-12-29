<?php

declare(strict_types=1);

namespace App\Documents\Storefront;

use App\Documents\CurrentFiles;
use App\Documents\Models\Document;
use App\Documents\Models\Release;

/** A document as a page shows it. */
final readonly class Shown
{
    /** @param list<Release> $releases with their files, the newest first */
    public function __construct(public Document $document, public CurrentFiles $current, public array $releases) {}
}
