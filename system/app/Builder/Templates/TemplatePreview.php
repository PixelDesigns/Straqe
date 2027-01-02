<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Builder\Blocks\BuilderSections;
use App\Content\Fields\TextElements;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Content\Views\TypeViews;
use App\Core\System\Value;

/**
 * A content type's template in the builder: what its elements can show
 * (the sources) and how it looks with one entry of the type (the sample).
 */
final readonly class TemplatePreview
{
    private const int SAMPLES = 50;

    public function __construct(private SchemaRepository $schema, private DynamicData $data, private TypeViews $views) {}

    /** The content type an entry's template is for, if it names one that exists. */
    public function typeOf(Entry $template): ?ContentType
    {
        $key = $template->fields['for_type'] ?? null;

        return $template->type === BuilderSections::TYPE_TEMPLATE && is_string($key) && ! self::isArchive($template) ? $this->schema->get()->type($key) : null;
    }

    public static function isArchive(Entry $template): bool
    {
        return ($template->fields['kind'] ?? 'single') === 'archive';
    }

    /**
     * A list template in the builder: what it lists, shown like its first
     * page (a taxonomy's: like its first term's).
     *
     * @return array{label: string, list: ListContext, data: array<string, array{kind: string, value: string}>}|null
     */
    public function archive(Entry $template): ?array
    {
        $key = $template->fields['for_type'] ?? null;

        if ($template->type !== BuilderSections::TYPE_TEMPLATE || ! self::isArchive($template) || ! is_string($key)) {
            return null;
        }

        $schema = $this->schema->get();
        $pages = fn (string $base): \Closure => fn (int $number): string => $number === 1 ? $base : "{$base}/oldal/{$number}";

        if (str_starts_with($key, 'taxonomy:')) {
            $taxonomy = $schema->taxonomy(substr($key, 9));

            if ($taxonomy === null) {
                return null;
            }

            $types = array_values(array_map(fn (ContentType $type): string => $type->key, array_filter($schema->types, fn (ContentType $type): bool => $type->public && in_array($taxonomy->key, $type->taxonomies, true))));
            $term = Term::query()->where('taxonomy', $taxonomy->key)->orderBy('name')->first();
            $base = rtrim($taxonomy->urlPrefix, '/').'/'.($term === null ? '' : $term->slug);

            return [
                'label' => $taxonomy->plural,
                'list' => new ListContext($types, $pages($base), termId: $term?->id),
                'data' => $this->listData($types, $term === null ? $taxonomy->plural : $term->name, $base, (string) $term?->description, $term?->id),
            ];
        }

        $type = $schema->type($key);

        if ($type === null) {
            return null;
        }

        $base = rtrim($type->urlPrefix, '/');

        return ['label' => $type->plural, 'list' => new ListContext([$type->key], $pages($base)), 'data' => $this->listData([$type->key], $type->plural, $base, '')];
    }

    /**
     * @param  list<string>  $types
     * @return list<array{key: string, label: string, kind: string}> what a list template can show of its list
     */
    public function listSources(array $types): array
    {
        return [
            ['key' => 'title', 'label' => (string) __('builder.dynamic.list_title'), 'kind' => 'text'],
            ['key' => 'url', 'label' => (string) __('builder.dynamic.url'), 'kind' => 'url'],
            ['key' => 'description', 'label' => (string) __('builder.dynamic.description'), 'kind' => 'text'],
            ...($this->views->ofList($types)?->listSources() ?? []),
        ];
    }

    /**
     * @param  list<string>  $types
     * @return array<string, array{kind: string, value: string}>
     */
    private function listData(array $types, string $title, string $url, string $description, ?string $termId = null): array
    {
        $view = $this->views->ofList($types);

        return [
            'title' => ['kind' => 'text', 'value' => $title],
            'url' => ['kind' => 'url', 'value' => $url],
            'description' => ['kind' => 'text', 'value' => $description],
            ...($view === null ? [] : $view->listValues($url, $termId, $view->listing([]))),
        ];
    }

    /**
     * @return array{type: string, typeLabel: string, sources: list<array{key: string, label: string, kind: string}>, samples: list<array{id: string, title: string}>}|null
     */
    public function describe(Entry $template): ?array
    {
        $archive = $this->archive($template);

        if ($archive !== null) {
            return ['type' => Value::string($template->fields['for_type']), 'typeLabel' => $archive['label'], 'sources' => $this->listSources($archive['list']->types), 'samples' => []];
        }

        $type = $this->typeOf($template);

        if ($type === null) {
            return null;
        }

        $samples = Entry::query()->where('type', $type->key)->whereNot('status', EntryStatus::Trash)
            ->orderByDesc('updated_at')->limit(self::SAMPLES)->get(['id', 'title'])
            ->map(fn (Entry $entry): array => ['id' => $entry->id, 'title' => $entry->title])->all();

        return [
            'type' => $type->key,
            'typeLabel' => $type->singular,
            'sources' => $this->data->sources($type),
            'samples' => array_values($samples),
        ];
    }

    /**
     * The values and the own tree of one entry of the template's type; the
     * latest one when none is named.
     *
     * @return array{id: string|null, data: array<string, array{kind: string, value: string}>, content: list<array<string, mixed>>}
     */
    public function sample(Entry $template, ?string $entryId): array
    {
        $archive = $this->archive($template);

        if ($archive !== null) {
            return ['id' => null, 'data' => $archive['data'], 'content' => []];
        }

        $type = $this->typeOf($template);
        $entry = $type === null ? null : Entry::query()->where('type', $type->key)->whereNot('status', EntryStatus::Trash)
            ->when($entryId !== null, fn ($query) => $query->whereKey($entryId), fn ($query) => $query->orderByDesc('updated_at'))
            ->first();

        if ($type === null || $entry === null) {
            return ['id' => null, 'data' => [], 'content' => []];
        }

        /** @var list<array<string, mixed>> $content */
        $content = $type->supports('builder') ? ($entry->blocks ?? []) : [];

        // An element inside its text (D-175) is drawn only on the page: the canvas marks its place.
        $values = array_map(fn (array $value): array => $value['kind'] === 'html'
            ? [...$value, 'value' => TextElements::map($value['value'], fn (): string => '<aside data-callout="info" role="note"><p>'.e(__('builder.text_element')).'</p></aside>')]
            : $value, $this->data->values($entry, $type));

        return ['id' => $entry->id, 'data' => $values, 'content' => $content];
    }
}
