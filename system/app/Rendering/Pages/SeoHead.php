<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Content\Breadcrumbs;
use App\Content\Entries\SeoData;
use App\Content\Fields\ReferenceField;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Views\TypeViews;
use App\Core\Settings\Settings;
use App\Core\Social\SocialProfiles;
use App\Media\Library\MediaPresenter;
use App\Media\Models\Media;
use Illuminate\Support\Facades\Route;

/**
 * What a page tells search engines and shares (FRONTEND.md 6.): title,
 * description, robots, canonical address, Open Graph, Twitter and
 * schema.org. The entry's SEO panel first, then its own content, then the
 * site's defaults (Settings → SEO).
 */
final readonly class SeoHead
{
    private const int DESCRIPTION = 160;

    /** The Open Graph locale of each language of the site. */
    private const array REGIONS = [
        'hu' => 'hu_HU', 'en' => 'en_US', 'de' => 'de_DE', 'sk' => 'sk_SK', 'ro' => 'ro_RO', 'hr' => 'hr_HR', 'sr' => 'sr_RS',
        'sl' => 'sl_SI', 'uk' => 'uk_UA', 'cs' => 'cs_CZ', 'pl' => 'pl_PL', 'it' => 'it_IT', 'fr' => 'fr_FR', 'es' => 'es_ES',
    ];

    public function __construct(
        private Settings $settings,
        private MediaPresenter $presenter,
        private PageResolver $pages,
        private Locales $locales,
        private PublicUrls $urls,
        private TypeViews $views,
    ) {}

    /** @param int $number which page of the lists on it ("/oldal/2") */
    public function forEntry(Entry $entry, ContentType $type, int $number = 1): PageHead
    {
        $seo = is_array($entry->seo) ? $entry->seo : [];
        $isHome = $this->pages->isHome($entry);
        $path = (string) $this->urls->entry($entry);
        $description = self::text($seo['description'] ?? null) ?: self::cut((string) $entry->search_text) ?: $this->settings->string('seo.description');
        $image = $this->image(self::text($seo['image'] ?? null) ?: $this->firstImage($entry, $type) ?: $this->settings->string('seo.image'));
        // Posts and the like are articles; pages (in a tree) are not, even with an author.
        $article = $type->supports('author') && ! $type->hierarchical;
        $url = $this->absolute($path);
        // Only for some of those signed in: nothing for a search engine.
        $robots = SeoData::robots($seo, ($seo['noindex'] ?? false) === true || $entry->gated || $this->hidden());
        $graph = [
            ...$this->site(),
            [
                '@type' => self::text($seo['schema'] ?? null) ?: ($article ? 'Article' : 'WebPage'),
                '@id' => $url.'#page',
                'url' => $url,
                ...($article ? ['headline' => $entry->title] : ['name' => $entry->title]),
                'description' => $description,
                'isPartOf' => ['@id' => $this->absolute('/').'#website'],
                ...($image === null ? [] : ['image' => $image['url']]),
                ...($entry->published_at === null ? [] : ['datePublished' => $entry->published_at->toAtomString()]),
                'dateModified' => $entry->updated_at->toAtomString(),
                ...($article && $entry->author !== null ? ['author' => ['@type' => 'Person', 'name' => $entry->author->name]] : []),
                ...($article ? ['publisher' => ['@id' => $this->absolute('/').'#organization']] : []),
            ],
            ...($isHome ? [] : [$this->breadcrumbs($entry, $type, $url)]),
        ];
        // A product with its price, from its module.
        $own = $this->views->of($type->key)?->schema($entry, $url, fn (string $address): string => str_starts_with($address, 'http') ? $address : $this->absolute($address));
        $graph = $own === null ? $graph : [...$graph, $own];

        // A later page of its lists is a page of its own, like those of an archive.
        if ($number > 1) {
            return new PageHead(
                title: $this->withSiteName("{$entry->title} ({$number}.)", false),
                description: $description,
                canonical: $this->absolute(rtrim($path, '/').'/'.ListPages::NUMBER.'/'.$number),
                robots: $robots,
                type: 'website',
                image: $image,
                schema: $this->site(),
                feed: $this->feed(),
                locale: $this->locale(),
                siteName: $this->settings->string('site.name'),
            );
        }

        return new PageHead(
            title: self::text($seo['title'] ?? null) ?: $this->withSiteName($entry->title, $isHome),
            description: $description,
            canonical: self::text($seo['canonical'] ?? null) ?: $url,
            robots: $robots,
            type: $article ? 'article' : 'website',
            image: $image,
            schema: $graph,
            feed: $this->feed(),
            locale: $this->locale(),
            siteName: $this->settings->string('site.name'),
            alternates: $this->alternates($entry),
            socialTitle: self::text($seo['social_title'] ?? null),
            socialDescription: self::text($seo['social_description'] ?? null),
            smallCard: ($seo['card'] ?? null) === 'summary',
        );
    }

    /**
     * hreflang (D-091): every published translation, and x-default for the
     * site's own language; nothing on a one-language site.
     *
     * @param  array<string, string>  $lists  the addresses of a list, by language
     * @return list<array{hreflang: string, url: string}>
     */
    private function alternates(?Entry $entry, array $lists = []): array
    {
        if (! $this->locales->isMultilingual() || $entry?->noindex === true || $entry?->gated === true) {
            return [];
        }

        $found = array_values(array_filter($this->urls->alternates($entry, $lists), fn (array $alternate): bool => $alternate['indexed']));

        if (count($found) < 2) {
            return [];
        }

        $links = array_map(fn (array $alternate): array => ['hreflang' => $alternate['locale'], 'url' => $this->absolute($alternate['url'])], $found);
        $default = array_values(array_filter($found, fn (array $alternate): bool => $alternate['locale'] === $this->locales->default()));

        return $default === [] ? $links : [['hreflang' => 'x-default', 'url' => $this->absolute($default[0]['url'])], ...$links];
    }

    public function forList(ListPage $list): PageHead
    {
        $url = $this->absolute(($list->url)($list->page));

        return new PageHead(
            title: $this->withSiteName($list->page > 1 ? "{$list->title} ({$list->page}.)" : $list->title, false),
            description: $list->description !== '' ? self::cut($list->description) : $this->settings->string('seo.description'),
            canonical: $url,
            // Every filter of a list is the same list to a search engine.
            robots: $list->search !== null || $list->template === 'search' || $list->isFiltered() || $this->hidden() ? ['noindex'] : [],
            type: 'website',
            image: $this->image($this->settings->string('seo.image')),
            schema: [...$this->site(), ['@type' => 'CollectionPage', '@id' => $url.'#page', 'url' => $url, 'name' => $list->title, 'isPartOf' => ['@id' => $this->absolute('/').'#website']]],
            feed: $this->feed(),
            locale: $this->locale(),
            siteName: $this->settings->string('site.name'),
            // Its later pages have no pair in another language.
            alternates: $list->page > 1 || $list->search !== null || $list->isFiltered() ? [] : $this->alternates(null, $list->versions),
        );
    }

    /** A page of a module (the cart): the visitor's own, so nothing for a search engine. */
    public function forModule(string $title): PageHead
    {
        return new PageHead(
            title: $this->withSiteName($title, false),
            description: '',
            canonical: null,
            robots: ['noindex'],
            type: 'website',
            image: null,
            schema: [],
            feed: null,
            locale: $this->locale(),
            siteName: $this->settings->string('site.name'),
        );
    }

    public function hidden(): bool
    {
        return $this->settings->get('seo.hidden') === true;
    }

    public function absolute(string $path): string
    {
        return rtrim(config()->string('app.url'), '/').($path === '/' ? '/' : $path);
    }

    /** @return list<array<string, mixed>> the site and its owner, on every page */
    private function site(): array
    {
        $name = $this->settings->string('site.name');
        $home = $this->absolute('/');
        $logo = $this->image($this->settings->string('seo.logo'));
        $sameAs = app(SocialProfiles::class)->urls();

        return [
            [
                '@type' => 'WebSite',
                '@id' => $home.'#website',
                'url' => $home,
                'name' => $name,
                'publisher' => ['@id' => $home.'#organization'],
                'potentialAction' => ['@type' => 'SearchAction', 'target' => $this->absolute(ListPages::SEARCH).'?q={search_term_string}', 'query-input' => 'required name=search_term_string'],
            ],
            ['@type' => 'Organization', '@id' => $home.'#organization', 'name' => $name, 'url' => $home, ...($logo === null ? [] : ['logo' => $logo['url']]), ...($sameAs === [] ? [] : ['sameAs' => $sameAs])],
        ];
    }

    /** @return array<string, mixed> home, the type's archive, the parents, the entry */
    private function breadcrumbs(Entry $entry, ContentType $type, string $url): array
    {
        // The same way the breadcrumbs element shows (Content\Breadcrumbs), with whole addresses.
        $above = array_slice(app(Breadcrumbs::class)->of($entry, $type), 0, -1);
        $items = [
            ['name' => $this->settings->string('site.name'), 'url' => $this->absolute($this->urls->to('/'))],
            ...array_map(fn (array $item): array => ['name' => $item['name'], 'url' => $this->absolute($item['url'])], $above),
            // The page itself under the address it was asked for.
            ['name' => $entry->title, 'url' => $url],
        ];

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $item, int $index): array => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $item['name'], 'item' => $item['url']], $items, array_keys($items)),
        ];
    }

    /** @return array{url: string, width: int|null, height: int|null, alt: string}|null */
    private function image(string $id): ?array
    {
        $media = $id === '' ? null : Media::query()->find($id);

        if (! $media instanceof Media || ! str_starts_with($media->mime, 'image/')) {
            return null;
        }

        $url = $this->presenter->url($media);

        return [
            'url' => str_starts_with($url, 'http') ? $url : $this->absolute($url),
            'width' => $media->width,
            'height' => $media->height,
            'alt' => $media->text('alt', $this->locales->current()) ?: $media->text('alt', $this->locales->default()),
        ];
    }

    /** The first picture of the entry's image fields: a page with a photo shares it. */
    private function firstImage(Entry $entry, ContentType $type): string
    {
        foreach ($type->fields as $field) {
            if ($field->type === 'media') {
                $id = ReferenceField::ids($entry->fields[$field->key] ?? null)[0] ?? null;

                if ($id !== null && $this->image($id) !== null) {
                    return $id;
                }
            }
        }

        return '';
    }

    private function withSiteName(string $title, bool $isHome): string
    {
        $site = $this->settings->string('site.name');

        return $site === '' || $site === $title ? $title : ($isHome ? "{$site} – {$title}" : "{$title} – {$site}");
    }

    /** The blog's feed in the language drawn (the Blog module adds one for each language). */
    private function feed(): ?string
    {
        $locale = $this->locales->current();

        return match (true) {
            $locale !== $this->locales->default() && Route::has('blog.feed.localized') => route('blog.feed.localized', ['locale' => $locale], false),
            Route::has('blog.feed') => route('blog.feed', [], false),
            default => null,
        };
    }

    private function locale(): string
    {
        $locale = $this->locales->current();

        return self::REGIONS[$locale] ?? $locale.'_'.strtoupper($locale);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    /** Text for a description: cut at a word, at most 160 characters. */
    private static function cut(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (mb_strlen($text) <= self::DESCRIPTION) {
            return $text;
        }

        $cut = mb_substr($text, 0, self::DESCRIPTION - 1);
        $space = mb_strrpos($cut, ' ');

        return rtrim(mb_substr($cut, 0, $space === false ? self::DESCRIPTION - 1 : $space), ' ,.;:–-').'…';
    }
}
