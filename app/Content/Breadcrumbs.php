<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\ContentType;

/**
 * The way from the home page to an entry: the archive of its type, the
 * pages above it, then the entry. One list for what the visitor sees (the
 * breadcrumbs element) and what a search engine is told (SeoHead), so the
 * two cannot differ.
 */
final readonly class Breadcrumbs
{
    /** No tree of pages is deeper in practice; a loop in the data stops here. */
    private const int MAX_PARENTS = 10;

    public function __construct(private PublicUrls $urls) {}

    /** @return list<array{name: string, url: string}> after the home page, the entry last; addresses without the domain */
    public function of(Entry $entry, ContentType $type): array
    {
        $items = [];
        $archive = $this->urls->archive($type, $entry->locale);

        if ($archive !== null) {
            $items[] = ['name' => $type->plural, 'url' => $archive];
        }

        $parents = [];

        for ($parent = $entry->parent; $parent !== null && count($parents) < self::MAX_PARENTS; $parent = $parent->parent) {
            // A draft above it is nobody's business.
            if ($parent->status !== EntryStatus::Published || ($parent->password ?? '') !== '') {
                continue;
            }

            array_unshift($parents, ['name' => $parent->title, 'url' => (string) $this->urls->entry($parent)]);
        }

        return [...$items, ...$parents, ['name' => $entry->title, 'url' => (string) $this->urls->entry($entry)]];
    }
}
