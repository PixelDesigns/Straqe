<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use Closure;

/**
 * The entries a search engine or a language model may know about
 * (sitemap.xml, llms.txt): published, of a public type, without a password
 * or "noindex", the "not found" page left out, the home page at "/".
 */
final readonly class IndexableEntries
{
    public function __construct(private SchemaRepository $schema, private Locales $locales, private PublicUrls $urls) {}

    /** @return array<string, ContentType> */
    public function types(): array
    {
        return array_filter($this->schema->get()->types, fn (ContentType $type): bool => $type->public && $type->access === null);
    }

    /** @param Closure(Entry, string): void $each the entry and its public address, in every language of the site */
    public function each(Closure $each, ?string $type = null, ?int $limit = null, bool $withText = false): void
    {
        $count = 0;

        Entry::query()
            ->whereIn('type', $type === null ? array_keys($this->types()) : [$type])
            ->whereIn('locale', $this->locales->all())
            ->where('status', EntryStatus::Published)
            ->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->whereNull('password')
            ->whereNotNull('path')
            ->where('noindex', false)
            ->select(['id', 'type', 'locale', 'translation_group', 'title', 'path', 'seo', 'updated_at', ...($withText ? ['search_text'] : [])])
            ->orderBy('path')
            ->chunk(500, function ($entries) use ($each, $limit, &$count): bool {
                foreach ($entries as $entry) {
                    if ($this->urls->isPicked($entry, PageResolver::NOT_FOUND)) {
                        continue;
                    }

                    $url = (string) $this->urls->entry($entry);
                    $canonical = is_array($entry->seo) && is_string($entry->seo['canonical'] ?? null) ? trim($entry->seo['canonical']) : '';

                    // It says itself that the original is elsewhere.
                    if ($canonical !== '' && $canonical !== $url && $canonical !== rtrim(config()->string('app.url'), '/').$url) {
                        continue;
                    }

                    if ($limit !== null && $count >= $limit) {
                        return false;
                    }

                    $count++;
                    $each($entry, $url);
                }

                return true;
            });
    }
}
