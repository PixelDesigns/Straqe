<?php

declare(strict_types=1);

namespace App\Content\Schema;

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
        /** @var array{singular: string, plural: string} $label */
        $label = $data['label'];
        /** @var list<array<string, mixed>> $fields */
        $fields = $data['fields'] ?? [];

        return new self(
            key: (string) $data['key'],
            singular: $label['singular'],
            plural: $label['plural'],
            hierarchical: (bool) ($data['hierarchical'] ?? false),
            public: (bool) ($data['public'] ?? true),
            urlPrefix: ContentType::prefix($data),
            fields: array_map(FieldDefinition::from(...), $fields),
        );
    }
}
