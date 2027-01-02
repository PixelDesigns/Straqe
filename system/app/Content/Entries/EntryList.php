<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\Access\ContentScope;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\ContentType;
use App\Content\Schema\FieldDefinition;
use App\Core\Models\User;
use App\Core\Settings\SiteTime;
use App\Core\System\Value;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Searching, filtering and sorting of entries in the admin (spec 9.5). */
final readonly class EntryList
{
    private const int PER_PAGE = 25;

    private const array COLUMNS = ['title', 'status', 'published_at', 'updated_at'];

    /** Too common for MariaDB to index, so a full-text search never finds them. */
    private const array STOP_WORDS = ['about', 'and', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'und', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'www'];

    public function __construct(private SiteTime $time, private ContentScope $scope, private Collections $collections) {}

    /**
     * @param  array{search: string, status: string, term: string, author: int, from: string, to: string, sort: string, direction: string, locale: string, show: string, collection: string}  $filters
     * @return LengthAwarePaginator<int, Entry>
     */
    public function paginate(ContentType $type, array $filters, User $user): LengthAwarePaginator
    {
        $query = Entry::query()
            ->select(['entries.id', 'type', 'title', 'path', 'status', 'published_at', 'author_id', 'updated_by', 'noindex', 'entries.updated_at', 'locked_by', 'locked_at', 'password', 'parent_id', 'translation_group'])
            ->with(['author:id,name,role_id', 'editor:id,name,role_id', 'lockedBy:id,name,role_id'])
            ->where('type', $type->key)
            ->where('locale', $filters['locale']);

        $this->scope->restrict($query, $user);
        $this->filter($query, $type, $filters);
        $this->sort($query, $type, $filters['sort'], $filters['direction'] === 'asc' ? 'asc' : 'desc');

        return $query->paginate(self::PER_PAGE)->withQueryString();
    }

    /** @return array<string, int> */
    public function countByStatus(ContentType $type, string $locale, User $user): array
    {
        $query = Entry::query()->where('type', $type->key)->where('locale', $locale);
        $this->scope->restrict($query, $user);
        /** @var array<string, int> $counts */
        $counts = $query->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all();

        return $counts;
    }

    /**
     * The other language versions of the listed entries (MULTILINGUAL.md 3.).
     *
     * @param  list<string>  $groups
     * @return array<string, array<string, array{id: string, status: string}>> by translation group and language
     */
    public function translations(array $groups): array
    {
        $found = [];

        foreach (Entry::query()->whereIn('translation_group', $groups)->whereNot('status', 'trash')->get(['id', 'locale', 'translation_group', 'status']) as $entry) {
            $found[$entry->translation_group][$entry->locale] = ['id' => $entry->id, 'status' => $entry->status->value];
        }

        return $found;
    }

    /**
     * Values of the indexed fields, for the optional columns.
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, string|float>> by entry and field
     */
    public function indexedValues(ContentType $type, array $ids): array
    {
        $fields = $type->indexedFields();
        $values = [];

        foreach (DB::table('entry_field_index')->whereIn('entry_id', $ids)->whereIn('field_key', array_keys($fields))->get() as $row) {
            [$entry, $key] = [Value::string($row->entry_id), Value::string($row->field_key)];
            $field = $fields[$key];
            $text = match (true) {
                $field->type === 'toggle' => (string) __(Value::float($row->value_number) === 1.0 ? 'content.yes' : 'content.no'),
                $field->type === 'select' => Value::string(((array) $field->options['options'])[Value::string($row->value_string)] ?? $row->value_string),
                $field->type === 'date' => substr(Value::string($row->value_date), 0, 10),
                $field->type === 'datetime' => str_replace('T', ' ', $this->time->toInput(Value::string($row->value_date))),
                $row->value_number !== null => Value::float($row->value_number),
                default => Value::string($row->value_string),
            };
            $known = $values[$entry][$key] ?? null;
            $values[$entry][$key] = $known === null ? $text : "{$known}, {$text}";
        }

        return $values;
    }

    /**
     * @param  Builder<Entry>  $query
     * @param  bool  $any  one of the words is enough; what has more of them comes first
     */
    public function search(Builder $query, string $text, bool $any = false): void
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $indexed = [];

        if ($any) {
            $long = array_values(array_filter($words, fn (string $word): bool => mb_strlen($word) >= 3 && ! in_array($word, self::STOP_WORDS, true)));

            // "a", "the": in nearly every entry, so they say nothing here.
            if ($long !== []) {
                $terms = implode(' ', array_map(fn (string $word): string => "{$word}*", $long));
                $query->whereFullText(['title', 'search_text'], $terms, ['mode' => 'boolean'])
                    ->orderByRaw('match(title, search_text) against (? in boolean mode) desc', [$terms]);

                return;
            }
        }

        foreach ($words as $word) {
            if (mb_strlen($word) < 3 || in_array($word, self::STOP_WORDS, true)) {
                $query->where('title', 'like', '%'.addcslashes($word, '%_\\').'%');
            } else {
                $indexed[] = "+{$word}*";
            }
        }

        if ($indexed !== []) {
            $query->whereFullText(['title', 'search_text'], implode(' ', $indexed), ['mode' => 'boolean']);
        }
    }

    /**
     * @param  Builder<Entry>  $query
     * @param  array{search: string, status: string, term: string, author: int, from: string, to: string, sort: string, direction: string, locale: string, show: string, collection: string}  $filters
     */
    private function filter(Builder $query, ContentType $type, array $filters): void
    {
        $status = EntryStatus::tryFrom($filters['status']);

        if ($status === null) {
            $query->whereNot('status', EntryStatus::Trash);
        } else {
            $query->where('status', $status);
        }

        if ($filters['search'] !== '') {
            $this->search($query, $filters['search']);
        }

        if ($filters['term'] !== '') {
            $query->whereHas('terms', fn (Builder $terms) => $terms->whereKey($filters['term']));
        }

        if ($filters['author'] !== 0) {
            $query->where('author_id', $filters['author']);
        }

        if ($filters['from'] !== '') {
            $query->where('published_at', '>=', $this->time->fromInput($filters['from'].'T00:00'));
        }

        if ($filters['to'] !== '') {
            $query->where('published_at', '<', $this->time->fromInput($filters['to'].'T00:00')->addDay());
        }

        if ($filters['collection'] !== '') {
            $this->collections->restrict($query, $type, $filters['collection']);
        }

        // The smart filters of M11.2.
        match ($filters['show']) {
            'not_in_menu' => $query->whereNotExists(fn (QueryBuilder $items) => $items->from('menu_items')->whereColumn('menu_items.entry_id', 'entries.id')->where('menu_items.shown_on', '!=', 'none')),
            'noindex' => $query->where('noindex', true),
            default => null,
        };
    }

    /**
     * @param  Builder<Entry>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function sort(Builder $query, ContentType $type, string $sort, string $direction): void
    {
        $field = $type->indexedFields()[$sort] ?? null;

        if ($field !== null) {
            $column = $this->indexColumn($field);
            // One value per entry, or a multiple choice would double the rows.
            $query->leftJoinSub(
                DB::table('entry_field_index')->where('field_key', $sort)->groupBy('entry_id')->select('entry_id')->selectRaw("min({$column}) as sort_value"),
                'sorted',
                'sorted.entry_id',
                'entries.id',
            )->orderBy('sorted.sort_value', $direction);
        } else {
            $query->orderBy('entries.'.(in_array($sort, self::COLUMNS, true) ? $sort : 'updated_at'), $direction);
        }

        $query->orderBy('entries.id', $direction);
    }

    /** @return 'value_number'|'value_date'|'value_string' */
    private function indexColumn(FieldDefinition $field): string
    {
        return match ($field->type) {
            'number', 'toggle' => 'value_number',
            'date', 'datetime' => 'value_date',
            default => 'value_string',
        };
    }
}
