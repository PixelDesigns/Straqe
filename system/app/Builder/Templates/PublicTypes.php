<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;

/** The content types a visitor may see lists of: what a list or a search can be about. */
final readonly class PublicTypes
{
    public function __construct(private SchemaRepository $schema) {}

    /** @return list<ContentType> */
    public function all(): array
    {
        return array_values(array_filter($this->schema->get()->types, fn (ContentType $type): bool => $type->public && $type->access === null));
    }

    /** @return array<string, string> their names by key, for the search element */
    public function names(): array
    {
        return array_column(array_map(fn (ContentType $type): array => [$type->key, $type->plural], $this->all()), 1, 0);
    }
}
