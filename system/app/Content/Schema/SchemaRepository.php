<?php

declare(strict_types=1);

namespace App\Content\Schema;

use App\Core\Language\AdminLanguage;
use App\Core\Modules\ModuleState;
use App\Core\System\Value;
use Illuminate\Contracts\Cache\Repository;
use JsonException;

/**
 * Reads the definitions from the files: the built-in ones first, then those of
 * the site. A site file with the key of a built-in type extends it. A broken
 * file is left out and reported, the others keep working.
 */
final class SchemaRepository
{
    private const string CACHE_KEY = 'cms.schema';

    /** @var array<string, Schema> by language: the labels are in it */
    private array $schemas = [];

    /** @var array<string, array{string, Schema}> the full schema with its fingerprint, by language */
    private array $loaded = [];

    /** @param string $sitePath folder with the "schema" directory of the site */
    public function __construct(
        private readonly Repository $cache,
        private readonly SchemaValidator $validator,
        private readonly string $sitePath,
        private readonly SchemaFolders $folders = new SchemaFolders,
        private readonly ?ModuleState $modules = null,
    ) {}

    /** Without the content types that are switched off, and the taxonomies only they used. */
    public function get(): Schema
    {
        return $this->schemas[app()->getLocale()] ??= $this->withoutDisabled($this->load());
    }

    /** Everything defined, also what is switched off (for the Modules page). */
    public function all(): Schema
    {
        return $this->load();
    }

    /** Where a type comes from: "core", "module" or "site". */
    public function origin(string $typeKey): string
    {
        foreach ([[$this->builtInPath()], $this->folders->all(), [$this->sitePath.'/schema', ...array_filter([$this->folders->own()])]] as $index => $roots) {
            foreach ($roots as $root) {
                if (is_file("{$root}/content-types/{$typeKey}.json")) {
                    return ['core', 'module', 'site'][$index];
                }
            }
        }

        return 'site';
    }

    /**
     * What was made in the admin, as it is stored: a whole definition, or only
     * the fields and taxonomies added to one that comes from elsewhere.
     *
     * @return array<string, mixed>|null
     */
    public function ownDefinition(string $folder, string $key): ?array
    {
        $file = "{$this->folders->own()}/{$folder}/{$key}.json";
        $data = $this->folders->own() !== null && is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        /** @var array<string, mixed>|null */
        return is_array($data) ? $data : null;
    }

    /**
     * What would be wrong if the definitions made in the admin were these:
     * only what is not wrong already.
     *
     * @param  array<string, array<string, array<string, mixed>|null>>  $changes  by folder and key; null for one that goes away
     * @return list<array{file: string, message: string}>
     */
    public function problemsWith(array $changes): array
    {
        $before = $this->load()->problems;

        return array_values(array_filter($this->read($changes)['problems'], fn (array $problem): bool => ! in_array($problem, $before, true)));
    }

    /** The type of the site that is on and lives at this address. */
    public function siteTypeAt(string $address): ?ContentType
    {
        return array_find($this->get()->types, fn (ContentType $type): bool => $type->public && $type->urlPrefix === $address && $this->origin($type->key) === 'site');
    }

    private function withoutDisabled(Schema $schema): Schema
    {
        $disabled = $this->modules?->disabledTypes() ?? [];
        $disabled = [...$disabled, ...$this->overruled(array_diff_key($schema->types, array_flip($disabled)))];

        if ($disabled === []) {
            return $schema;
        }

        $types = array_diff_key($schema->types, array_flip($disabled));
        $used = array_merge([], ...array_values(array_map(fn (ContentType $type): array => $type->taxonomies, $types)));
        $usedByDisabled = array_merge([], ...array_values(array_map(fn (ContentType $type): array => $type->taxonomies, array_intersect_key($schema->types, array_flip($disabled)))));
        $taxonomies = array_filter(
            $schema->taxonomies,
            fn (Taxonomy $taxonomy): bool => in_array($taxonomy->key, $used, true) || ! in_array($taxonomy->key, $usedByDisabled, true),
        );

        return new Schema($types, $taxonomies, $schema->problems);
    }

    /**
     * Two types cannot share an address: the site's own goes before that of a
     * module (its own "references" were there before the Projects module).
     *
     * @param  array<string, ContentType>  $types
     * @return list<string>
     */
    private function overruled(array $types): array
    {
        $byAddress = [];

        foreach ($types as $type) {
            if ($type->public && $type->urlPrefix !== '') {
                $byAddress[$type->urlPrefix][] = $type->key;
            }
        }

        $overruled = [];

        foreach (array_filter($byAddress, fn (array $keys): bool => count($keys) > 1) as $keys) {
            $origins = array_combine($keys, array_map($this->origin(...), $keys));

            if (in_array('site', $origins, true)) {
                array_push($overruled, ...array_keys($origins, 'module', true));
            }
        }

        return $overruled;
    }

