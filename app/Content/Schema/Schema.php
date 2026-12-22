<?php

declare(strict_types=1);

namespace App\Content\Schema;

/** All content types and taxonomies of this site, as the files describe them. */
final readonly class Schema
{
    /**
     * @param  array<string, ContentType>  $types
     * @param  array<string, Taxonomy>  $taxonomies
     * @param  list<array{file: string, message: string}>  $problems
     */
    public function __construct(
        public array $types,
        public array $taxonomies,
        public array $problems,
    ) {}

    public function type(string $key): ?ContentType
    {
        return $this->types[$key] ?? null;
    }

    public function taxonomy(string $key): ?Taxonomy
    {
        return $this->taxonomies[$key] ?? null;
    }
}
