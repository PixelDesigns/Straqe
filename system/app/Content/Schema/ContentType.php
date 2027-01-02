<?php

declare(strict_types=1);

namespace App\Content\Schema;

use App\Core\Language\LocalizedText;
use App\Core\System\Value;

final readonly class ContentType
{
    /**
     * @param  list<string>  $supports
     * @param  list<string>  $taxonomies
     * @param  list<FieldDefinition>  $fields
     */
    public function __construct(
        public string $key,
        public string $singular,
        public string $plural,
        public string $icon,
        public bool $hierarchical,
        public bool $public,
        public string $urlPrefix,
        public array $supports,
        public array $taxonomies,
        public array $fields,
        /** One capability for every action, for types that are not for everyone (the builder's headers). */
        public ?string $access = null,
        /** Key of a menu section to sit in, e.g. "templates". */
        public ?string $menu = null,
    ) {}

    /** The capability an action on its entries needs: view, create, edit, edit_others, publish, delete. */
    public function capability(string $action): string
    {
        return $this->access ?? "entries.{$this->key}.{$action}";
    }

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        /** @var array{singular: string|array<string, string>, plural: string|array<string, string>} $label */
        $label = $data['label'];
        /** @var list<array<string, mixed>> $fields */
        $fields = $data['fields'] ?? [];
        /** @var list<string> $supports */
        $supports = $data['supports'] ?? ['revisions'];
        /** @var list<string> $taxonomies */
        $taxonomies = $data['taxonomies'] ?? [];

        return new self(
            key: Value::string($data['key']),
            singular: (string) LocalizedText::of($label['singular']),
            plural: (string) LocalizedText::of($label['plural']),
            icon: Value::string($data['icon'] ?? 'file-text'),
            hierarchical: (bool) ($data['hierarchical'] ?? false),
            public: (bool) ($data['public'] ?? true),
            urlPrefix: self::prefix($data),
            supports: $supports,
            taxonomies: $taxonomies,
            fields: array_map(FieldDefinition::from(...), $fields),
            access: is_string($data['access'] ?? null) ? $data['access'] : null,
            menu: is_string($data['menu'] ?? null) ? $data['menu'] : null,
        );
    }

    /** @param array<string, mixed> $data */
    public static function prefix(array $data): string
    {
        $prefix = is_array($data['url'] ?? null) ? ($data['url']['prefix'] ?? '/') : '/';

        return rtrim(is_string($prefix) ? $prefix : '/', '/');
    }

    public function supports(string $feature): bool
    {
        return in_array($feature, $this->supports, true);
    }

    /**
     * Fields that have a row in entry_field_index, by their dotted key.
     *
     * @return array<string, FieldDefinition>
     */
    public function indexedFields(): array
    {
        $found = [];
        $collect = function (array $fields, string $prefix) use (&$collect, &$found): void {
            /** @var FieldDefinition $field */
            foreach ($fields as $field) {
                if ($field->indexed) {
                    $found[$prefix.$field->key] = $field;
                }

                if ($field->type === 'group') {
                    $collect($field->fields, $prefix.$field->key.'.');
                }
            }
        };
        $collect($this->fields, '');

        return $found;
    }
}
