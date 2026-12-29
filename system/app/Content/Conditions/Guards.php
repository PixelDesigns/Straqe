<?php

declare(strict_types=1);

namespace App\Content\Conditions;

use App\Content\Models\Entry;
use Closure;

/**
 * The entries a module keeps for some of the visitors by rules of its own
 * (a document only for customers). Closed ones are "gated": in no public
 * list, search, map or feed, and their page is drawn for each visitor.
 */
final class Guards
{
    /** @var array<string, array{Closure(Entry): bool, Closure(Entry, Visitor): bool}> */
    private array $guards = [];

    /**
     * @param  Closure(Entry): bool  $closes  is it only for some
     * @param  Closure(Entry, Visitor): bool  $admits  is this visitor one of them; asked only of a closed one
     */
    public function add(string $type, Closure $closes, Closure $admits): void
    {
        $this->guards[$type] = [$closes, $admits];
    }

    public function closes(Entry $entry): bool
    {
        return isset($this->guards[$entry->type]) && $this->guards[$entry->type][0]($entry);
    }

    public function admits(Entry $entry, Visitor $visitor): bool
    {
        return ! $this->closes($entry) || $this->guards[$entry->type][1]($entry, $visitor);
    }
}
