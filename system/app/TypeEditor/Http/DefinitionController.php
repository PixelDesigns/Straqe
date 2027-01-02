<?php

declare(strict_types=1);

namespace App\TypeEditor\Http;

use App\Content\Fields\FieldTypes;
use App\Content\Schema\ContentType;
use App\Content\Schema\FieldDefinition;
use App\Content\Schema\SchemaRepository;
use App\Content\Schema\Taxonomy;
use App\Core\System\Value;
use App\TypeEditor\Definitions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Developer → Content types: making and changing them in the admin (D-185). */
final readonly class DefinitionController
{
    private const string KEY = '/^[a-z][a-z0-9_-]{0,39}$/D';

    public function __construct(private Definitions $definitions, private SchemaRepository $schema, private FieldTypes $fieldTypes) {}

    public function create(string $kind): Response
    {
        return $this->form($kind, null);
    }

    public function edit(string $kind, string $key): Response
    {
        return $this->form($kind, $this->definitions->item($kind, $key) ?? abort(404));
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $key = Value::string($request->validate(['key' => ['required', 'string', 'regex:'.self::KEY]], attributes: ['key' => __('schema.own.key')])['key']);
        $input = $this->input($request);

        // Somebody else's of the same name is not changed by making a new one.
        if ($this->definitions->item($kind, $key) !== null) {
            return back()->withErrors(['definition' => __('schema.own.key_taken', ['key' => $key])]);
        }

        $this->definitions->save([['kind' => $kind, 'key' => $key, 'definition' => $input], ...$this->attached($request, $kind, $key)]);

        return $this->done('schema.own.saved', $kind, $key);
    }

    public function update(Request $request, string $kind, string $key): RedirectResponse
    {
        abort_if($this->definitions->item($kind, $key) === null, 404);
        $this->definitions->save([['kind' => $kind, 'key' => $key, 'definition' => $this->input($request)], ...$this->attached($request, $kind, $key)]);

        return $this->done('schema.own.saved', $kind, $key);
    }

    public function destroy(string $kind, string $key): RedirectResponse
    {
        abort_if($this->definitions->find($kind, $key) === null, 404);
        $this->definitions->delete($kind, $key);

        return $this->done('schema.own.deleted');
    }

    /** How many entries have something in a field that is about to go. */
    public function filled(Request $request, string $kind, string $key): JsonResponse
    {
        abort_if($this->definitions->item($kind, $key) === null, 404);
        $path = Value::string($request->validate(['field' => ['required', 'string', 'max:200', 'regex:/^[a-z][a-z0-9_]*(\.(\*|[a-z][a-z0-9_]*))*$/D']])['field']);

        return response()->json(['count' => $this->definitions->filled($kind, $key, $path)]);
    }

    public function export(): StreamedResponse
    {
        $data = $this->definitions->export();

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'straqe-types.json',
            ['Content-Type' => 'application/json'],
        );
    }

    /** The browser reads the file and sends what was ticked. */
    public function import(Request $request): RedirectResponse
    {
        $items = $request->validate([
            'items' => ['required', 'array', 'list', 'max:'.Definitions::MAX_ITEMS],
            'items.*.kind' => ['required', Rule::in([Definitions::TYPE, Definitions::TAXONOMY])],
            'items.*.definition' => ['required', 'array'],
            'items.*.definition.key' => ['required', 'string', 'regex:'.self::KEY],
        ])['items'];
        $definitions = [];

        foreach (Value::rows($items) as $index => $item) {
            $definitions[] = [
                'kind' => Value::string($item['kind']),
                'key' => Value::string(data_get($item, 'definition.key')),
                // As it came: the rules above only let the key through.
                'definition' => (array) $request->input("items.{$index}.definition"),
            ];
        }

        $this->definitions->save($definitions);

        return $this->done('schema.own.imported');
    }

    /** @return array<mixed> */
    private function input(Request $request): array
    {
        $request->validate(['definition' => ['required', 'array']]);

        return (array) $request->input('definition');
    }

    /**
     * A taxonomy says which types it belongs to; it is written into the types.
     *
     * @return list<array{kind: string, key: string, definition: array<mixed>}>
     */
    private function attached(Request $request, string $kind, string $key): array
    {
        if ($kind !== Definitions::TAXONOMY) {
            return [];
        }

        $wanted = Value::strings($request->validate(['types' => ['present', 'array', 'list'], 'types.*' => ['string', 'max:40']])['types']);
        $items = [];

        foreach ($this->schema->all()->types as $type) {
            $stored = $this->definitions->find(Definitions::TYPE, $type->key) ?? [];
            $own = array_values(array_filter((array) ($stored['taxonomies'] ?? []), is_string(...)));
            // One from the files has it whatever is ticked here.
            $has = in_array($key, $own, true) || in_array($key, $type->taxonomies, true);

            if ($type->access !== null || $has === in_array($type->key, $wanted, true)) {
                continue;
            }

            $now = $has ? array_values(array_diff($own, [$key])) : [...$own, $key];

            if ($now !== $own) {
                $items[] = ['kind' => Definitions::TYPE, 'key' => $type->key, 'definition' => [...$stored, 'taxonomies' => $now]];
            }
        }

        return $items;
    }

    private function form(string $kind, ContentType|Taxonomy|null $item): Response
    {
        $schema = $this->schema->all();
        $own = $item === null ? null : $this->definitions->find($kind, $item->key);
        $added = array_column(array_filter((array) ($own['fields'] ?? []), is_array(...)), 'key');
        $types = array_filter($schema->types, fn (ContentType $type): bool => $type->access === null);

        return Inertia::render('schema/Edit', [
            'kind' => $kind,
            'item' => $item === null ? null : [
                'key' => $item->key,
                'name' => $item->plural,
                'whole' => $this->definitions->isWhole($kind, $item->key),
                'definition' => (object) ($own ?? []),
                'count' => $this->definitions->count($kind, $item->key),
                // What the program or the files of the site give it: shown, not changed here.
                'fixed' => [
                    'fields' => array_values(array_map(
                        fn (FieldDefinition $field): array => ['key' => $field->key, 'label' => $field->label, 'type' => $field->type],
                        array_filter($item->fields, fn (FieldDefinition $field): bool => ! in_array($field->key, $added, true)),
                    )),
                    'taxonomies' => $item instanceof ContentType ? array_values(array_diff($item->taxonomies, Value::strings($own['taxonomies'] ?? null))) : [],
                ],
            ],
            'fieldTypes' => array_map(fn (string $name): array => [
                'name' => $name,
                'indexable' => $this->fieldTypes->find($name)?->isIndexable() ?? false,
            ], $this->fieldTypes->names()),
            'types' => array_values(array_map(fn (ContentType $type): array => [
                'key' => $type->key,
                'label' => $type->plural,
                // Has the taxonomy being edited: by a file, or by what was set here.
                'has' => $item instanceof Taxonomy && in_array($item->key, $type->taxonomies, true),
                'fixed' => $item instanceof Taxonomy && in_array($item->key, $type->taxonomies, true)
                    && ! in_array($item->key, (array) ($this->definitions->find(Definitions::TYPE, $type->key)['taxonomies'] ?? []), true),
            ], $types)),
            'taxonomies' => array_values(array_map(fn (Taxonomy $taxonomy): array => ['key' => $taxonomy->key, 'label' => $taxonomy->plural], $schema->taxonomies)),
        ]);
    }

    private function done(string $message, ?string $kind = null, ?string $key = null): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return $kind === null ? redirect()->route('schema.show') : redirect()->route('schema.own.edit', [$kind, $key]);
    }
}
