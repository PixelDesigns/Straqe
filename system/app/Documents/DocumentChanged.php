<?php

declare(strict_types=1);

namespace App\Documents;

use App\Documents\Models\Document;

/** A document serves something else than before, or to somebody else. */
final readonly class DocumentChanged
{
    /** @param 'release'|'current'|'settings' $what "release": a new one was published */
    public function __construct(public Document $document, public string $what) {}
}
