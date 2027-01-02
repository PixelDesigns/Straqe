<?php

declare(strict_types=1);

namespace App\Rendering\Api;

use App\Content\Conditions\Visitor;
use App\Content\Entries\EntryList;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\Placeholders;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Core\Http\SiteUrl;
use App\Core\System\Value;
use App\Rendering\Pages\PageAccess;
use App\Rendering\Pages\PageResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The read-only public API (M10.6, /api/v1): the published entries of the
 * public types and the terms of their taxonomies, by language. Only what a
 * visitor may see: no drafts, no private or password-protected entries.
 */
final readonly class ApiController
{
    public function __construct(private SchemaRepository $schema, private Locales $locales, private PublicUrls $urls, private EntryPresenter $present, private Placeholders $placeholders) {}

    public function types(): JsonResponse
    {
        return response()->json(['data' => array_values(array_map(fn (ContentType $type): array => [
            'key' => $type->key,
            'name' => $type->plural,
            'singular' => $type->singular,
            'taxonomies' => $type->taxonomies,
            'url' => ($archive = $this->urls->archive($type, $this->locales->default())) === null ? null : SiteUrl::to($archive),
        ], $this->publicTypes())), 'languages' => $this->locales->all()]);
    }

    public function entries(Request $request): JsonResponse
    {
        $this->language($request);
        $valid = $request->validate([
            'type' => ['nullable', 'string', 'max:40'],
            'taxonomy' => ['nullable', 'string', 'max:40', 'required_with:term'],
            'term' => ['nullable', 'string', 'max:200'],
            'q' => ['nullable', 'string', 'max:100'],
            'order' => ['nullable', 'in:newest,oldest,title'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $types = array_keys($this->publicTypes());

        if (isset($valid['type']) && ! in_array($valid['type'], $types, true)) {
            return response()->json(['message' => __('api.unknown_type')], 404);
        }

        $query = $this->visible()->whereIn('type', isset($valid['type']) ? [$valid['type']] : $types);

        if (isset($valid['term'])) {
            $query->whereHas('terms', fn (Builder $terms) => $terms->where('taxonomy', $valid['taxonomy'])->where('slug', $valid['term']));
        }

        if (isset($valid['q']) && trim(Value::string($valid['q'])) !== '') {
            app(EntryList::class)->search($query, Value::string($valid['q']));
        }

        match ($valid['order'] ?? 'newest') {
            'oldest' => $query->orderBy('published_at')->orderBy('id'),
            'title' => $query->orderBy('title'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };

        $page = $query->paginate(Value::int($valid['per_page'] ?? 20))->withQueryString();

        return response()->json([
            'data' => array_map(fn (Entry $entry): array => $this->placeholders->data($this->present->summary($entry)), $page->items()),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'links' => ['prev' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()],
        ]);
    }

    public function entry(Request $request, string $id): JsonResponse
    {
        $entry = $this->visible(all: true)->whereIn('type', array_keys($this->publicTypes()))->find($id);

        if ($entry === null) {
            return response()->json(['message' => __('api.not_found')], 404);
        }

        $this->locales->use($entry->locale);
        app()->setLocale($entry->locale);

        if (! app(PageAccess::class)->allows($entry, Visitor::nobody())) {
            return response()->json(['message' => __('api.not_found')], 404);
        }

        return response()->json(['data' => $this->placeholders->data($this->present->full($entry, $this->publicTypes()[$entry->type]))]);
    }

    /** An entry by its public address, as the visitor knows it ("/en/about-us"). */
    public function path(Request $request): JsonResponse
    {
        $valid = $request->validate(['path' => ['required', 'string', 'max:500']]);
        [$locale, $path] = $this->urls->split((string) parse_url(Value::string($valid['path']), PHP_URL_PATH));
        $this->locales->use($locale);
        $found = app(PageResolver::class)->find($path);

        if ($found === null || ! isset($this->publicTypes()[$found[1]->key]) || ! $found[0]->isOpen() || ! app(PageAccess::class)->allows($found[0], Visitor::nobody())) {
            return response()->json(['message' => __('api.not_found')], 404);
        }

        app()->setLocale($locale);

        return response()->json(['data' => $this->placeholders->data($this->present->full($found[0], $found[1]))]);
    }

    public function terms(Request $request): JsonResponse
    {
        $this->language($request);
        $valid = $request->validate(['taxonomy' => ['required', 'string', 'max:40']]);
        $taxonomy = $this->schema->get()->taxonomies[Value::string($valid['taxonomy'])] ?? null;
        $used = array_merge([], ...array_values(array_map(fn (ContentType $type): array => $type->taxonomies, $this->publicTypes())));

        if ($taxonomy === null || ! $taxonomy->public || ! in_array($taxonomy->key, $used, true)) {
            return response()->json(['message' => __('api.unknown_taxonomy')], 404);
        }

        $terms = Term::query()->where('taxonomy', $taxonomy->key)->where('locale', $this->locales->current())
            ->orderBy('sort_order')->orderBy('name')->get();

        return response()->json(['data' => $terms->map(fn (Term $term): array => [
            'id' => $term->id,
            'name' => $term->name,
            'slug' => $term->slug,
            'parent_id' => $term->parent_id,
            'description' => $term->description,
            'locale' => $term->locale,
            'url' => ($address = $this->urls->term($taxonomy, $term->slug, $term->locale)) === null ? null : SiteUrl::to($address),
        ])->values()]);
    }

    /** @return array<string, ContentType> the public types anyone may see */
    private function publicTypes(): array
    {
        return array_filter($this->schema->get()->types, fn (ContentType $type): bool => $type->public && $type->access === null);
    }

    private function language(Request $request): void
    {
        $lang = $request->query('lang');
        $this->locales->use(is_string($lang) && $this->locales->has($lang) ? $lang : $this->locales->default());
    }

    /** @return Builder<Entry> */
    private function visible(bool $all = false): Builder
    {
        $query = Entry::query()
            ->where('status', EntryStatus::Published)
            ->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->open()
            ->whereIn('locale', $this->locales->all());

        return $all ? $query : $query->where('locale', $this->locales->current());
    }
}
