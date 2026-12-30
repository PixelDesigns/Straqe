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

    private ?string $own = null;

    public function add(string $folder): void
    {
        $this->folders[] = $folder;
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->folders;
    }

    /**
     * The one folder written from the admin (the type editor module). Read
     * last: it may add fields to every other type, but takes nothing away.
     */
    public function setOwn(string $folder): void
    {
        $this->own = $folder;
    }

    public function own(): ?string
    {
        return $this->own;
    }
}
