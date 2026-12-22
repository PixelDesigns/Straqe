<?php

declare(strict_types=1);

namespace App\Content\Replace;

use App\Content\Models\Entry;
use Closure;

/**
 * The parts of an entry that hold words (M13.2): the title, the fields and
 * the SEO data here, the builder content from its module. A part walks its
 * words: it calls the visitor with where each one is, the text and whether
 * it is HTML, and keeps what the visitor gives back.
 *
 * The visitor: fn (array{part: string, label?: string, element?: string, setting?: string} $where, string $text, bool $html): string
 */
final class ReplaceTargets
{
    /** @var array<string, Closure(Entry, Closure): void> */
    private array $parts = [];

    /** @param  Closure(Entry, Closure): void  $walker */
    public function add(string $part, Closure $walker): void
    {
        $this->parts[$part] = $walker;
    }

    /** @return list<string> */
    public function parts(): array
    {
        return array_keys($this->parts);
    }

    /** @param  list<string>  $parts */
    public function walk(Entry $entry, array $parts, Closure $visit): void
    {
        foreach ($this->parts as $part => $walker) {
            if (in_array($part, $parts, true)) {
                $walker($entry, $visit);
            }
        }
    }
}
