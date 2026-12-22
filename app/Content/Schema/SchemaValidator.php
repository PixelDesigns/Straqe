<?php

declare(strict_types=1);

namespace App\Content\Schema;

use App\Content\Fields\FieldTypes;
use App\Core\Language\LocalizedText;

/**
 * Checks the raw JSON of a definition and explains every problem in Hungarian,
 * with the place where it is.
 */
final class SchemaValidator
{
    public const array COMMON_FIELD_KEYS = [
        'key', 'type', 'label', 'help', 'required', 'default', 'editable_by', 'indexed', 'translatable', 'width', 'fields',
    ];

    private const array TYPE_KEYS = ['key', 'label', 'icon', 'hierarchical', 'public', 'url', 'supports', 'taxonomies', 'fields', 'access', 'menu'];

    private const array TAXONOMY_KEYS = ['key', 'label', 'hierarchical', 'public', 'url', 'fields'];

    private const array FEATURES = ['revisions', 'scheduling', 'author', 'password', 'builder'];

    private const array WIDTHS = ['full', 'half', 'third'];

    /** Dotted keys of nested fields have to fit into entry_field_index. */
    private const int MAX_KEY_LENGTH = 64;

    /** @var list<string> */
    private array $problems = [];

    public function __construct(private readonly FieldTypes $fieldTypes) {}

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    public function contentType(array $data, string $fileName): array
    {
        $this->problems = [];
        $this->common($data, $fileName, self::TYPE_KEYS);

        foreach (['icon', 'access', 'menu'] as $key) {
            if (isset($data[$key]) && (! is_string($data[$key]) || preg_match('/^[a-z][a-z0-9_.-]{0,59}$/', $data[$key]) !== 1)) {
                $this->add('not_a_string', ['at' => $key]);
            }
        }

        $this->listOf($data, 'supports', self::FEATURES);
        $this->listOf($data, 'taxonomies');

        $this->fields($data['fields'] ?? [], '', null);

        return $this->problems;
    }

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    public function taxonomy(array $data, string $fileName): array
    {
        $this->problems = [];
        $this->common($data, $fileName, self::TAXONOMY_KEYS);
        $this->fields($data['fields'] ?? [], '', null);

        return $this->problems;
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $known
     */
    private function common(array $data, string $fileName, array $known): void
    {
        $this->unknownKeys($data, $known, '');
        $key = $data['key'] ?? null;

        if (! is_string($key) || preg_match('/^[a-z][a-z0-9_-]{0,39}$/', $key) !== 1) {
            $this->add('bad_key', ['at' => 'key']);
        } elseif ($key !== $fileName) {
            $this->add('key_is_not_file_name', ['key' => $key, 'file' => $fileName.'.json']);
        }

        foreach (['singular', 'plural'] as $form) {
            $label = is_array($data['label'] ?? null) ? ($data['label'][$form] ?? null) : null;

            if (! LocalizedText::isValid($label)) {
                $this->add('missing', ['at' => "label.{$form}"]);
            }
        }

        foreach (['hierarchical', 'public'] as $flag) {
            $this->boolean($data, $flag, '');
        }

        if (isset($data['url'])) {
            $prefix = is_array($data['url']) ? ($data['url']['prefix'] ?? null) : null;

            if (! is_string($prefix) || preg_match('#^/([a-z0-9-]+(/[a-z0-9-]+)*)?$#', $prefix) !== 1) {
                $this->add('bad_prefix', ['at' => 'url.prefix']);
            }
        }
    }

    /** @param string|null $parent type of the surrounding field */
    private function fields(mixed $fields, string $path, ?string $parent, bool $clientParent = true): void
    {
        $at = $path === '' ? 'fields' : "{$path}.fields";

        if (! is_array($fields) || ! array_is_list($fields)) {
            $this->add('not_a_list', ['at' => $at]);

            return;
        }

        if ($parent !== null && $fields === []) {
            $this->add('no_sub_fields', ['at' => $at]);
        }

        $seen = [];

        foreach ($fields as $index => $field) {
            $key = is_array($field) && is_string($field['key'] ?? null) ? $field['key'] : '';
            $name = ($path === '' ? '' : $path.'.').($key !== '' ? $key : "fields[{$index}]");

            if (! is_array($field)) {
                $this->add('not_an_object', ['at' => $name]);

                continue;
            }

            if (preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1) {
                $this->add('bad_field_key', ['at' => "{$name}.key"]);
            } elseif (isset($seen[$key])) {
                $this->add('duplicate_field', ['at' => $name]);
            } elseif (strlen($name) > self::MAX_KEY_LENGTH) {
                $this->add('long_field_key', ['at' => $name, 'max' => (string) self::MAX_KEY_LENGTH]);
            }

            $seen[$key] = true;
            $this->field($field, $name, $parent, $clientParent);
        }
    }

    /** @param array<mixed> $field */
    private function field(array $field, string $name, ?string $parent, bool $clientParent): void
    {
        if (! LocalizedText::isValid($field['label'] ?? null)) {
            $this->add('missing', ['at' => "{$name}.label"]);
        }

        $typeName = $field['type'] ?? null;
        $type = is_string($typeName) ? $this->fieldTypes->find($typeName) : null;

        if ($type === null) {
            $this->add('unknown_field_type', [
                'at' => $name,
                'type' => is_scalar($typeName) ? (string) $typeName : '',
                'known' => implode(', ', $this->fieldTypes->names()),
            ]);

            return;
        }

        $this->unknownKeys($field, [...self::COMMON_FIELD_KEYS, ...$type->options()], $name);

        foreach (['required', 'indexed', 'translatable'] as $flag) {
            $this->boolean($field, $flag, $name);
        }

        if (isset($field['width']) && ! in_array($field['width'], self::WIDTHS, true)) {
            $this->add('not_allowed', ['at' => "{$name}.width", 'allowed' => implode(', ', self::WIDTHS)]);
        }

        $editableBy = $field['editable_by'] ?? null;

        if ($editableBy !== null && ! in_array($editableBy, ['client', 'developer'], true)) {
            $this->add('not_allowed', ['at' => "{$name}.editable_by", 'allowed' => 'client, developer']);
        }

        if ($parent === 'repeater' && $editableBy !== null && ($editableBy === 'client') !== $clientParent) {
            // Rows can be moved and deleted, so a hidden part would get lost.
            $this->add('mixed_repeater', ['at' => "{$name}.editable_by"]);
        }

        if (($field['indexed'] ?? false) === true && ! $type->isIndexable()) {
            $this->add('not_indexable', ['at' => $name, 'type' => $type->name()]);
        }

        if (($field['indexed'] ?? false) === true && $parent === 'repeater') {
            $this->add('indexed_in_repeater', ['at' => $name]);
        }

        foreach ($type->definitionProblems($field) as [$message, $option, $replace]) {
            $this->add($message, ['at' => "{$name}.{$option}", ...$replace]);
        }

        if ($type->hasSubFields()) {
            $this->fields(
                $field['fields'] ?? [],
                $name,
                $parent === 'repeater' ? 'repeater' : $type->name(),
                $parent === 'repeater' ? $clientParent : $editableBy !== 'developer',
            );
        } elseif (isset($field['fields'])) {
            $this->add('unexpected_sub_fields', ['at' => $name, 'type' => $type->name()]);
        }
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>|null  $allowed
     */
    private function listOf(array $data, string $key, ?array $allowed = null): void
    {
        $list = $data[$key] ?? [];

        if (! is_array($list) || ! array_is_list($list) || array_filter($list, is_string(...)) !== $list) {
            $this->add('not_a_list', ['at' => $key]);
        } elseif ($allowed !== null && array_diff($list, $allowed) !== []) {
            $this->add('not_allowed', ['at' => $key, 'allowed' => implode(', ', $allowed)]);
        }
    }

    /** @param array<mixed> $data */
    private function boolean(array $data, string $key, string $path): void
    {
        if (isset($data[$key]) && ! is_bool($data[$key])) {
            $this->add('not_a_boolean', ['at' => ltrim("{$path}.{$key}", '.')]);
        }
    }

    /**
     * Catches typing errors such as "requried", which would do nothing.
     *
     * @param  array<mixed>  $data
     * @param  list<string>  $known
     */
    private function unknownKeys(array $data, array $known, string $path): void
    {
        foreach (array_diff(array_map(strval(...), array_keys($data)), $known) as $key) {
            $this->add('unknown_setting', ['at' => ltrim("{$path}.{$key}", '.')]);
        }
    }

    /** @param array<string, string> $replace */
    private function add(string $message, array $replace): void
    {
        $this->problems[] = __("schema.{$message}", $replace);
    }
}
