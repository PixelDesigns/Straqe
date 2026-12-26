<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Core\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which entry an address shows to a visitor: published (and its time has
 * come), of a public type that is switched on, in the language of the
 * address. The home page is the page picked in the content settings, or
 * its translation.
 */
final readonly class PageResolver
{
    public const string HOME = 'content.home';

    public const string NOT_FOUND = 'content.not_found';

    public function __construct(private SchemaRepository $schema, private Settings $settings, private Locales $locales, private PublicUrls $urls) {}

    /**
     * @param  string  $path  without the language prefix (PublicUrls::split)
     * @return array{Entry, ContentType}|null
     */
    public function find(string $path): ?array
    {
        $path = '/'.trim($path, '/');

        if ($path === '/') {
            return $this->picked(self::HOME);
        }

        $entry = $this->visible()->where('path', $path)->first();

        return $entry === null ? null : $this->withType($entry);
    }

    /** @return array{Entry, ContentType}|null the page picked for "not found" */
    public function notFound(): ?array
    {
        return $this->picked(self::NOT_FOUND);
    }

    /** The home page's own address leads to the root of its language. */
    public function isHome(Entry $entry): bool
    {
        return $this->urls->isPicked($entry, self::HOME);
    }

    /** @return array{Entry, ContentType}|null the picked page, or its translation in the language drawn */
    private function picked(string $setting): ?array
    {
        $id = $this->settings->string($setting);
        $group = $id === '' ? null : Entry::query()->whereKey($id)->value('translation_group');
        $entry = is_string($group) ? $this->visible()->where('translation_group', $group)->first() : null;

        return $entry === null ? null : $this->withType($entry);
    }

    /** @return Builder<Entry> */
    private function visible(): Builder
    {
        return Entry::query()
            ->where('locale', $this->locales->current())
            ->where('status', EntryStatus::Published)
            ->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /** @return array{Entry, ContentType}|null */
    private function withType(Entry $entry): ?array
    {
        $type = $this->schema->get()->type($entry->type);

        return $type === null || ! $type->public ? null : [$entry, $type];
    }
}
