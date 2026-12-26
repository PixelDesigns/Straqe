<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\Fields\FieldSet;
use App\Content\Fields\FieldTypes;
use App\Content\Fields\MediaLibrary;
use App\Content\Models\Entry;
use App\Content\Models\Term;
use App\Content\Schema\ContentType;
use App\Content\Schema\FieldDefinition;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Settings\SiteTime;
use Illuminate\Support\Collection;

/** Everything the editor page needs to know about an entry. */
final readonly class EntryForm
{
    public function __construct(
        private SchemaRepository $schema,
        private FieldSet $fieldSet,
        private Revisions $revisions,
        private EntryTree $tree,
        private EntryPaths $paths,
        private SiteTime $time,
        private MediaLibrary $media,
    ) {}

    /** @return array<string, mixed> */
    public function definition(ContentType $type, User $user): array
    {
        $asDeveloper = $user->hasCapability('developer.fields');

        return [
            'key' => $type->key,
            'singular' => $type->singular,
            'plural' => $type->plural,
            'hierarchical' => $type->hierarchical,
            'public' => $type->public,
            'supports' => $type->supports,
            'fields' => array_map(
                fn (FieldDefinition $field): array => $field->toArray($asDeveloper, fn (FieldDefinition $one): array => $this->fieldTypes()->of($one)->clientOptions($one)),
                array_values(array_filter($type->fields, fn (FieldDefinition $field): bool => $asDeveloper || $field->clientEditable)),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public function values(ContentType $type, array $snapshot, User $user): array
    {
        $fields = is_array($snapshot['fields']) ? $snapshot['fields'] : [];

        return [
            'title' => $snapshot['title'],
            'slug' => $snapshot['slug'],
            'parent_id' => $snapshot['parent_id'],
            'fields' => (object) $this->fieldSet->toForm($type->fields, $fields, $user->hasCapability('developer.fields')),
            'terms' => (object) $snapshot['terms'],
            'seo' => self::seo(is_array($snapshot['seo'] ?? null) ? $snapshot['seo'] : []),
        ];
    }

    /**
     * The SEO panel with every key, for the form.
     *
     * @param  array<string, mixed>  $seo
     * @return array{title: string, description: string, image: string, noindex: bool, canonical: string}
     */
    public static function seo(array $seo): array
    {
        return [
            'title' => is_string($seo['title'] ?? null) ? $seo['title'] : '',
            'description' => is_string($seo['description'] ?? null) ? $seo['description'] : '',
            'image' => is_string($seo['image'] ?? null) ? $seo['image'] : '',
            'noindex' => ($seo['noindex'] ?? false) === true,
            'canonical' => is_string($seo['canonical'] ?? null) ? $seo['canonical'] : '',
        ];
    }

    /** @return array<string, mixed> */
    public function entry(ContentType $type, Entry $entry, User $user): array
    {
        return [
            'id' => $entry->id,
            'status' => $entry->status->value,
            'published_at' => $entry->published_at === null ? null : $this->time->toInput($entry->published_at),
            'expires_at' => $entry->expires_at === null ? null : $this->time->toInput($entry->expires_at),
            'expiry_redirect' => $entry->expiry_redirect,
            'author_id' => $entry->author_id,
            'has_password' => $entry->password !== null,
            'path' => $entry->path,
            'path_prefix' => $this->paths->prefix($type, $entry->parent, $entry->locale),
            'updated_at' => $entry->updated_at->toIso8601String(),
            'values' => $this->values($type, $this->revisions->snapshot($entry), $user),
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public function parents(ContentType $type, Entry $entry): array
    {
        return $type->hierarchical
            ? array_map(
                fn (array $row): array => ['value' => $row['entry']->id, 'label' => str_repeat('– ', $row['depth']).$row['entry']->title],
                $this->tree->of($type->key, $entry->id, $entry->locale),
            )
            : [];
    }

    /** @return list<array{key: string, plural: string, singular: string, hierarchical: bool, can_create: bool, terms: list<array{id: string, name: string, depth: int}>}> */
    public function taxonomies(ContentType $type, User $user, ?string $locale = null): array
    {
        $keys = [...$type->taxonomies, ...$this->taxonomiesOfFields($type->fields)];
        $taxonomies = [];

        foreach (array_unique($keys) as $key) {
            $taxonomy = $this->schema->get()->taxonomy($key);

            if ($taxonomy !== null) {
                $taxonomies[] = [
                    'key' => $key,
                    'plural' => $taxonomy->plural,
                    'singular' => $taxonomy->singular,
                    'hierarchical' => $taxonomy->hierarchical,
                    'in_sidebar' => in_array($key, $type->taxonomies, true),
                    'can_create' => $user->hasCapability("terms.{$key}.manage"),
                    'terms' => array_map(
                        fn (array $row): array => ['id' => $row['term']->id, 'name' => $row['term']->name, 'depth' => $row['depth']],
                        self::termTree($key, $locale),
                    ),
                ];
            }
        }

        return $taxonomies;
    }

    /** @return list<array{term: Term, depth: int}> */
    public static function termTree(string $taxonomy, ?string $locale = null): array
    {
        $terms = Term::query()->where('taxonomy', $taxonomy)->when($locale !== null, fn ($query) => $query->where('locale', $locale))->withCount('entries')->orderBy('sort_order')->orderBy('name')->get()
            ->groupBy(fn (Term $term): string => (string) $term->parent_id);

        return self::termBranch($terms, '', 0);
    }

    /**
     * @param  Collection<string, \Illuminate\Database\Eloquent\Collection<int, Term>>  $terms  by parent
     * @return list<array{term: Term, depth: int}>
     */
    private static function termBranch(Collection $terms, string $parentId, int $depth): array
    {
        $rows = [];

        foreach ($terms[$parentId] ?? [] as $term) {
            $rows = [...$rows, ['term' => $term, 'depth' => $depth], ...self::termBranch($terms, $term->id, $depth + 1)];
        }

        return $rows;
    }

    /**
     * Titles of everything the relation and link fields point to.
     *
     * @param  list<array<string, mixed>>  $snapshots
     * @return array<string, array{id: string, title: string, type: string}>
     */
    public function linkedEntries(array $snapshots): array
    {
        preg_match_all('/"(?:entry:)?([0-9a-hjkmnp-tv-z]{26})"/', (string) json_encode(array_column($snapshots, 'fields')), $matches);

        return Entry::query()->whereKey(array_unique($matches[1]))->get(['id', 'title', 'type'])
            ->mapWithKeys(fn (Entry $entry): array => [$entry->id => $this->option($entry)])
            ->all();
    }

    /**
     * What the media fields and the rich text show about their files.
     *
     * @param  list<array<string, mixed>>  $snapshots
     * @return array<string, array<string, mixed>>
     */
    public function linkedMedia(array $snapshots): array
    {
        // The fields, and the share image of the SEO panel.
        preg_match_all('/([0-9a-hjkmnp-tv-z]{26})/', (string) json_encode(array_map(fn (array $snapshot): array => [$snapshot['fields'] ?? [], $snapshot['seo']['image'] ?? null], $snapshots)), $matches);

        return $this->media->summaries(array_values(array_unique($matches[1])));
    }

    /** @return array{id: string, title: string, type: string} */
    public function option(Entry $entry): array
    {
        return ['id' => $entry->id, 'title' => $entry->title, 'type' => $this->schema->get()->type($entry->type)->singular ?? $entry->type];
    }

    /**
     * @param  list<FieldDefinition>  $fields
     * @return list<string>
     */
    private function taxonomiesOfFields(array $fields): array
    {
        $keys = [];

        foreach ($fields as $field) {
            if ($field->type === 'terms') {
                $keys[] = (string) $field->options['taxonomy'];
            }

            $keys = [...$keys, ...$this->taxonomiesOfFields($field->fields)];
        }

        return $keys;
    }

    private function fieldTypes(): FieldTypes
    {
        return app(FieldTypes::class);
    }
}
