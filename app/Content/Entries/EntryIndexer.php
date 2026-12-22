<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\Fields\FieldSet;
use App\Content\Models\Entry;
use App\Content\Models\Term;
use App\Content\Schema\ContentType;
use Illuminate\Support\Facades\DB;

/** Keeps the tables for searching and filtering in step with the JSON fields. */
final readonly class EntryIndexer
{
    public function __construct(private FieldSet $fieldSet, private EntryExtensions $extensions) {}

    public function fillSearchText(Entry $entry, ContentType $type): void
    {
        $entry->search_text = mb_substr($this->fieldSet->searchText($type->fields, $entry->fields), 0, 1_000_000);
    }

    /** @param array<string, list<string>>|null $terms by taxonomy, null to leave them */
    public function sync(Entry $entry, ContentType $type, ?array $terms): void
    {
        $this->syncFieldIndex($entry, $type);
        $this->syncRelations($entry, $type);
        $this->syncMedia($entry, $type);

        if ($terms !== null) {
            $this->syncTerms($entry, $type, $terms);
        }
    }

    /** The files the entry uses: in its fields, and what the modules keep beside them. */
    public function syncMedia(Entry $entry, ContentType $type): void
    {
        event(new EntryMediaChanged($entry->id, [
            ...$this->fieldSet->mediaReferences($type->fields, $entry->fields),
            ...$this->extensions->mediaReferences($entry),
        ]));
    }

    private function syncFieldIndex(Entry $entry, ContentType $type): void
    {
        DB::table('entry_field_index')->where('entry_id', $entry->id)->delete();
        $rows = $this->fieldSet->indexRows($type->indexedFields(), $entry->fields);

        if ($rows !== []) {
            DB::table('entry_field_index')->insert(array_map(fn (array $row): array => ['entry_id' => $entry->id, ...$row], $rows));
        }
    }

    private function syncRelations(Entry $entry, ContentType $type): void
    {
        $rows = [];

        foreach ($this->fieldSet->references($type->fields, $entry->fields, 'relation') as $key => $ids) {
            foreach ($ids as $order => $id) {
                $rows[] = ['from_entry_id' => $entry->id, 'field_key' => $key, 'to_entry_id' => $id, 'sort_order' => $order];
            }
        }

        DB::table('entry_relations')->where('from_entry_id', $entry->id)->delete();

        // A restored revision may point to an entry that is gone.
        $existing = Entry::query()->whereKey(array_column($rows, 'to_entry_id'))->pluck('id')->all();
        DB::table('entry_relations')->insert(array_values(array_filter($rows, fn (array $row): bool => in_array($row['to_entry_id'], $existing, true))));
    }

    /** @param array<string, list<string>> $terms */
    private function syncTerms(Entry $entry, ContentType $type, array $terms): void
    {
        $wanted = array_merge(
            ...array_values(array_intersect_key($terms, array_flip($type->taxonomies))),
            ...array_values($this->fieldSet->references($type->fields, $entry->fields, 'terms')),
        );
        $existing = Term::query()->whereKey($wanted)->pluck('id')->all();
        $sync = [];

        foreach (array_values(array_unique($wanted)) as $order => $id) {
            if (in_array($id, $existing, true)) {
                $sync[$id] = ['sort_order' => $order];
            }
        }

        $entry->terms()->sync($sync);
        $entry->unsetRelation('terms');
    }
}
