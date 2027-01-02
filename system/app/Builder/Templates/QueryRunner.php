<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Builder\Elements\ElementRegistry;
use App\Builder\Media\YoutubeLists;
use App\Builder\Styles\StyleCompiler;
use App\Content\Entries\EntryList;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\ContentType;
use App\Content\Schema\FieldDefinition;
use App\Content\Schema\SchemaRepository;
use App\Content\Views\TypeViews;
use App\Core\Settings\SiteTime;
use App\Core\System\Value;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

/**
 * Runs the queries of the list elements before drawing (FRONTEND.md 5.):
 * the renderers only repeat the children with the data found here, so the
 * PHP and the browser stay byte-equal (RenderContext::$queries).
 *
 * A list's query (BlockValidator::query): source (a type, or "current": what
 * the page lists itself), order, limit, paginate, more (a "load more" button
 * instead of the page numbers), terms, exclude_current, related (shares a
 * term with the entry shown), pick (hand-picked entries), filters and
 * order_field (indexed fields only: entry_field_index).
 */
final readonly class QueryRunner
{
    public const array ORDERS = ['newest', 'oldest', 'title', 'title_desc', 'field', 'field_desc', 'picked'];

    public const array OPERATORS = ['is', 'not', 'gt', 'gte', 'lt', 'lte'];

    public const int MAX_LIMIT = 50;

    public const int MAX_FILTERS = 5;

    public const int MAX_PICKED = 50;

    /** A date to compare with: the day the page is drawn on. */
    public const string TODAY = 'today';

    public function __construct(
        private ElementRegistry $elements,
        private SchemaRepository $schema,
        private DynamicData $data,
        private EntryList $list,
        private Locales $locales,
        private TypeViews $views,
        private SiteTime $time,
        private YoutubeLists $lists,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $tree  every tree of the page, global sections included
     * @param  ListContext|null  $current  what the page lists itself, and which page of it is shown
     * @param  Entry|null  $entry  the entry the page shows, for "related" and "without this one"
     * @return array<string, array{items: list<array<string, array{kind: string, value: string}>>, empty: bool, links: list<array{label: string, url: string, current: bool}>, label: string, more: string}>
     */
    public function run(array $tree, ?ListContext $current = null, ?Entry $entry = null): array
    {
        $results = [];

        foreach (StyleCompiler::flatten($tree) as $node) {
            $definition = $this->elements->find(Value::string($node['type'] ?? ''));
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];

            if ($definition !== null && $definition->loop && is_array($settings['query'] ?? null)) {
                $results[Value::string($node['id'])] = $this->one($settings['query'], $current, $entry);
            }

            // Slides, charts and pictures made of entries: all of them at once, there is nowhere to put page numbers.
            if ($definition !== null && ($definition->slides || $definition->feeds) && ($settings['source'] ?? null) === 'query' && is_array($settings['query'] ?? null)) {
                // One picture needs one entry.
                $query = $definition->type === 'image' ? [...$settings['query'], 'limit' => 1] : $settings['query'];
                $results[Value::string($node['id'])] = $this->one([...$query, 'paginate' => false], $current, $entry);
            }

            // The videos of a YouTube list, as if they were entries.
            if (($list = YoutubeLists::idOf($node)) !== null) {
                $videos = $this->lists->rows($list, is_int($settings['limit'] ?? null) ? $settings['limit'] : 6);
                $results[Value::string($node['id'])] = ['items' => $videos, 'empty' => $videos === [], 'links' => [], 'label' => '', 'more' => ''];
            }
        }

        return $results;
    }

    /**
     * @param  array<mixed>  $query
     * @return array{items: list<array<string, array{kind: string, value: string}>>, empty: bool, links: list<array{label: string, url: string, current: bool}>, label: string, more: string}
     */
    private function one(array $query, ?ListContext $current, ?Entry $entry): array
    {
        $fromPage = ($query['source'] ?? null) === 'current';
        $types = $fromPage ? ($current === null ? [] : $current->types) : [Value::string($query['source'] ?? '')];
        $types = array_values(array_filter($types, fn (string $key): bool => $this->publicType($key) !== null));
        $limit = max(1, min(self::MAX_LIMIT, Value::int($query['limit'] ?? 10)));
        // Any list can have pages where the page has numbered addresses ("/oldal/2").
        $paginate = ($query['paginate'] ?? false) === true && $current !== null;
        $page = $paginate ? max(1, $current->page) : 1;
        $more = $paginate && ($query['more'] ?? false) === true ? (string) __('public.load_more') : '';
        $empty = ['items' => [], 'empty' => true, 'links' => [], 'label' => (string) __('public.pagination'), 'more' => $more];

        if ($types === [] || ($fromPage && $current === null)) {
            return $empty;
        }

        $entries = $this->visible($types);

        if ($fromPage && $current->termId !== null) {
            $entries->whereHas('terms', fn (Builder $terms) => $terms->whereKey($current->termId));
        }

        if ($fromPage && $current->search !== null) {
            $this->list->search($entries, $current->search, $current->any);
        }

        /** @var list<string> $terms */
        $terms = is_array($query['terms'] ?? null) ? array_values(array_filter($query['terms'], is_string(...))) : [];

        foreach ($terms as $term) {
            $entries->whereHas('terms', fn (Builder $found) => $found->whereKey($term));
        }

        if ($fromPage && $current->listing !== null) {
            ($current->listing->narrow)($entries);
        }

        $related = ($query['related'] ?? false) === true;

        if ($entry !== null && ($related || ($query['exclude_current'] ?? false) === true)) {
            $entries->whereKeyNot($entry->id);
        }

        // "Related": shares a term with the entry shown; one without terms has none.
        if ($related && $entry !== null) {
            $own = $entry->terms->modelKeys();

            if ($own === []) {
                return $empty;
            }

            $entries->whereHas('terms', fn (Builder $found) => $found->whereKey($own));
        }

        /** @var list<string> $picked */
        $picked = is_array($query['pick'] ?? null) ? array_slice(array_values(array_filter($query['pick'], is_string(...))), 0, self::MAX_PICKED) : [];

        if ($picked !== []) {
            $entries->whereKey($picked);
        }

        foreach (array_slice(is_array($query['filters'] ?? null) ? $query['filters'] : [], 0, self::MAX_FILTERS) as $filter) {
            if (is_array($filter)) {
                $this->narrow($entries, $types, $filter);
            }
        }

        $total = $paginate ? (clone $entries)->count() : 0;
        $fromPage && $current->listing?->order !== null
            ? ($current->listing->order)($entries)
            : $this->order($entries, $types, $query, $picked);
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
            ->open();
    }

    /**
     * @param  Builder<Entry>  $entries
     * @param  list<string>  $types
     * @param  array<mixed>  $query
     * @param  list<string>  $picked
     */
    private function order(Builder $entries, array $types, array $query, array $picked): void
    {
        $order = Value::string($query['order'] ?? 'newest');
        $field = in_array($order, ['field', 'field_desc'], true) && is_string($query['order_field'] ?? null)
            ? $this->indexed($types, $query['order_field'])
            : null;

        if ($order === 'picked' && $picked !== []) {
            // In the order they were picked in.
            $entries->orderByRaw('FIELD(entries.id, '.implode(', ', array_fill(0, count($picked), '?')).')', $picked);

            return;
        }

        if ($field !== null) {
            $direction = $order === 'field' ? 'asc' : 'desc';
            $column = self::column($field);
            // One value per entry, or a multiple choice would double the rows.
            $entries->leftJoinSub(
                DB::table('entry_field_index')->where('field_key', (string) $query['order_field'])->groupBy('entry_id')->select('entry_id')->selectRaw("min({$column}) as sort_value"),
                'sorted',
                'sorted.entry_id',
                'entries.id',
            )->orderBy('sorted.sort_value', $direction)->orderBy('entries.id', $direction);

            return;
        }

        match ($order) {
            'oldest' => $entries->orderBy('entries.published_at')->orderBy('entries.id'),
            'title' => $entries->orderBy('entries.title')->orderBy('entries.id'),
            'title_desc' => $entries->orderByDesc('entries.title')->orderByDesc('entries.id'),
            default => $entries->orderByDesc('entries.published_at')->orderByDesc('entries.id'),
        };
    }

    /**
     * One filter of the list: a field of the index compared with a value.
     * A field that is not indexed (any more) filters nothing.
     *
     * @param  Builder<Entry>  $entries
     * @param  list<string>  $types
     * @param  array<mixed>  $filter
     */
    private function narrow(Builder $entries, array $types, array $filter): void
    {
        $key = is_string($filter['field'] ?? null) ? $filter['field'] : '';
        $operator = in_array($filter['op'] ?? null, self::OPERATORS, true) ? (string) $filter['op'] : 'is';
        $value = is_scalar($filter['value'] ?? null) ? trim((string) $filter['value']) : '';
        $field = $this->indexed($types, $key);

        if ($field === null || $value === '') {
            return;
        }

        $column = self::column($field);
        $rows = fn (Query $index): Query => $index->from('entry_field_index')->whereColumn('entry_field_index.entry_id', 'entries.id')->where('entry_field_index.field_key', $key);

        if ($column === 'value_date') {
            $day = $this->day($field, $value);

            if ($day === null) {
                return;
            }

            // A date is compared by the day, whatever the hour.
            [$start, $end] = $day;
            match ($operator) {
                'is' => $entries->whereExists(fn (Query $index) => $rows($index)->where($column, '>=', $start)->where($column, '<', $end)),
                'not' => $entries->whereNotExists(fn (Query $index) => $rows($index)->where($column, '>=', $start)->where($column, '<', $end)),
                'gt' => $entries->whereExists(fn (Query $index) => $rows($index)->where($column, '>=', $end)),
                'gte' => $entries->whereExists(fn (Query $index) => $rows($index)->where($column, '>=', $start)),
                'lt' => $entries->whereExists(fn (Query $index) => $rows($index)->where($column, '<', $start)),
                default => $entries->whereExists(fn (Query $index) => $rows($index)->where($column, '<', $end)),
            };

            return;
        }

        if ($column === 'value_number') {
            $number = $field->type === 'toggle'
                ? (in_array(mb_strtolower($value), ['1', 'true', 'igen', 'yes'], true) ? 1.0 : 0.0)
                : (is_numeric(str_replace(',', '.', $value)) ? (float) str_replace(',', '.', $value) : null);

            if ($number === null) {
                return;
            }

            $value = $number;
        } else {
            $value = mb_substr($value, 0, 191);
        }

        $sign = ['is' => '=', 'not' => '=', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='][$operator];

        // "Not": none of its values is that one, an entry without a value too.
        $operator === 'not'
            ? $entries->whereNotExists(fn (Query $index) => $rows($index)->where($column, $sign, $value))
            : $entries->whereExists(fn (Query $index) => $rows($index)->where($column, $sign, $value));
    }

    /**
     * The day a filter names ("2027-03-01", or "today"), as the index stores it.
     *
     * @return array{0: string, 1: string}|null its start and the start of the next day
     */
    private function day(FieldDefinition $field, string $value): ?array
    {
        $date = $value === self::TODAY ? substr($this->time->toInput(now()), 0, 10) : $value;

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || strtotime($date) === false) {
            return null;
        }

        // A date has no time zone; a date and time is stored in UTC, the day is the site's.
        $start = $field->type === 'date' ? CarbonImmutable::parse($date, 'UTC') : $this->time->fromInput($date.'T00:00');
        $end = $field->type === 'date' ? $start->addDay() : $this->time->fromInput(CarbonImmutable::parse($date, 'UTC')->addDay()->format('Y-m-d').'T00:00');

        return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
    }

    /**
     * When a list of the page will show something else without anybody
     * saving: a filter by "today" changes at the site's midnight.
     *
     * @param  list<array<string, mixed>>  $tree
     * @return string|null the moment as SiteTime writes it, or null
     */
    public function nextChange(array $tree): ?string
    {
        foreach (StyleCompiler::flatten($tree) as $node) {
            $query = is_array($node['settings'] ?? null) ? ($node['settings']['query'] ?? null) : null;

            foreach (is_array($query) && is_array($query['filters'] ?? null) ? $query['filters'] : [] as $filter) {
                if (is_array($filter) && ($filter['value'] ?? null) === self::TODAY) {
                    $tomorrow = CarbonImmutable::parse(substr($this->time->toInput(now()), 0, 10), 'UTC')->addDay()->format('Y-m-d');

                    return $this->time->toInput($this->time->fromInput($tomorrow.'T00:00'));
                }
            }
        }

        return null;
    }

    /** @param list<string> $types */
    private function indexed(array $types, string $key): ?FieldDefinition
    {
        foreach ($types as $type) {
            $field = $this->schema->get()->type($type)?->indexedFields()[$key] ?? null;

            if ($field !== null) {
                return $field;
            }
        }

        return null;
    }

    /** @return 'value_number'|'value_date'|'value_string' */
    private static function column(FieldDefinition $field): string
    {
        return match ($field->type) {
            'number', 'toggle' => 'value_number',
            'date', 'datetime' => 'value_date',
            default => 'value_string',
        };
    }

    private function publicType(string $key): ?ContentType
    {
        $type = $this->schema->get()->type($key);

        return $type !== null && $type->public && $type->access === null ? $type : null;
    }
}
