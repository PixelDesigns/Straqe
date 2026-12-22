<?php

declare(strict_types=1);

namespace App\Rendering\Http\Controllers;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Rendering\Pages\IndexableEntries;
use App\Rendering\Pages\SeoHead;
use Carbon\CarbonInterface;
use Illuminate\Http\Response;

/**
 * /sitemap.xml (FRONTEND.md 6.): every page a search engine may list: the
 * published entries without "noindex", the archives and the term pages.
 * Nothing while the site is hidden from search engines.
 */
final readonly class SitemapController
{
    public function __invoke(SchemaRepository $schema, IndexableEntries $indexable, SeoHead $seo, Locales $locales, PublicUrls $public): Response
    {
        abort_if($seo->hidden(), 404);

        $types = $indexable->types();
        /** @var list<array{0: string, 1: mixed, 2: string|null}> $urls  address, modified, translation group */
        $urls = [];
        $latest = [];
        /** @var array<string, array<string, string>> $groups  the translations of each group: language → address */
        $groups = [];

        $indexable->each(function (Entry $entry, string $path) use (&$urls, &$latest, &$groups, $seo): void {
            $urls[] = [$seo->absolute($path), $entry->updated_at, $entry->translation_group];
            $groups[$entry->translation_group][$entry->locale] = $seo->absolute($path);
            $key = "{$entry->type}|{$entry->locale}";
            $latest[$key] = max($latest[$key] ?? $entry->updated_at, $entry->updated_at);
        });

        foreach ($types as $type) {
            foreach ($locales->all() as $locale) {
                $archive = $public->archive($type, $locale);

                if ($archive !== null && isset($latest["{$type->key}|{$locale}"])) {
                    $urls[] = [$seo->absolute($archive), $latest["{$type->key}|{$locale}"], null];
                }
            }
        }

        foreach ($schema->get()->taxonomies as $taxonomy) {
            $listing = array_keys(array_filter($types, fn (ContentType $type): bool => in_array($taxonomy->key, $type->taxonomies, true)));

            if (! $taxonomy->public || $listing === []) {
                continue;
            }

            $terms = Term::query()->where('taxonomy', $taxonomy->key)->whereIn('locale', $locales->all())
                ->whereHas('entries', fn ($query) => $query->whereIn('type', $listing)->where('status', EntryStatus::Published)->whereNull('password'))
                ->get(['id', 'locale', 'slug', 'updated_at']);

            foreach ($terms as $term) {
                $address = $public->term($taxonomy, $term->slug, $term->locale);

                if ($address !== null) {
                    $urls[] = [$seo->absolute($address), $term->updated_at, null];
                }
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";

        foreach ($urls as [$url, $modified, $group]) {
            // Each language version names all the others (hreflang in the sitemap).
            $alternates = $group !== null && count($groups[$group] ?? []) > 1 ? $groups[$group] : [];
            $xml .= '<url><loc>'.htmlspecialchars($url, ENT_XML1).'</loc>'
                .($modified instanceof CarbonInterface ? '<lastmod>'.$modified->toAtomString().'</lastmod>' : '')
                .implode('', array_map(fn (string $locale, string $address): string => '<xhtml:link rel="alternate" hreflang="'.$locale.'" href="'.htmlspecialchars($address, ENT_XML1).'"/>', array_keys($alternates), $alternates))
                ."</url>\n";
        }

        return response($xml.'</urlset>'."\n")
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
