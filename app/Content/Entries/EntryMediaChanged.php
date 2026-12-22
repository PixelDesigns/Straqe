<?php

declare(strict_types=1);

namespace App\Content\Entries;

/** Sent whenever an entry is stored: which files its fields point to now. */
final readonly class EntryMediaChanged
{
    /** @param array<string, list<string>> $media ids by field key, e.g. "gallery.image" */
    public function __construct(public string $entryId, public array $media) {}
}
