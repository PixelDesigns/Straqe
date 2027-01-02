<?php

declare(strict_types=1);

namespace App\Rendering\Api;

use App\Content\Conditions\Visitor;
use App\Content\Fields\MediaLibrary;
use App\Content\Fields\TextElements;
use App\Content\Models\Entry;
use App\Content\Models\Term;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\TableOfContents;
use App\Content\Views\TypeViews;
use App\Core\Http\SiteUrl;
use App\Rendering\Pages\BaseCss;
use App\Rendering\Pages\PageRenderer;

/** An entry as the API gives it: in a list, and whole with its fields and its drawn content. */
final readonly class EntryPresenter
{
    public function __construct(private PublicUrls $urls, private MediaLibrary $media, private PageRenderer $pages, private TypeViews $views) {}

    /** @return array<string, mixed> */
    public function summary(Entry $entry): array
    {
        $path = $this->urls->entry($entry);
        $seo = $entry->seo ?? [];
        $description = trim((string) ($seo['description'] ?? ''));

        return [
            'id' => $entry->id,
            'type' => $entry->type,
            'locale' => $entry->locale,
            'title' => $entry->title,
            'slug' => $entry->slug,
            'path' => $path,
            'url' => $path === null ? null : SiteUrl::to($path),
            'excerpt' => $description !== '' ? $description : mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $entry->search_text) ?? ''), 0, 200, '…'),
            'published_at' => $entry->published_at?->toIso8601String(),
            'updated_at' => $entry->updated_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function full(Entry $entry, ContentType $type): array
    {
        $entry->loadMissing('terms');
        $seo = $entry->seo ?? [];
        $image = is_string($seo['image'] ?? null) ? $this->media([$seo['image']])[0] ?? null : null;
        // The drawn content, the same as on the public page; without what modules put under it (comments).
        $page = $this->pages->content($entry, $type, Visitor::nobody());
        $translations = Entry::query()->where('translation_group', $entry->translation_group)->whereKeyNot($entry->id)
            ->where('status', $entry->status)->open()->get(['id', 'type', 'locale', 'path', 'translation_group']);

        return [
            ...$this->summary($entry),
            'fields' => $this->fields($entry, $type),
            'terms' => $entry->terms->map(fn (Term $term): array => ['id' => $term->id, 'taxonomy' => $term->taxonomy, 'name' => $term->name, 'slug' => $term->slug])->values()->all(),
            'seo' => [
                'title' => $seo['title'] ?? null,
                'description' => $seo['description'] ?? null,
                'image' => $image,
                'noindex' => ($seo['noindex'] ?? false) === true,
            ],
            'translations' => $translations->map(fn (Entry $translation): array => ['id' => $translation->id, 'locale' => $translation->locale, 'url' => ($path = $this->urls->entry($translation)) === null ? null : SiteUrl::to($path)])->values()->all(),
            ...($this->views->of($type->key)?->api($entry) ?? []),
            'content' => [
                'html' => $page->main,
                'css' => trim(BaseCss::for($page->main)."\n".$page->defaultsCss."\n".$page->designCss."\n".$page->pageCss),
            ],
        ];
    }

    /**
     * The fields of the type, the media ones as files (address, size, alt
     * text); the others as they are kept.
     *
     * @return array<string, mixed>
     */
    private function fields(Entry $entry, ContentType $type): array
    {
        $fields = [];

        foreach ($type->fields as $field) {
            $value = $entry->fields[$field->key] ?? null;

            if ($field->type === 'media') {
                $ids = array_values(array_filter(is_array($value) ? $value : [$value], is_string(...)));
                $files = $this->media($ids);
                $value = ($field->options['multiple'] ?? false) === true ? $files : ($files[0] ?? null);
            }

            // The place of a table of contents or of an element means nothing outside the page ("content" has them drawn).
            $fields[$field->key] = $field->type === 'richtext' && is_string($value) ? TextElements::without(TableOfContents::without($value)) : $value;
        }

        return $fields;
    }

    /**
     * @param  list<string>  $ids
     * @return list<array{id: string, url: string, alt: string, width: int|null, height: int|null, kind: string, name: string}>
     */
    private function media(array $ids): array
    {
        $found = $this->media->summaries($ids);

        return array_values(array_filter(array_map(fn (string $id): ?array => isset($found[$id]) ? [
            'id' => $id,
            'url' => SiteUrl::to($found[$id]['url']),
            'alt' => $found[$id]['alt'],
            'width' => $found[$id]['width'],
            'height' => $found[$id]['height'],
            'kind' => $found[$id]['kind'],
            'name' => $found[$id]['name'],
        ] : null, $ids)));
    }
}
