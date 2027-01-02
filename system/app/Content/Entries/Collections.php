<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\Access\ContentScope;
use App\Content\Models\Entry;
use App\Content\Models\EntryCollection;
use App\Content\Models\EntryStatus;
use App\Content\Schema\ContentType;
use App\Core\Models\User;
use App\Core\System\Value;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The collections of the lists (D-191). An entry is in one at most. Putting it
 * into one changes nothing on the site: no revision, no new "modified" date.
 */
final readonly class Collections
{
    public const int MAX = 50;

    /** Filter: what is in none of them. */
    public const string NONE = 'none';

    public function __construct(private ContentScope $scope, private CollectionRules $rules) {}

    /** Whoever may edit the entries of the others too; a limited user only sees a part of them. */
    public static function mayManage(ContentType $type, User $user): bool
    {
        return ! ContentScope::isLimited($user) && $user->hasCapability($type->capability('edit_others'));
    }

    /** @return list<array{id: string, rule: string|null, name: string, color: string}> the automatic ones first, then by name */
    public function of(ContentType $type): array
    {
        return array_values(EntryCollection::query()->where('type_key', $type->key)->orderByRaw('rule is null')->orderBy('rule')->orderBy('name')->orderBy('id')->get()
            ->map(fn (EntryCollection $collection): array => ['id' => $collection->id, 'rule' => $collection->rule, 'name' => $collection->title(), 'color' => $collection->color])
            ->all());
    }

    /** @return list<array{rule: string, name: string, color: string}> the automatic ones a type can have */
    public function automatic(ContentType $type): array
    {
        $rules = CollectionRules::OF[$type->key] ?? [];

        return array_map(fn (string $rule, string $color): array => ['rule' => $rule, 'name' => (string) __("content.collections.{$rule}"), 'color' => $color], array_keys($rules), array_values($rules));
    }

    /**
     * The collection of each of these entries: the one they were put into, or the one a rule finds.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function around(ContentType $type, array $ids): array
    {
        [$sql, $bindings] = $this->rules->sql($type->key);
        $found = [];

        foreach (Entry::query()->withoutGlobalScope(Entry::SAVED)->whereKey($ids)->toBase()->select('entries.id')->selectRaw("{$sql} as collection", $bindings)->get() as $row) {
            if ($row->collection !== null) {
                $found[Value::string($row->id)] = Value::string($row->collection);
            }
        }

        return $found;
    }

    /** @param  Builder<Entry>  $entries */
    public function restrict(Builder $entries, ContentType $type, string $collection): void
    {
        [$sql, $bindings] = $this->rules->sql($type->key);
        $collection === self::NONE
            ? $entries->whereRaw("({$sql}) is null", $bindings)
            : $entries->whereRaw("({$sql}) = ?", [...$bindings, $collection]);
    }

    /** @return array<string, int> how many entries the user sees in each, and in none */
    public function counts(ContentType $type, string $locale, User $user): array
    {
        $query = Entry::query()->where('type', $type->key)->where('locale', $locale)->whereNot('status', EntryStatus::Trash);
        $this->scope->restrict($query, $user);
        [$sql, $bindings] = $this->rules->sql($type->key);
        $counts = [];

        foreach ($query->toBase()->selectRaw("{$sql} as collection, count(*) as total", $bindings)->groupBy('collection')->get() as $row) {
            $counts[Value::string($row->collection ?? self::NONE)] = Value::int($row->total);
        }

        return $counts;
    }

    public function has(ContentType $type, string $id): bool
    {
        return EntryCollection::query()->where('type_key', $type->key)->whereKey($id)->exists();
    }

    /**
     * The whole list at once. One that is left out is deleted; its entries stay, in none.
     *
     * @param  list<array{id: string|null, rule: string|null, name: string, color: string}>  $wanted
     */
    public function save(ContentType $type, array $wanted): void
    {
        DB::transaction(function () use ($type, $wanted): void {
            $known = EntryCollection::query()->where('type_key', $type->key)->lockForUpdate()->get()->keyBy('id');
            $kept = [];

            foreach ($wanted as $item) {
                // One that somebody else has deleted meanwhile is made again.
                $collection = $known->get($item['id'] ?? '') ?? new EntryCollection(['type_key' => $type->key, 'rule' => $item['rule']]);
                // Under its own name it stays in the language of whoever looks.
                $isUsual = $collection->rule !== null && $item['name'] === (string) __("content.collections.{$collection->rule}");
                $collection->fill(['name' => $isUsual ? null : $item['name'], 'color' => $item['color']])->save();
                $kept[] = $collection->id;
            }

            EntryCollection::query()->where('type_key', $type->key)->whereNotIn('id', $kept)->delete();
        });
    }

    /**
     * Null takes them out, and no rule puts them back.
     *
     * @param  list<string>  $ids  entries of one type, with the collection of that type
     */
    public function assign(array $ids, ?string $collection): void
    {
        Entry::query()->withoutGlobalScope(Entry::SAVED)->whereKey($ids)->toBase()->update(['collection_id' => $collection, 'collection_auto' => $collection !== null]);
    }
}
