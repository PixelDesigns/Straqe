<?php

declare(strict_types=1);

namespace App\TypeEditor;

use App\Content\Entries\EntryPaths;
use App\Content\Entries\EntryService;
use App\Content\Events\ListPrefixChanged;
use App\Content\Events\PublicContentChanged;
use App\Content\Jobs\ReindexContent;
use App\Content\ListPrefixes;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\Term;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaFolders;
use App\Content\Schema\SchemaRepository;
use App\Content\Schema\Taxonomy;
use App\Core\Activity\ActivityLogger;
use App\Core\Modules\ModuleState;
use App\Core\System\Value;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * The content types, taxonomies and fields made in the admin (D-185). They are
 * the same JSON files a developer would write, in a folder of their own that
 * is read last, so what comes from the program or from the site's files stays
 * as it is: to those, only fields and taxonomies can be added.
 */
final readonly class Definitions
{
    public const string TYPE = 'type';

    public const string TAXONOMY = 'taxonomy';

    public const int VERSION = 1;

    public const int MAX_ITEMS = 100;

    /** A definition longer than this is not something made by hand. */
    private const int MAX_BYTES = 200_000;

    /** Entries looked at when counting how many have a value in a field. */
    private const int LOOKED_AT = 5000;

    private const array FOLDERS = [self::TYPE => 'content-types', self::TAXONOMY => 'taxonomies'];

    private const array SETTINGS = [
        self::TYPE => ['label', 'icon', 'hierarchical', 'public', 'url', 'supports', 'taxonomies', 'fields'],
        self::TAXONOMY => ['label', 'hierarchical', 'public', 'url', 'fields'],
    ];

    /** What can be added to a type that comes from elsewhere. */
    private const array ADDED = [self::TYPE => ['taxonomies', 'fields'], self::TAXONOMY => ['fields']];

    public function __construct(
        private SchemaRepository $schema,
        private SchemaFolders $folders,
        private EntryPaths $paths,
        private EntryService $entries,
        private ListPrefixes $lists,
        private Locales $locales,
        private PublicUrls $urls,
        private ModuleState $modules,
        private ActivityLogger $log,
    ) {}

    /** @return array<string, mixed>|null */
    public function find(string $kind, string $key): ?array
    {
        return $this->schema->ownDefinition(self::FOLDERS[$kind], $key);
    }

    /** Whether all of it was made here, not only fields added to it. */
    public function isWhole(string $kind, string $key): bool
    {
        return isset($this->find($kind, $key)['label']);
    }

    /** The type or taxonomy, also a switched-off one; null when it cannot be edited here. */
    public function item(string $kind, string $key): ContentType|Taxonomy|null
    {
        $schema = $this->schema->all();
        $item = $kind === self::TYPE ? $schema->type($key) : $schema->taxonomy($key);

        return $item instanceof ContentType && $item->access !== null ? null : $item;
    }

    /**
     * Stores definitions together, or none of them when something is wrong.
     *
     * @param  list<array{kind: string, key: string, definition: array<mixed>}>  $items
     *
     * @throws ValidationException
     */
    public function save(array $items): void
    {
        $changes = [];
        $created = [];

        foreach ($items as ['kind' => $kind, 'key' => $key, 'definition' => $given]) {
            $exists = $this->item($kind, $key) !== null;
            $isWhole = $exists ? $this->isWhole($kind, $key) : true;

            if (! $exists && $this->isTaken($kind, $key)) {
                self::fail('key_taken', ['key' => $key]);
            }

            if (! $exists && ! isset($given['label'])) {
                self::fail('nothing_to_extend', ['key' => $key]);
            }

            $definition = ['key' => $key, ...self::withoutNulls(array_intersect_key($given, array_flip(($isWhole ? self::SETTINGS : self::ADDED)[$kind])))];

            if (strlen((string) json_encode($definition)) > self::MAX_BYTES) {
                self::fail('too_long', ['key' => $key]);
            }

            $this->checkFields($kind, $key, $definition, $isWhole);

            if ($isWhole) {
                $this->checkAddress($kind, $key, $definition, $items);
            }

            // Nothing is added any more: the file is not needed either.
            $isEmpty = ! $isWhole && ($definition['fields'] ?? []) === [] && ($definition['taxonomies'] ?? []) === [];
            $changes[self::FOLDERS[$kind]][$key] = $isEmpty ? null : $definition;
            $created["{$kind}:{$key}"] = ! $exists;
        }

        $this->check($changes);
        $before = $this->state($items);
        $this->write($changes);
        $this->follow($items, $before);

        foreach ($items as ['kind' => $kind, 'key' => $key]) {
            $this->log->log($created["{$kind}:{$key}"] ? 'schema.created' : 'schema.updated', meta: ['name' => $this->item($kind, $key)->plural ?? $key]);
        }
    }

    /**
     * Only what is empty and what nothing else points to.
     *
     * @throws ValidationException
     */
    public function delete(string $kind, string $key): void
    {
        $name = $this->item($kind, $key)->plural ?? $key;
        $count = $this->count($kind, $key);

        if ($this->isWhole($kind, $key) && $count > 0) {
            self::fail($kind === self::TYPE ? 'has_entries' : 'has_terms', ['count' => (string) $count]);
        }

        $changes = [self::FOLDERS[$kind] => [$key => null]];

        // The types it was ticked at let it go; a field that chooses from it does not.
        foreach ($kind === self::TAXONOMY ? $this->schema->all()->types : [] as $type) {
            $stored = $this->find(self::TYPE, $type->key);

            $used = Value::strings($stored['taxonomies'] ?? null);

            if (in_array($key, $used, true)) {
                $stored['taxonomies'] = array_values(array_diff($used, [$key]));
                $changes[self::FOLDERS[self::TYPE]][$type->key] = isset($stored['label']) || $stored['taxonomies'] !== [] || ($stored['fields'] ?? []) !== [] ? $stored : null;
            }
        }

        $users = array_unique(array_map(fn (array $problem): string => $this->nameOfFile($problem['file']), $this->schema->problemsWith($changes)));

        if ($users !== []) {
            self::fail('in_use', ['names' => implode(', ', $users)]);
        }

        $this->write($changes);
        // A type of this name later begins switched on.
        if ($kind === self::TYPE && ! $this->modules->isTypeEnabled($key)) {
            $this->modules->setType($key, true);
        }

        event(new PublicContentChanged);
        $this->log->log('schema.deleted', meta: ['name' => $name]);
    }

    /** Its entries or terms, those in the trash too. */
    public function count(string $kind, string $key): int
    {
        return $kind === self::TYPE
            ? Entry::query()->withoutGlobalScope(Entry::SAVED)->where('type', $key)->count()
            : Term::query()->where('taxonomy', $key)->count();
    }

    /**
     * How many entries or terms would lose something with this field.
     *
     * @param  string  $path  "price", "size.width" in a group, "rows.*.name" in a repeater
     */
    public function filled(string $kind, string $key, string $path): int
    {
        $query = $kind === self::TYPE
            ? Entry::query()->where('type', $key)->select(['id', 'fields'])
            : Term::query()->where('taxonomy', $key)->select(['id', 'fields']);
        $filled = 0;

        foreach ($query->toBase()->lazyById(500)->take(self::LOOKED_AT) as $row) {
            $value = data_get(json_decode(Value::string($row->fields), true), $path);
            $filled += self::says($value) ? 1 : 0;
        }

        return $filled;
    }

    /** @return array{straqe: string, version: int, types: list<array<string, mixed>>, taxonomies: list<array<string, mixed>>} */
    public function export(): array
    {
        return ['straqe' => 'types', 'version' => self::VERSION, 'types' => $this->stored(self::TYPE), 'taxonomies' => $this->stored(self::TAXONOMY)];
    }

    /** @return list<array<string, mixed>> */
    private function stored(string $kind): array
    {
        $files = glob($this->folders->own().'/'.self::FOLDERS[$kind].'/*.json') ?: [];

        return array_values(array_filter(array_map(fn (string $file): ?array => $this->find($kind, basename($file, '.json')), $files)));
    }

    /** Also the types of the modules that are off: switched on later, they would meet. */
    private function isTaken(string $kind, string $key): bool
    {
        $schema = $this->schema->all();

        return ($kind === self::TYPE ? $schema->type($key) : $schema->taxonomy($key)) !== null
            || $this->find($kind, $key) !== null
            || (glob(app_path('*/Definitions/'.self::FOLDERS[$kind]."/{$key}.json")) ?: []) !== []
            || (glob(app_path('*/Definitions/*/'.self::FOLDERS[$kind]."/{$key}.json")) ?: []) !== [];
    }

    /** @param array<string, mixed> $definition */
    private function checkFields(string $kind, string $key, array $definition, bool $isWhole): void
    {
        $item = $this->item($kind, $key);

        if ($item === null) {
            return;
        }

        $added = array_column(self::rows($this->find($kind, $key)['fields'] ?? []), 'key');
        $new = self::fieldTypes($definition['fields'] ?? []);

        foreach ($isWhole ? [] : $item->fields as $field) {
            if (! in_array($field->key, $added, true) && isset($new[$field->key])) {
                self::fail('field_taken', ['key' => $field->key]);
            }
        }

        // What is written in it would be of another kind.
        foreach (self::fieldTypes($this->find($kind, $key)['fields'] ?? []) as $path => $type) {
            $now = $new[$path] ?? $type;

            if ($now !== $type && array_diff([$now, $type], ['text', 'textarea']) !== []) {
                self::fail('field_type', ['key' => (string) $path]);
            }
        }
    }

    /**
     * Two lists, or a list and a page, cannot be at one address.
     *
     * @param  array<string, mixed>  $definition
     * @param  list<array{kind: string, key: string, definition: array<mixed>}>  $items  what is saved together
     */
    private function checkAddress(string $kind, string $key, array $definition, array $items): void
    {
        if (($definition['public'] ?? true) !== true) {
            return;
        }

        $prefix = ContentType::prefix($definition);

        if ($prefix === '') {
            self::fail('no_address', []);
        }

        if ($this->paths->isReserved($prefix) || $this->paths->isReserved(explode('/', $prefix)[1])) {
            self::fail('address_reserved', ['address' => $prefix]);
        }

        $schema = $this->schema->all();

        foreach ([[self::TYPE, $schema->types], [self::TAXONOMY, $schema->taxonomies]] as [$otherKind, $others]) {
            foreach ($others as $other) {
                if ($other->public && $other->urlPrefix === $prefix && [$otherKind, $other->key] !== [$kind, $key]
                    && ! array_any($items, fn (array $item): bool => $item['kind'] === $otherKind && $item['key'] === $other->key)) {
                    self::fail('address_taken', ['address' => $prefix, 'name' => $other->plural]);
                }
            }
        }

        foreach ($items as $item) {
            if ([$item['kind'], $item['key']] !== [$kind, $key] && isset($item['definition']['label']) && ($item['definition']['public'] ?? true) === true
                && ContentType::prefix(self::withoutNulls($item['definition'])) === $prefix) {
                self::fail('address_taken', ['address' => $prefix, 'name' => $item['key']]);
            }
        }

        $isNew = ($this->item($kind, $key)->urlPrefix ?? null) !== $prefix;
        $page = $isNew ? Entry::query()->where('locale', $this->locales->default())->where('path', $prefix)->value('title') : null;

        if (is_string($page)) {
            self::fail('address_page', ['address' => $prefix, 'name' => $page]);
        }
    }

    /**
     * The same check as for the files, with these in their place.
     *
     * @param  array<string, array<string, array<string, mixed>|null>>  $changes
     */
    private function check(array $changes): void
    {
        $problems = $this->schema->problemsWith($changes);

        if ($problems !== []) {
            $isOne = count(array_unique(array_column($problems, 'file'))) === 1;

            throw ValidationException::withMessages(['definition' => array_values(array_unique(array_map(
                fn (array $problem): string => $isOne ? $problem['message'] : "{$problem['file']}: {$problem['message']}",
                $problems,
            )))]);
        }
    }

    /** @param array<string, array<string, array<string, mixed>|null>> $changes */
    private function write(array $changes): void
    {
        foreach ($changes as $folder => $definitions) {
            $path = "{$this->folders->own()}/{$folder}";
            File::ensureDirectoryExists($path, 0700);

            foreach ($definitions as $key => $definition) {
                if ($definition === null) {
                    File::delete("{$path}/{$key}.json");

                    continue;
                }

                // Written beside and renamed, so a request never reads half a file.
                $temporary = "{$path}/{$key}.".bin2hex(random_bytes(4));
                File::put($temporary, json_encode($definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
                rename($temporary, "{$path}/{$key}.json");
            }
        }

        $this->schema->refresh();
    }

    /**
     * What the addresses and the search tables depend on.
     *
     * @param  list<array{kind: string, key: string, definition: array<mixed>}>  $items
     * @return array<string, array{public: bool, prefixes: array<string, string>, indexed: list<string>}>
     */
    private function state(array $items): array
    {
        $state = [];

        foreach ($items as ['kind' => $kind, 'key' => $key]) {
            $item = $this->item($kind, $key);

            if ($item !== null) {
                $prefixes = [];

                foreach ($this->locales->all() as $locale) {
                    $prefixes[$locale] = $this->lists->for($item, $locale);
                }

                $state["{$kind}:{$key}"] = [
                    'public' => $item->public,
                    'prefixes' => $prefixes,
                    'indexed' => $item instanceof ContentType ? array_keys($item->indexedFields()) : [],
                ];
            }
        }

        return $state;
    }

    /**
     * The entries that are there already follow the new definition.
     *
     * @param  list<array{kind: string, key: string, definition: array<mixed>}>  $items
     * @param  array<string, array{public: bool, prefixes: array<string, string>, indexed: list<string>}>  $before
     */
    private function follow(array $items, array $before): void
    {
        $reindex = false;

        foreach ($this->state($items) as $id => $now) {
            [$kind, $key] = explode(':', $id, 2);
            $old = $before[$id] ?? null;
            $item = $this->item($kind, $key);

            if ($old === null) {
                // Content of a type that was missing until now needs its rows too.
                $reindex = $reindex || ($kind === self::TYPE && $this->count($kind, $key) > 0);

                continue;
            }

            if ($old['public'] && ! $now['public'] && $kind === self::TYPE) {
                // At once: nobody should reach them until the cron gets there.
                Entry::query()->withoutGlobalScope(Entry::SAVED)->where('type', $key)->toBase()->update(['path' => null]);
            }

            if ($old['public'] && $now['public']) {
                foreach ($now['prefixes'] as $locale => $prefix) {
                    if ($prefix === $old['prefixes'][$locale]) {
                        continue;
                    }

                    if ($item instanceof ContentType) {
                        $this->entries->reprefix($item, $locale);
                    }

                    event(new ListPrefixChanged($this->urls->to($old['prefixes'][$locale], $locale), $this->urls->to($prefix, $locale)));
                }
            }

            $reindex = $reindex || (! $old['public'] && $now['public']) || $old['indexed'] !== $now['indexed'];
        }

        if ($reindex) {
            ReindexContent::dispatch();
        }

        event(new PublicContentChanged);
    }

    private function nameOfFile(string $file): string
    {
        [$folder, $name] = [dirname($file), basename($file, '.json')];

        return $this->item($folder === self::FOLDERS[self::TYPE] ? self::TYPE : self::TAXONOMY, $name)->plural ?? $name;
    }

    /** @return array<string, string> the type of each field by its dotted key */
    private static function fieldTypes(mixed $fields, string $path = ''): array
    {
        $types = [];

        foreach (self::rows($fields) as $field) {
            if (is_string($field['key'] ?? null) && is_string($field['type'] ?? null)) {
                $types[$path.$field['key']] = $field['type'];
                $types = [...$types, ...self::fieldTypes($field['fields'] ?? [], "{$path}{$field['key']}.")];
            }
        }

        return $types;
    }

    /** @return list<array<mixed>> */
    private static function rows(mixed $rows): array
    {
        return is_array($rows) ? array_values(array_filter($rows, is_array(...))) : [];
    }

    /**
     * An empty input arrives as null: the setting is simply not there.
     *
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    private static function withoutNulls(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if ($value !== null) {
                $clean[$key] = is_array($value) ? self::withoutNulls($value) : $value;
            }
        }

        /** @var array<string, mixed> */
        return array_is_list($data) ? array_values($clean) : $clean;
    }

    private static function says(mixed $value): bool
    {
        return is_array($value) ? array_any($value, self::says(...)) : ! in_array($value, [null, '', false], true);
    }

    /** @param array<string, string> $replace */
    private static function fail(string $message, array $replace): never
    {
        throw ValidationException::withMessages(['definition' => __("schema.own.{$message}", $replace)]);
    }
}
