<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Builder\Elements\ElementRegistry;
use App\Builder\Styles\StyleCompiler;
use App\Content\Entries\EntryList;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Content\Views\TypeViews;
use Illuminate\Database\Eloquent\Builder;

/**
 * Runs the queries of the list elements before drawing (FRONTEND.md 5.):
 * the renderers only repeat the children with the data found here, so the
 * PHP and the browser stay byte-equal (RenderContext::$queries).
 */
final readonly class QueryRunner
{
    public const array ORDERS = ['newest', 'oldest', 'title', 'title_desc'];

    public const int MAX_LIMIT = 50;

    public function __construct(
        private ElementRegistry $elements,
        private SchemaRepository $schema,
        private DynamicData $data,
        private EntryList $list,
        private Locales $locales,
        private TypeViews $views,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $tree  every tree of the page, global sections included
     * @return array<string, array{items: list<array<string, array{kind: string, value: string}>>, empty: bool, links: list<array{label: string, url: string, current: bool}>, label: string}>
     */
    public function run(array $tree, ?ListContext $current = null): array
    {
        $results = [];

        foreach (StyleCompiler::flatten($tree) as $node) {
            $definition = $this->elements->find((string) ($node['type'] ?? ''));
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];

            if ($definition !== null && $definition->loop && is_array($settings['query'] ?? null)) {
                $results[(string) $node['id']] = $this->one($settings['query'], $current);
            }
        }

        return $results;
    }

    /**
     * @param  array<mixed>  $query
     * @return array{items: list<array<string, array{kind: string, value: string}>>, empty: bool, links: list<array{label: string, url: string, current: bool}>, label: string}
     */
    private function one(array $query, ?ListContext $current): array
    {
        $fromPage = ($query['source'] ?? null) === 'current';
        $types = $fromPage ? ($current === null ? [] : $current->types) : [(string) ($query['source'] ?? '')];
        $types = array_values(array_filter($types, fn (string $key): bool => $this->publicType($key) !== null));
        $limit = max(1, min(self::MAX_LIMIT, (int) ($query['limit'] ?? 10)));
        $paginate = ($query['paginate'] ?? false) === true && $fromPage && $current !== null;
        $page = $paginate ? max(1, $current->page) : 1;
        $empty = ['items' => [], 'empty' => true, 'links' => [], 'label' => (string) __('public.pagination')];

        if ($types === [] || ($fromPage && $current === null)) {
            return $empty;
        }

        $entries = $this->visible($types);

        if ($fromPage && $current->termId !== null) {
            $entries->whereHas('terms', fn (Builder $terms) => $terms->whereKey($current->termId));
        }

        if ($fromPage && $current->search !== null) {
            $this->list->search($entries, $current->search);
        }

        /** @var list<string> $terms */
        $terms = is_array($query['terms'] ?? null) ? array_values(array_filter($query['terms'], is_string(...))) : [];

        foreach ($terms as $term) {
            $entries->whereHas('terms', fn (Builder $found) => $found->whereKey($term));
        }

        if ($fromPage && $current->listing !== null) {
            ($current->listing->narrow)($entries);
        }

        $total = $paginate ? (clone $entries)->count() : 0;
        $fromPage && $current->listing?->order !== null
            ? ($current->listing->order)($entries)
            : $this->order($entries, (string) ($query['order'] ?? 'newest'));
        // Without the builder content, and the authors and terms of all of them at once.
        $found = $entries->with(['author:id,name', 'terms' => fn ($terms) => $terms->orderBy('name')])->skip(($page - 1) * $limit)->take($limit)
            ->get(['entries.id', 'entries.type', 'entries.locale', 'entries.translation_group', 'entries.title', 'entries.slug', 'entries.path', 'entries.status', 'entries.published_at', 'entries.author_id', 'entries.parent_id', 'entries.fields', 'entries.search_text', 'entries.seo', 'entries.updated_at']);
        $items = [];

        foreach ($types as $key) {
            $this->views->of($key)?->prepare(array_values($found->where('type', $key)->all()));
        }

        foreach ($found as $entry) {
            $type = $this->publicType($entry->type);

            if ($type !== null) {
                $items[] = $this->data->values($entry, $type, whole: false);
            }
        }

        $pages = $paginate ? min(1000, (int) ceil($total / $limit)) : 1;
        $links = [];

        for ($number = 1; $current !== null && $number <= $pages && $pages > 1; $number++) {
            $links[] = ['label' => (string) $number, 'url' => ($current->url)($number), 'current' => $number === $page];
        }

        return [...$empty, 'items' => $items, 'empty' => $items === [], 'links' => $links];
    }

    /**
     * @param  list<string>  $types
     * @return Builder<Entry>
     */
    private function visible(array $types): Builder
    {
        return Entry::query()
            ->whereIn('type', $types)
            ->where('locale', $this->locales->current())
            ->where('status', EntryStatus::Published)
            ->where(fn (Builder $query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->whereNull('password');
    }

    /** @param Builder<Entry> $entries */
    private function order(Builder $entries, string $order): void
    {
        match ($order) {
            'oldest' => $entries->orderBy('published_at')->orderBy('id'),
            'title' => $entries->orderBy('title')->orderBy('id'),
            'title_desc' => $entries->orderByDesc('title')->orderByDesc('id'),
            default => $entries->orderByDesc('published_at')->orderByDesc('id'),
        };
    }

    private function publicType(string $key): ?ContentType
    {
        $type = $this->schema->get()->type($key);

        return $type !== null && $type->public && $type->access === null ? $type : null;
    }
}