    /**
     * Like all(), without looking at the files again once they are read:
     * for names, which a page of the admin asks for one by one.
     */
    public function known(): Schema
    {
        return $this->loaded[app()->getLocale()][1] ?? $this->all();
    }

    public function refresh(): void
    {
        $this->schemas = [];
        $this->loaded = [];

        foreach (array_keys(AdminLanguage::ALL) as $language) {
            $this->cache->forget(self::CACHE_KEY.".{$language}");
        }
    }

    private function load(): Schema
    {
        $fingerprint = $this->fingerprint();

        $locale = app()->getLocale();

        if (($this->loaded[$locale][0] ?? null) === $fingerprint) {
            return $this->loaded[$locale][1];
        }

        // The problems found are in the reader's language too.
        $key = self::CACHE_KEY.'.'.(AdminLanguage::has($locale) ? $locale : 'en');

        /** @var array{fingerprint: string, types: array<string, array<string, mixed>>, taxonomies: array<string, array<string, mixed>>, problems: list<array{file: string, message: string}>}|null $cached */
        $cached = $this->cache->get($key);

        if (! is_array($cached) || $cached['fingerprint'] !== $fingerprint) {
            $cached = ['fingerprint' => $fingerprint, ...$this->read()];
            $this->cache->forever($key, $cached);
        }

        $schema = new Schema(
            array_map(ContentType::from(...), $cached['types']),
            array_map(Taxonomy::from(...), $cached['taxonomies']),
            $cached['problems'],
        );
        $this->loaded[$locale] = [$fingerprint, $schema];

        return $schema;
    }

    /**
     * @param  array<string, array<string, array<string, mixed>|null>>  $changes  see problemsWith()
     * @return array{types: array<string, array<string, mixed>>, taxonomies: array<string, array<string, mixed>>, problems: list<array{file: string, message: string}>}
     */
    private function read(array $changes = []): array
    {
        $problems = [];
        $types = $this->readFolder('content-types', $this->validator->contentType(...), $problems, $changes['content-types'] ?? []);
        $taxonomies = $this->readFolder('taxonomies', $this->validator->taxonomy(...), $problems, $changes['taxonomies'] ?? []);

        foreach ($types as $key => $type) {
            // These are reported too, but the rest of the type stays usable.
            /** @var list<string> $wanted */
            $wanted = $type['taxonomies'] ?? [];
            $types[$key]['taxonomies'] = array_values(array_intersect($wanted, array_keys($taxonomies)));

            foreach (array_diff($wanted, array_keys($taxonomies)) as $missing) {
                $problems[] = ['file' => "content-types/{$key}.json", 'message' => (string) __('schema.unknown_taxonomy', ['key' => $missing])];
            }

            /** @var list<array<string, mixed>> $fields */
            $fields = $this->withOptionalTargets(Value::rows($type['fields'] ?? null), array_keys($types));
            $types[$key]['fields'] = $fields;

            foreach ($this->references($fields) as [$name, $kind, $target]) {
                if (! array_key_exists($target, $kind === 'relation' ? $types : $taxonomies)) {
                    $problems[] = ['file' => "content-types/{$key}.json", 'message' => (string) __("schema.unknown_{$kind}_target", ['at' => $name, 'key' => $target])];
                }

                if ($kind === 'terms' && in_array($target, $wanted, true)) {
                    $problems[] = ['file' => "content-types/{$key}.json", 'message' => (string) __('schema.taxonomy_twice', ['at' => $name, 'key' => $target])];
                }
            }
        }

        return compact('types', 'taxonomies', 'problems');
    }

