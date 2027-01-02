<?php

declare(strict_types=1);

namespace App\Content\Schema;

use App\Core\Language\LocalizedText;
use App\Core\System\Value;

final readonly class Taxonomy
{
    /** @param list<FieldDefinition> $fields */
    public function __construct(
        public string $key,
        public string $singular,
        public string $plural,
        public bool $hierarchical,
        public bool $public,
        public string $urlPrefix,
        public array $fields,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        /** @var array{singular: string|array<string, string>, plural: string|array<string, string>} $label */
        $label = $data['label'];
        /** @var list<array<string, mixed>> $fields */
        $fields = $data['fields'] ?? [];

        return new self(
            key: Value::string($data['key']),
            singular: (string) LocalizedText::of($label['singular']),
            plural: (string) LocalizedText::of($label['plural']),
            hierarchical: (bool) ($data['hierarchical'] ?? false),
            public: (bool) ($data['public'] ?? true),
            urlPrefix: ContentType::prefix($data),
            fields: array_map(FieldDefinition::from(...), $fields),
        );
    }
}
