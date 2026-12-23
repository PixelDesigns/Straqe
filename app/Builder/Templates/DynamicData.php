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
 * elements; TypeView), rows (the rows of a repeater field as JSON: a list
 * of such maps with the keys "row.{sub-field}", for the repeater element).
 */
final readonly class DynamicData
{
    public const string KEY = '/^(title|url|published_at|excerpt|author|description|(fields|terms|shop|row)\.[a-z][a-z0-9_]{0,39})$/';

    private const array TEXT_FIELDS = ['text', 'textarea', 'email', 'number', 'select', 'toggle', 'color', 'date', 'datetime', 'relation', 'terms', 'content_types'];

    public function __construct(private FieldTypes $fieldTypes, private SchemaRepository $schema, private SiteTime $time, private PublicUrls $urls, private TypeViews $views) {}

    /**
     * @param  bool  $whole  false for one of a list
     * @return list<array{key: string, label: string, kind: string, rows?: list<array{key: string, label: string, kind: string}>}>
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

            if ($kind === 'rows') {
                // What one row can show, for the elements inside the repeater element.
                $sources[] = ['key' => "fields.{$field->key}", 'label' => $field->label, 'kind' => $kind, 'rows' => array_map(
                    fn (FieldDefinition $sub): array => ['key' => "row.{$sub->key}", 'label' => (string) $sub->label, 'kind' => (string) self::kind($sub)],
                    self::rowFields($field),
                )];
            } elseif ($kind !== null) {
                $sources[] = ['key' => "fields.{$field->key}", 'label' => $field->label, 'kind' => $kind];
            }
        }

        // What a module knows of it: the price of a product.
        $sources = [...$sources, ...($this->views->of($type->key)?->sources($whole) ?? [])];

        /** @var list<array{key: string, label: string, kind: string, rows?: list<array{key: string, label: string, kind: string}>}> */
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
            // A repeater with something to show in its rows.
            $field->type === 'repeater' && self::rowFields($field) !== [] => 'rows',
            default => null,
        };
    }

    /** @return list<FieldDefinition> the sub-fields of a repeater a row can show (no rows inside rows) */
    private static function rowFields(FieldDefinition $field): array
    {
        return array_values(array_filter($field->fields, fn (FieldDefinition $sub): bool => $sub->type !== 'repeater' && self::kind($sub) !== null));
    }

    /**
     * The file ids among the values of an entry, those inside the rows too.
     *
     * @param  array<string, array{kind: string, value: string}>  $values
     * @return list<string>
     */
    public static function mediaIds(array $values): array
    {
        $ids = [];

        foreach ($values as $value) {
            if (in_array($value['kind'], ['media', 'gallery'], true)) {
                array_push($ids, ...array_filter(explode(',', $value['value'])));
            }

            foreach ($value['kind'] === 'rows' ? self::rows($value['value']) : [] as $row) {
                array_push($ids, ...self::mediaIds($row));
            }
        }

        return $ids;
    }

    /**
     * The rows of a "rows" value, each like the values of an entry.
     *
     * @return list<array<string, array{kind: string, value: string}>>
     */
    public static function rows(string $json): array
    {
        $rows = $json === '' ? [] : json_decode($json, true);
        $clean = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $values = [];

            foreach (is_array($row) ? $row : [] as $key => $value) {
                if (is_string($key) && is_array($value) && is_string($value['kind'] ?? null) && is_string($value['value'] ?? null)) {
                    $values[$key] = ['kind' => $value['kind'], 'value' => $value['value']];
                }
            }

            $clean[] = $values;
        }

        return $clean;
    }

    private function value(FieldDefinition $field, string $kind, mixed $value): string
    {
        if ($kind === 'rows') {
            $rows = [];

            foreach (is_array($value) ? $value : [] as $row) {
                $values = [];

                foreach (self::rowFields($field) as $sub) {
                    $subKind = (string) self::kind($sub);
                    $values["row.{$sub->key}"] = ['kind' => $subKind, 'value' => $this->value($sub, $subKind, is_array($row) ? ($row[$sub->key] ?? null) : null)];
                }

                $rows[] = $values;
            }

            return $rows === [] ? '' : (string) json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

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
