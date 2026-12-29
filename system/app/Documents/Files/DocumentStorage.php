<?php

declare(strict_types=1);

namespace App\Documents\Files;

use App\Documents\Models\DocumentFile;
use App\Media\MediaException;
use App\Media\Uploads\FileTypes;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * The files of the documents: outside the public folder, with a random name.
 * Whatever hands one out asks DocumentAccess first.
 */
final class DocumentStorage
{
    public const string FOLDER = 'documents';

    /** What a document can be; which of these a site takes is the media library's setting. */
    public const array EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'pptx', 'odt', 'ods', 'txt', 'csv', 'zip', 'jpg', 'png', 'webp'];

    public static function root(): string
    {
        return storage_path('app/private/'.self::FOLDER);
    }

    /**
     * Takes a checked upload in.
     *
     * @return array{path: string, name: string, extension: string, size: int, checksum: string, crc: int}
     */
    public function store(string $upload, string $name, string $extension): array
    {
        $path = now()->format('Y/m').'/'.Str::lower(Str::random(32)).'.'.$extension;
        $target = self::root().'/'.$path;
        File::ensureDirectoryExists(dirname($target), 0700);
        $facts = ['size' => (int) filesize($upload), 'checksum' => (string) hash_file('sha256', $upload), 'crc' => (int) hexdec((string) hash_file('crc32b', $upload))];

        // Another disk under the temporary folder: a rename would fail.
        if (! @rename($upload, $target) && ! (@copy($upload, $target) && @unlink($upload))) {
            throw MediaException::because('disk');
        }

        @chmod($target, 0600);

        return ['path' => $path, 'name' => self::name($name, $extension), 'extension' => $extension, ...$facts];
    }

    /** Where it is, or null when it is gone. */
    public function path(DocumentFile $file): ?string
    {
        // Written by store() only, but it comes from the database.
        if (preg_match('~^\d{4}/\d{2}/[a-z0-9]{32}\.[a-z0-9]{2,5}$~', $file->path) !== 1) {
            return null;
        }

        $path = self::root().'/'.$file->path;

        return is_file($path) && ! is_link($path) ? $path : null;
    }

    public static function mime(DocumentFile $file): string
    {
        return in_array($file->extension, self::EXTENSIONS, true) ? FileTypes::mime($file->extension) : 'application/octet-stream';
    }

    /** @param list<string> $paths */
    public function delete(array $paths): void
    {
        foreach ($paths as $path) {
            if (! str_contains($path, '..')) {
                @unlink(self::root().'/'.$path);
            }
        }
    }

    /** The uploaded name without what a file system or a header could stumble on. */
    private static function name(string $name, string $extension): string
    {
        $stem = pathinfo(str_replace('\\', '/', $name), PATHINFO_FILENAME);
        $stem = trim((string) preg_replace('/[\x00-\x1f\x7f"*:<>?|\/%]+/u', ' ', $stem), ' .');

        return mb_substr($stem === '' ? 'document' : $stem, 0, 150).'.'.$extension;
    }
}
