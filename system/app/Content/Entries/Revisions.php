<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\Fields\FieldSet;
use App\Content\Models\Entry;
use App\Content\Models\EntryRevision;
use App\Content\Models\RevisionKind;
use App\Content\Models\Term;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\Value;

/** Snapshots of entries (spec 6.6). */
final readonly class Revisions
{
    public function __construct(
        private SchemaRepository $schema,
        private FieldSet $fieldSet,
        private Settings $settings,
    ) {}

    /** @return array{title: string, slug: string, status: string, parent_id: string|null, template: string|null, fields: array<string, mixed>, blocks: list<mixed>|null, seo: array<string, mixed>|null, page?: array<string, mixed>|null, terms: array<string, list<string>>} */
    public function snapshot(Entry $entry): array
    {
        $taxonomies = $this->schema->get()->type($entry->type)->taxonomies ?? [];
        $terms = array_fill_keys($taxonomies, []);

        foreach ($entry->exists ? $entry->terms()->get() : [] as $term) {
            if (isset($terms[$term->taxonomy])) {
                $terms[$term->taxonomy][] = $term->id;
            }
        }

        return [
            'title' => $entry->title,
            'slug' => $entry->slug,
            'status' => $entry->status->value,
            'parent_id' => $entry->parent_id,
            'template' => $entry->template,
            'fields' => $entry->fields,
            'blocks' => $entry->blocks,
            'seo' => $entry->seo,
            'page' => $entry->page,
            'terms' => $terms,
        ];
    }

    public function record(Entry $entry, RevisionKind $kind, User $user): void
    {
        if (! $this->schema->get()->type($entry->type)?->supports('revisions')) {
            return;
        }

        $this->insert($entry, $kind, $user, $this->snapshot($entry));
        $keep = max(1, $this->settings->integer('content.revisions'));
        $old = $entry->revisions()->whereNot('kind', RevisionKind::Autosave)->skip($keep)->take(1000)->pluck('id');
        EntryRevision::query()->whereKey($old)->delete();
    }

    /**
     * A state other than the entry's present one (the one before a search
     * and replace, M13.2).
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function recordSnapshot(Entry $entry, array $snapshot, RevisionKind $kind, User $user): void
    {
        if ($this->schema->get()->type($entry->type)?->supports('revisions')) {
            $this->insert($entry, $kind, $user, $snapshot);
        }
    }

    /** Only the latest one is kept, and the entry itself does not change. */
    public function autosave(Entry $entry, EntryInput $input, User $user): EntryRevision
    {
        $this->dropAutosave($entry);

        return $this->insert($entry, RevisionKind::Autosave, $user, [
            ...$this->snapshot($entry),
            'title' => $input->title,
            'slug' => $input->slug,
            'parent_id' => $input->parentId,
            'fields' => $input->fields,
            'terms' => $input->terms,
            'seo' => $input->seo ?? $entry->seo,
            'page' => $input->access === null ? $entry->page : PageSettings::clean([...($entry->page ?? []), ...$input->access]),
        ]);
    }

    /**
     * The builder's own autosave: only the element tree differs. The editor of
     * the fields does not offer it, it has nothing to show of it.
     *
     * @param  list<mixed>  $blocks
     */
    public function autosaveBlocks(Entry $entry, array $blocks, User $user): EntryRevision
    {
        $this->dropAutosave($entry);

        return $this->insert($entry, RevisionKind::Autosave, $user, [...$this->snapshot($entry), 'blocks' => $blocks, 'builder' => true]);
    }

    public function findAutosave(Entry $entry): ?EntryRevision
    {
        return $entry->revisions()->where('kind', RevisionKind::Autosave)->first();
    }

    public function dropAutosave(Entry $entry): void
    {
        $entry->revisions()->where('kind', RevisionKind::Autosave)->delete();
    }

    /**
     * What differs between two snapshots, in readable form.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return list<array{key: string, label: string, old: string, new: string}>
     */
    public function compare(ContentType $type, array $old, array $new, bool $asDeveloper): array
    {
        $before = $this->describe($type, $old, $asDeveloper);
        $after = $this->describe($type, $new, $asDeveloper);
        $changes = [];

        foreach ($after as $key => $row) {
            if ($row['raw'] !== $before[$key]['raw']) {
                $changes[] = ['key' => $key, 'label' => $row['label'], 'old' => $before[$key]['text'], 'new' => $row['text']];
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, array{label: string, text: string, raw: mixed}>
     */
    private function describe(ContentType $type, array $snapshot, bool $asDeveloper): array
    {
        $fields = is_array($snapshot['fields']) ? $snapshot['fields'] : [];
        $rows = [
            'title' => ['label' => __('content.title'), 'text' => Value::string($snapshot['title']), 'raw' => $snapshot['title']],
            'slug' => ['label' => __('content.slug'), 'text' => Value::string($snapshot['slug']), 'raw' => $snapshot['slug']],
        ];

        if ($type->hierarchical) {
            $title = Entry::query()->whereKey($snapshot['parent_id'])->value('title');
            $rows['parent'] = ['label' => __('content.parent'), 'text' => is_string($title) ? $title : '', 'raw' => $snapshot['parent_id']];
        }

        foreach ($type->taxonomies as $key) {
            $ids = Value::strings(Value::array($snapshot['terms'] ?? null)[$key] ?? null);
            $names = Term::query()->whereKey($ids)->orderBy('name')->pluck('name')->all();
            sort($ids);
            $rows["terms.{$key}"] = ['label' => $this->schema->get()->taxonomy($key)->plural ?? $key, 'text' => implode(', ', Value::strings($names)), 'raw' => $ids];
        }

        foreach ($this->fieldSet->describe($type->fields, $fields, $asDeveloper) as $row) {
            // Formatting alone changes the HTML, but not the text.
            $rows["fields.{$row['key']}"] = ['label' => $row['label'], 'text' => $row['text'], 'raw' => data_get($fields, $row['key'])];
        }

        return $rows;
    }

    /** @param array<string, mixed> $snapshot */
    private function insert(Entry $entry, RevisionKind $kind, User $user, array $snapshot): EntryRevision
    {
        $revision = new EntryRevision;
        $revision->entry_id = $entry->id;
        $revision->user_id = $user->id;
        $revision->kind = $kind;
        $revision->setAttribute('snapshot', $snapshot);
        $revision->save();

        return $revision;
    }
}
