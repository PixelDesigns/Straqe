<?php

declare(strict_types=1);

namespace App\Content\Events;

use App\Content\Models\Entry;

/** A copy was made of an entry (M13.1): a module copies what it keeps beside it. */
final readonly class EntryDuplicated
{
    public function __construct(public Entry $source, public Entry $copy) {}
}
