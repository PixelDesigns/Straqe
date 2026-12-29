<?php

declare(strict_types=1);

namespace App\Documents;

use App\Documents\Files\FileLanguages;
use App\Documents\Models\DocumentFile;
use App\Documents\Models\Release;

/**
 * What a document serves now: in every language the newest file up to its
 * current release. A release does not have to bring every language; one it
 * leaves out keeps the file, and the version, of the release before.
 */
final readonly class CurrentFiles
{
    /**
     * @param  Release|null  $release  the current one
     * @param  array<string, array{file: DocumentFile, release: Release}>  $files  by language
     */
    public function __construct(public ?Release $release, public array $files) {}

    /** @param iterable<Release> $releases with their files */
    public static function of(iterable $releases, ?string $currentId): self
    {
        $all = [...$releases];
        usort($all, fn (Release $a, Release $b): int => $b->seq <=> $a->seq);
        $current = array_find($all, fn (Release $release): bool => $release->id === $currentId);
        $files = [];

        foreach ($current === null ? [] : $all as $release) {
            foreach ($release->seq <= $current->seq ? $release->files : [] as $file) {
                $files[$file->language] ??= ['file' => $file, 'release' => $release];
            }
        }

        return new self($current, $files);
    }

    /** The file for a page in the language: that one, one for everybody, English, or what there is. */
    public function best(string ...$languages): ?DocumentFile
    {
        foreach ([...$languages, FileLanguages::MANY, 'en'] as $language) {
            if (isset($this->files[$language])) {
                return $this->files[$language]['file'];
            }
        }

        return array_values($this->files)[0]['file'] ?? null;
    }
}
