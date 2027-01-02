<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\ContentType;
use App\Content\Schema\Taxonomy;
use App\Core\Settings\Settings;
use Illuminate\Database\Eloquent\Collection;

/**
 * The public addresses (D-090): the default language without a prefix
 * ("/rolunk"), every other one with its code ("/en/about-us"). The stored
 * path never has the prefix; everything that shows an address asks here.
 */
final class PublicUrls
{
    /** @var array<string, string|null> the translation group of a picked page, by setting */
    private array $groups = [];

    public function __construct(private readonly Locales $locales, private readonly Settings $settings, private readonly ListPrefixes $lists) {}

    /** The list of a type in a language, with its own address part there (M13.3): "/en/news"; null without a list. */
    public function archive(ContentType $type, ?string $locale = null): ?string
    {
        $prefix = $this->lists->for($type, $locale);

        return $prefix === '' ? null : $this->to($prefix, $locale);
    }

    /** The page of a term: "/kategoria/hirek", "/en/category/news". */
    public function term(Taxonomy $taxonomy, string $slug, string $locale): ?string
    {
        $prefix = $this->lists->for($taxonomy, $locale);

        return $prefix === '' ? null : $this->to($prefix.'/'.$slug, $locale);
    }

    public function prefix(?string $locale = null): string
    {
        $locale ??= $this->locales->current();

        return $locale === $this->locales->default() || ! $this->locales->has($locale) ? '' : '/'.$locale;
    }

    /** A path of the site in a language: "/blog" → "/en/blog", "/" → "/en". */
    public function to(string $path, ?string $locale = null): string
    {
        $prefix = $this->prefix($locale);
        $path = '/'.ltrim($path, '/');

        return $prefix === '' ? $path : ($path === '/' ? $prefix : $prefix.$path);
    }

    /**
     * The language of an address and the rest of it: "en/about-us" →
     * ["en", "/about-us"]. Without a known prefix it is the default language.
     *
     * @return array{0: string, 1: string}
     */
    public function split(string $path): array
    {
        $path = '/'.trim($path, '/');
        $first = explode('/', ltrim($path, '/'))[0];

        if ($first !== '' && $first !== $this->locales->default() && $this->locales->has($first)) {
            return [$first, '/'.ltrim(substr($path, strlen($first) + 1), '/')];
        }

        return [$this->locales->default(), $path];
    }

    /** Where an entry is seen: the home page (in any language) at the root of its language. */
    public function entry(Entry $entry): ?string
    {
        if ($this->isPicked($entry, 'content.home')) {
            return $this->to('/', $entry->locale);
        }

        return $entry->path === null ? null : $this->to($entry->path, $entry->locale);
    }

    /** The page picked in a setting (the privacy notice) for a link: in the language drawn, or else in the site's own; never a draft. */
    public function page(string $setting): ?string
    {
        $id = $this->settings->string($setting);
        $group = $id === '' ? null : Entry::query()->whereKey($id)->value('translation_group');
        $page = is_string($group) ? Entry::query()->where('translation_group', $group)
            ->whereIn('locale', array_unique([$this->locales->current(), $this->locales->default()]))
            ->where('status', EntryStatus::Published)
            ->orderByRaw('locale = ? desc', [$this->locales->current()])->first() : null;

        return $page === null ? null : $this->entry($page);
    }

    /** Whether the entry is the page picked in a setting (home, not found), or one of its translations. */
    public function isPicked(Entry $entry, string $setting): bool
    {
        $id = $this->settings->string($setting);

        if ($id === '') {
            return false;
        }

        if (! array_key_exists($setting, $this->groups)) {
            $group = Entry::query()->whereKey($id)->value('translation_group');
            $this->groups[$setting] = is_string($group) ? $group : null;
        }

        return $entry->id === $id || ($this->groups[$setting] !== null && $entry->translation_group === $this->groups[$setting]);
    }

    /**
     * The same content in every language of the site, for the language
     * switcher and hreflang: the published translation, or else that
     * language's home page.
     *
     * @param  array<string, string>  $lists  the addresses of a list in the languages it is in
     * @return list<array{locale: string, url: string, translated: bool, indexed: bool}>
     */
    public function alternates(?Entry $entry, array $lists = []): array
    {
        $versions = $entry === null ? new Collection : Entry::query()
            ->where('translation_group', $entry->translation_group)
            ->where('status', EntryStatus::Published)
            ->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->open()
            ->get(['id', 'locale', 'path', 'translation_group', 'noindex'])
            ->keyBy('locale');

        return array_map(function (string $locale) use ($versions, $lists): array {
            $version = $versions->get($locale);
            $url = $version === null ? ($lists[$locale] ?? null) : $this->entry($version);

            return ['locale' => $locale, 'url' => $url ?? $this->to('/', $locale), 'translated' => $url !== null, 'indexed' => $url !== null && $version?->noindex !== true];
        }, $this->locales->all());
    }
}
