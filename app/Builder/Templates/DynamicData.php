<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Content\Fields\FieldTypes;
use App\Content\Fields\ReferenceField;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\FieldDefinition;
use App\Content\Schema\SchemaRepository;
use App\Content\Views\TypeViews;
use App\Core\Settings\SiteTime;

/**
 * What the elements of a content type's template can show of an entry:
 * its title, address, date, author, terms and fields. A setting refers to
 * one as {"dynamic": "fields.ugyfel"}; the renderers look it up by key.
 *
 * Kinds: text (shown as text), html (cleaned rich text), media (a file id),
 * gallery (the file ids of a field of several, with commas),
 * url (an address for links), module (HTML drawn by a module, for its own
 * elements; TypeView).
 */
final readonly class DynamicData
{
    public const string KEY = '/^(title|url|published_at|excerpt|author|description|(fields|terms|shop)\.[a-z][a-z0-9_]{0,39})$/';

    private const array TEXT_FIELDS = ['text', 'textarea', 'email', 'number', 'select', 'toggle', 'color', 'date', 'datetime', 'relation', 'terms', 'content_types'];

    public function __construct(private FieldTypes $fieldTypes, private SchemaRepository $schema, private SiteTime $time, private PublicUrls $urls, private TypeViews $views) {}

    /**
     * @param  bool  $whole  false for one of a list
     * @return list<array{key: string, label: string, kind: string}>
     */
    public function sources(ContentType $type, bool $whole = true): array
    {
        $sources = [
            ['key' => 'title', 'label' => __('builder.dynamic.title'), 'kind' => 'text'],
            ['key' => 'url', 'label' => __('builder.dynamic.url'), 'kind' => 'url'],
            ['key' => 'published_at', 'label' => __('builder.dynamic.published_at'), 'kind' => 'text'],
            ['key' => 'excerpt', 'label' => __('builder.dynamic.excerpt'), 'kind' => 'text'],
        ];

        if ($type->supports('author')) {
            $sources[] = ['key' => 'author', 'label' => __('builder.dynamic.author'), 'kind' => 'text'];
        }

        foreach ($type->taxonomies as $key) {
            $taxonomy = $this->schema->get()->taxonomy($key);

            if ($taxonomy !== null) {
                $sources[] = ['key' => "terms.{$key}", 'label' => $taxonomy->plural, 'kind' => 'text'];
            }
        }

        foreach ($type->fields as $field) {
            $kind = self::kind($field);

            if ($kind !== null) {
                $sources[] = ['key' => "fields.{$field->key}", 'label' => $field->label, 'kind' => $kind];
            }
        }

        // What a module knows of it: the price of a product.
        $sources = [...$sources, ...($this->views->of($type->key)?->sources($whole) ?? [])];

        /** @var list<array{key: string, label: string, kind: string}> */
        return array_map(fn (array $source): array => [...$source, 'label' => (string) $source['label']], $sources);
    }

    /**
     * @param  bool  $whole  false for one of a list
     * @return array<string, array{kind: string, value: string}> the values of one entry, by key
     */
    public function values(Entry $entry, ContentType $type, bool $whole = true): array
    {
        $values = [
            'title' => ['kind' => 'text', 'value' => $entry->title],
            'url' => ['kind' => 'url', 'value' => $this->urls->entry($entry) ?? ''],
            'published_at' => ['kind' => 'text', 'value' => $entry->published_at === null ? '' : $this->local($entry->published_at, withTime: false)],
            'excerpt' => ['kind' => 'text', 'value' => self::excerpt($entry)],
        ];

        if ($type->supports('author')) {
            $values['author'] = ['kind' => 'text', 'value' => (string) $entry->author?->name];
        }

        if ($type->taxonomies !== []) {
            // Ordered by the database: PHP would put the Hungarian letters elsewhere.
            $entry->loadMissing(['terms' => fn ($terms) => $terms->orderBy('name')]);
        }

        foreach ($type->taxonomies as $key) {
            $values["terms.{$key}"] = ['kind' => 'text', 'value' => $entry->terms->where('taxonomy', $key)->pluck('name')->implode(', ')];
        }

        $fields = $entry->fields;

        foreach ($type->fields as $field) {
            $kind = self::kind($field);

            if ($kind !== null) {
                $values["fields.{$field->key}"] = ['kind' => $kind, 'value' => $this->value($field, $kind, $fields[$field->key] ?? null)];
            }
        }

        return [...$values, ...($this->views->of($type->key)?->values($entry, $whole) ?? [])];
    }

    private static function kind(FieldDefinition $field): ?string
    {
        return match (true) {
            in_array($field->type, self::TEXT_FIELDS, true) => 'text',
            $field->type === 'richtext' => 'html',
            $field->type === 'media' => $field->isMultiple() ? 'gallery' : 'media',
            $field->type === 'url', $field->type === 'link' => 'url',
            default => null,
        };
    }

    private function value(FieldDefinition $field, string $kind, mixed $value): string
    {
        return match (true) {
            // A date has no time zone, a date and time is stored in UTC.
            $field->type === 'date' => is_string($value) && strtotime($value) !== false ? date('Y. m. d.', (int) strtotime($value)) : '',
            $field->type === 'datetime' => is_string($value) && strtotime($value) !== false ? $this->local($value, withTime: true) : '',
            $kind === 'html' => is_string($value) ? $value : '',
            $kind === 'media' => ReferenceField::ids($value)[0] ?? '',
            $kind === 'gallery' => implode(',', ReferenceField::ids($value)),
            $field->type === 'link' => is_array($value) && is_string($value['url'] ?? null) ? $value['url'] : '',
            default => $this->fieldTypes->of($field)->publicDisplay($value, $field),
        };
    }

    /** The start of the entry's text, cut at a word, for lists. */
    public static function excerpt(Entry $entry, int $length = 180): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $entry->search_text));
        // The search text starts with the title; a list shows that anyway.
        $text = str_starts_with($text, $entry->title) ? ltrim(mb_substr($text, mb_strlen($entry->title))) : $text;

        if (mb_strlen($text) <= $length) {
            return $text;
        }

        $cut = mb_substr($text, 0, $length);
        $space = mb_strrpos($cut, ' ');

        return rtrim(mb_substr($cut, 0, $space === false ? $length : $space), ' ,.;:–-').'…';
    }

    /** In the time zone of the site, the way Hungarians write it. */
    private function local(string|\DateTimeInterface $moment, bool $withTime): string
    {
        $input = $this->time->toInput($moment);
        $date = substr($input, 0, 10);
        $formatted = str_replace('-', '. ', $date).'.';

        return $withTime ? $formatted.' '.substr($input, 11, 5) : $formatted;
    }
}
