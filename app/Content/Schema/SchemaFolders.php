<?php

declare(strict_types=1);

namespace App\Content\Schema;

/**
 * Definition folders of modules (the blog brings its post type and its
 * taxonomies). They are read after the built-in ones, before those of the site.
 */
final class SchemaFolders
{
    /** @var list<string> */
    private array $folders = [];

    public function add(string $folder): void
    {
        $this->folders[] = $folder;
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->folders;
    }
}