    /**
     * @param  callable(array<mixed>, string): list<string>  $validate
     * @param  list<array{file: string, message: string}>  $problems
     * @param  array<string, array<string, mixed>|null>  $changes
     * @return array<string, array<string, mixed>>
     */
    private function readFolder(string $folder, callable $validate, array &$problems, array $changes): array
    {
        $definitions = [];

        foreach ($this->roots() as $root) {
            $isOwn = $root === $this->folders->own();
            $names = array_map(fn (string $file): string => basename($file, '.json'), $this->files("{$root}/{$folder}"));

            foreach ($isOwn ? array_unique([...$names, ...array_map(strval(...), array_keys($changes))]) : $names as $name) {
                try {
                    $data = $isOwn && array_key_exists($name, $changes)
                        ? $changes[$name]
                        : json_decode((string) file_get_contents("{$root}/{$folder}/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);
                } catch (JsonException $exception) {
                    $problems[] = ['file' => "{$folder}/{$name}.json", 'message' => (string) __('schema.bad_json', ['reason' => $exception->getMessage()])];

                    continue;
                }

                // Taken away, or fields for a type whose module is off now: they wait for it.
                if ($isOwn && ($data === null || (is_array($data) && ! isset($data['label']) && ! isset($definitions[$name])))) {
                    continue;
                }

                if (! is_array($data)) {
                    $problems[] = ['file' => "{$folder}/{$name}.json", 'message' => (string) __('schema.not_an_object', ['at' => '{}'])];

                    continue;
                }

                if (isset($definitions[$name])) {
                    if ($isOwn && is_array($data['taxonomies'] ?? null) && is_array($definitions[$name]['taxonomies'] ?? null)) {
                        $data['taxonomies'] = array_values(array_unique([...Value::strings($definitions[$name]['taxonomies']), ...Value::strings($data['taxonomies'])]));
                    }

                    $data = $this->extend($definitions[$name], $data);
                }

                $found = $validate($data, $name);

                foreach ($found as $message) {
                    $problems[] = ['file' => "{$folder}/{$name}.json", 'message' => $message];
                }

                if ($found === []) {
                    /** @var array<string, mixed> $data */
                    $definitions[$name] = $data;
                }
            }
        }

        return $definitions;
    }

    /**
     * The site's settings win. Fields with the same key are replaced in their
     * place, new ones go to the end.
     *
     * @param  array<string, mixed>  $base
     * @param  array<mixed>  $site
     * @return array<mixed>
     */
    private function extend(array $base, array $site): array
    {
        if (! is_array($site['fields'] ?? null) || ! is_array($base['fields'] ?? null)) {
            return [...$base, ...$site];
        }

        $fields = array_column($base['fields'], null, 'key');

        foreach ($site['fields'] as $field) {
            $key = is_array($field) ? ($field['key'] ?? null) : null;

            if (is_string($key)) {
                $fields[$key] = $field;
            } else {
                $fields[] = $field;
            }
        }

        return [...$base, ...$site, 'fields' => array_values($fields)];
    }

    /**
     * A relation may also name types of other modules ("also"): those are linked
     * only while they exist, so a switched-off module is not a mistake.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  list<string>  $types
     * @return list<array<string, mixed>>
     */
    private function withOptionalTargets(array $fields, array $types): array
    {
        foreach ($fields as $index => $field) {
            if ($field['type'] === 'relation' && array_key_exists('also', $field)) {
                $fields[$index]['to'] = array_values(array_unique([...Value::strings((array) $field['to']), ...array_intersect(Value::strings((array) $field['also']), $types)]));
                unset($fields[$index]['also']);
            } elseif (is_array($field['fields'] ?? null)) {
                /** @var list<array<string, mixed>> $nested */
                $nested = $field['fields'];
                $fields[$index]['fields'] = $this->withOptionalTargets($nested, $types);
            }
        }

        return $fields;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return list<array{string, string, string}> name, field type, target
     */
    private function references(array $fields, string $path = ''): array
    {
        $found = [];

        foreach ($fields as $field) {
            $name = $path.Value::string($field['key']);

            if ($field['type'] === 'relation') {
                foreach ((array) $field['to'] as $target) {
                    $found[] = [$name, 'relation', Value::string($target)];
                }
            } elseif ($field['type'] === 'terms') {
                $found[] = [$name, 'terms', Value::string($field['taxonomy'])];
            } elseif (is_array($field['fields'] ?? null)) {
                /** @var list<array<string, mixed>> $nested */
                $nested = $field['fields'];
                $found = [...$found, ...$this->references($nested, $name.'.')];
            }
        }

        return $found;
    }

    /** Changes whenever a file is added, removed or saved. */
    private function fingerprint(): string
    {
        $parts = [];

        foreach ($this->roots() as $root) {
            foreach (['content-types', 'taxonomies'] as $folder) {
                foreach ($this->files("{$root}/{$folder}") as $file) {
                    $parts[] = $file.filemtime($file).filesize($file);
                }
            }
        }

        // The validator itself may have learned something new in an update.
        return hash('xxh128', implode('|', $parts).@filemtime(__DIR__.'/SchemaValidator.php'));
    }

    /** @return list<string> */
    private function files(string $folder): array
    {
        return is_dir($folder) ? (glob($folder.'/*.json') ?: []) : [];
    }

    /** @return list<string> */
    private function roots(): array
    {
        return [$this->builtInPath(), ...$this->folders->all(), $this->sitePath.'/schema', ...array_filter([$this->folders->own()])];
    }

    private function builtInPath(): string
    {
        return dirname(__DIR__).'/Definitions';
    }
}
