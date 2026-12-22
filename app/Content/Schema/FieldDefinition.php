<?php

declare(strict_types=1);

namespace App\Content\Schema;

/** One field of a content type or taxonomy. Only built from checked JSON. */
final readonly class FieldDefinition
{
    /**
     * @param  array<string, mixed>  $options  settings of the field type itself
     * @param  list<self>  $fields  sub-fields of a group or repeater
     */
    public function __construct(
        public string $key,
        public string $type,
        public string $label,
        public ?string $help,
        public bool $required,
        public mixed $default,
        public bool $clientEditable,
        public bool $indexed,
        public bool $translatable,
        public string $width,
        public array $options,
        public array $fields,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        /** @var list<array<string, mixed>> $fields */
        $fields = $data['fields'] ?? [];

        return new self(
            key: (string) $data['key'],
            type: (string) $data['type'],
            label: (string) $data['label'],
            help: isset($data['help']) ? (string) $data['help'] : null,
            required: (bool) ($data['required'] ?? false),
            default: $data['default'] ?? null,
            clientEditable: ($data['editable_by'] ?? 'client') === 'client',
            indexed: (bool) ($data['indexed'] ?? false),
            translatable: (bool) ($data['translatable'] ?? true),
            width: (string) ($data['width'] ?? 'full'),
            options: array_diff_key($data, array_flip(SchemaValidator::COMMON_FIELD_KEYS)),
            fields: array_map(self::from(...), $fields),
        );
    }

    public function isMultiple(): bool
    {
        return ($this->options['multiple'] ?? false) === true;
    }

    public function number(string $option): int|float|null
    {
        $value = $this->options[$option] ?? null;

        return is_int($value) || is_float($value) ? $value : null;
    }

    /** @return list<string> */
    public function strings(string $option): array
    {
        $value = $this->options[$option] ?? [];

        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    /**
     * @param  (\Closure(self): array<string, mixed>)|null  $clientOptions  more options, worked out now (FieldType::clientOptions)
     * @return array<string, mixed> what the editor needs to draw the field
     */
    public function toArray(bool $asDeveloper, ?\Closure $clientOptions = null): array
    {
        return [
            'key' => $this->key,
            'type' => $this->type,
            'label' => $this->label,
            'help' => $this->help,
            'required' => $this->required,
            'width' => $this->width,
            'options' => (object) [...$this->options, ...($clientOptions === null ? [] : $clientOptions($this))],
            'fields' => array_map(
                fn (self $field): array => $field->toArray($asDeveloper, $clientOptions),
                array_values(array_filter($this->fields, fn (self $field): bool => $asDeveloper || $field->clientEditable)),
            ),
        ];
    }
}
