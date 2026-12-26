<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Core\Models\User;

/**
 * What the fields need from the media library. The content layer does not
 * know the media layer (spec 5.1): the media layer binds its implementation.
 */
interface MediaLibrary
{
    /**
     * The ids that exist, of the given kinds (image, video, audio, document).
     *
     * @param  list<string>  $ids
     * @param  list<string>  $kinds  empty for any
     * @return list<string>
     */
    public function existing(array $ids, array $kinds = []): array;

    /**
     * A file of a protected folder, never served publicly (a product to download).
     *
     * @return array{path: string, name: string, size: int}|null null when it is not there or anybody could open it
     */
    public function privateFile(string $id): ?array;

    /**
     * A file taken into the library with the checks of an upload (an import's
     * images). The same file already there is not stored twice.
     *
     * @return string|null its id; null when it is not allowed or not readable
     */
    public function import(string $path, string $name, User $user): ?string;

    /**
     * What the editor shows about each file, by id. Missing ids are left out.
     *
     * @param  list<string>  $ids
     * @return array<string, array{id: string, name: string, kind: string, extension: string, url: string, thumb: string|null, width: int|null, height: int|null, alt: string, status: string}>
     */
    public function summaries(array $ids): array;

    /**
     * What a public page needs of the images, by id, with the alt text in the language.
     *
     * @param  list<string>  $ids
     * @return array<string, array{url: string, alt: string, width: int|null, height: int|null, srcset: string}>
     */
    public function pictures(array $ids, string $locale): array;
}
