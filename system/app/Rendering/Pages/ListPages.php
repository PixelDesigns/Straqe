<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Content\ListPrefixes;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Content\Schema\Taxonomy;
use App\Content\Views\TypeViews;
use App\Core\System\Value;

/**
 * Which list an address shows: "/referenciak" the archive of a type,
 * "/kategoria/hirek" the entries of a term, both with "/oldal/2" for the
 * next pages; "/kereses?q=…" the search.
 */
final readonly class ListPages
{
    public const string SEARCH = '/kereses';

    /** The part of an address before a page number: "/hirek/oldal/2". */
    public const string NUMBER = 'oldal';

    public function __construct(private SchemaRepository $schema, private Locales $locales, private PublicUrls $urls, private ListPrefixes $lists, private TypeViews $views) {}

    /** @return array{0: string, 1: int}|null the address without the page number, and the page */
    public static function split(string $path): ?array
    {
        if (preg_match('#^(.*?)/'.self::NUMBER.'/([1-9][0-9]{0,3})$#', $path, $match) === 1) {
            return [$match[1] === '' ? '/' : $match[1], (int) $match[2]];
        }

        return null;
    }

    /**
     * @param  string  $path  without the language prefix
     * @param  array<mixed>  $query  of the address: a module's list reads its filter from it
     */
    public function find(string $path, int $page = 1, array $query = []): ?ListPage
    {
        $schema = $this->schema->get();

        foreach ($schema->types as $type) {
            if ($this->isListed($type) && $type->urlPrefix !== '' && $this->lists->for($type) === $path) {
                return new ListPage($type->key, $type->key, $type->plural, '', [$type->key], $this->pages($path), $page, listing: $this->views->of($type->key)?->listing($query), versions: $this->versionsOf($type));
            }
        }

        foreach ($schema->taxonomies as $taxonomy) {
            $prefix = $this->lists->for($taxonomy);

            if (! $taxonomy->public || $prefix === '' || ! str_starts_with($path, $prefix.'/')) {
                continue;
            }

            $term = Term::query()->where('taxonomy', $taxonomy->key)->where('locale', $this->locales->current())
                ->where('slug', substr($path, strlen($prefix) + 1))->first();
            $types = array_values(array_map(fn (ContentType $type): string => $type->key, array_filter(
                $schema->types,
                fn (ContentType $type): bool => $this->isListed($type) && in_array($taxonomy->key, $type->taxonomies, true),
            )));

            if ($term !== null && $types !== []) {
                return new ListPage("taxonomy:{$taxonomy->key}", $types[0], $term->name, (string) $term->description, $types, $this->pages($path), $page, termId: $term->id, listing: $this->views->ofList($types)?->listing($query), versions: $this->versionsOfTerm($taxonomy, $term));
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $within  the content types to look in; none is all of them
     * @param  bool  $any  one of the words is enough
     */
    public function search(string $query, int $page, array $within = [], bool $any = false): ListPage
    {
        $types = array_values(array_map(fn (ContentType $type): string => $type->key, array_filter($this->schema->get()->types, $this->isListed(...))));
        // What does not exist (any more) is left out; with nothing left the whole site is searched.
        $within = array_values(array_intersect($types, $within));
        $asked = array_filter(['q' => $query, 'in' => implode(',', $within), 'any' => $any ? '1' : null]);
        $search = $this->urls->to(self::SEARCH);
        $address = fn (int $number): string => $search.'?'.http_build_query([...$asked, ...($number > 1 ? ['oldal' => $number] : [])]);

        $versions = [];

        foreach ($this->locales->all() as $locale) {
            $versions[$locale] = $this->urls->to(self::SEARCH, $locale).($query === '' ? '' : '?'.http_build_query($asked));
        }

        // Nothing asked, nothing found: an empty search lists nothing.
        return new ListPage('search', 'page', $query === '' ? (string) __('public.search_title') : (string) __('public.search_results', ['query' => $query]), '', $query === '' ? [] : ($within === [] ? $types : $within), $address, $page, search: $query === '' ? null : $query, versions: $versions, any: $any, within: $within);
    }

    /** @return array<string, string> the languages that have something in the list */
    private function versionsOf(ContentType $type): array
    {
        if (! $this->locales->isMultilingual()) {
            return [];
        }

        $versions = [];
        $filled = Entry::query()->where('type', $type->key)->where('status', EntryStatus::Published)->distinct()->pluck('locale')->all();

        foreach (array_intersect($this->locales->all(), [...Value::strings($filled), $this->locales->current()]) as $locale) {
            $versions[$locale] = $this->urls->archive($type, $locale);
        }

        return array_filter($versions);
    }

    /** @return array<string, string> */
    private function versionsOfTerm(Taxonomy $taxonomy, Term $term): array
    {
        if (! $this->locales->isMultilingual()) {
            return [];
        }

        $versions = [];

        foreach (Term::query()->where('translation_group', $term->translation_group)->whereIn('locale', $this->locales->all())->get() as $version) {
            $versions[$version->locale] = $this->urls->term($taxonomy, $version->slug, $version->locale);
        }

        return array_filter($versions);
    }

    private function isListed(ContentType $type): bool
    {
        return $type->public && $type->access === null;
    }

    /** @return \Closure(int): string the public address of a page of the list, in the language drawn */
    private function pages(string $base): \Closure
    {
        $base = $this->urls->to($base);

        return fn (int $number): string => $number === 1 ? $base : "{$base}/oldal/{$number}";
    }
}
