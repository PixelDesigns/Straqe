<?php

declare(strict_types=1);

namespace App\Media\Library;

use App\Core\Models\User;
use App\Media\Models\Media;
use App\Media\Models\MediaVersion;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * The files that were replaced (D-182): the last few of each media, outside
 * the web root whatever its folder, so an earlier picture never stays public.
 * Only MediaService calls what changes them.
 */
final readonly class MediaVersions
{
    public const string FOLDER = 'media-versions';

    public const int KEEP = 5;

    /** Together, for one media; the latest is kept however large it is. */
    public const int MAX_BYTES = 200 * 1024 * 1024;

    public static function root(): string
    {
        return storage_path('app/private/'.self::FOLDER);
    }

    public function path(MediaVersion $version): string
    {
        return self::root().'/'.$version->path;
    }

    /**
     * Takes over the file that was replaced.
     *
     * @param  array{path: string, original_name: string, extension: string, width: int|null, height: int|null}  $old
     * @param  string  $file  where it is now; an image replaced before it was ready is not there, and not kept
     */
    public function keep(Media $media, array $old, string $file, User $user): void
    {
        if (! is_file($file)) {
            return;
        }

        $id = strtolower((string) Str::ulid());
        $path = "{$media->id}/{$id}.{$old['extension']}";
        $size = (int) filesize($file);
        File::ensureDirectoryExists(dirname(self::root().'/'.$path), 0755);

        if (! File::move($file, self::root().'/'.$path)) {
            return;
        }

        MediaVersion::query()->forceCreate([
            'id' => $id,
            'media_id' => $media->id,
            'path' => $path,
            'original_name' => $old['original_name'],
            'extension' => $old['extension'],
            'size' => $size,
            'width' => $old['width'],
            'height' => $old['height'],
            'replaced_by' => $user->id,
        ]);
    }

    public function delete(MediaVersion $version): void
    {
        $version->delete();
        @unlink($this->path($version));
        @rmdir(dirname($this->path($version)));
    }

    /** With the media itself. */
    public function forget(Media $media): void
    {
        MediaVersion::query()->where('media_id', $media->id)->delete();
        File::deleteDirectory(self::root().'/'.$media->id);
    }

    /** Lets the oldest go when there are too many. */
    public function prune(Media $media): void
    {
        $bytes = 0;

        foreach (MediaVersion::query()->where('media_id', $media->id)->orderByDesc('id')->get() as $index => $version) {
            $bytes += $version->size;

            if ($index >= self::KEEP || ($index > 0 && $bytes > self::MAX_BYTES)) {
                $this->delete($version);
            }
        }
    }
}
