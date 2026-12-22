<?php

declare(strict_types=1);

namespace App\Media\Library;

use App\Media\Models\Media;
use App\Media\Models\MediaFolder;
use Illuminate\Support\Facades\File;

/**
 * The files of protected folders (M11.4). Their addresses do not change
 * (/media/…): the files move out of the public folder, so the web server
 * finds nothing there and the request reaches ProtectedMediaController,
 * which hands them out only to signed-in users or with a share link.
 */
final readonly class ProtectedFiles
{
    public function __construct(private MediaStorage $storage) {}

    public function root(): string
    {
        return $this->storage->protectedRoot();
    }

    public function path(string $relative): string
    {
        return $this->root().'/'.ltrim($relative, '/');
    }

    /** @return list<string> the original and every size, relative to the media folder */
    public static function files(Media $media): array
    {
        $files = [$media->path];

        foreach ($media->variants['sizes'] ?? [] as $size) {
            foreach ($size['files'] as $file) {
                $files[] = $file;
            }
        }

        return array_values(array_unique(array_filter($files, fn (string $file): bool => $file !== '' && ! str_contains($file, '..'))));
    }

    /**
     * The folders whose files are protected: the protected ones and everything inside them.
     *
     * @return list<string>
     */
    public static function protectedFolderIds(): array
    {
        $folders = MediaFolder::query()->get(['id', 'parent_id', 'protected'])->keyBy('id');
        $ids = [];

        foreach ($folders as $folder) {
            for ($walk = $folder; $walk !== null; $walk = $walk->parent_id === null ? null : $folders->get($walk->parent_id)) {
                if ($walk->protected) {
                    $ids[] = $folder->id;
                    break;
                }
            }
        }

        return $ids;
    }

    /** Whether a file in the folder is to be protected. */
    public static function folderIsProtected(?string $folderId): bool
    {
        return $folderId !== null && in_array($folderId, self::protectedFolderIds(), true);
    }

    /** Puts the files where they belong: in the private folder when protected, in the public one when not. */
    public function apply(Media $media): void
    {
        foreach (self::files($media) as $relative) {
            [$from, $to] = $media->protected
                ? [$this->storage->path($relative), $this->path($relative)]
                : [$this->path($relative), $this->storage->path($relative)];

            if (is_file($from)) {
                File::ensureDirectoryExists(dirname($to), 0755);
                File::move($from, $to);
                $this->removeEmptyFolders(dirname($from), $media->protected ? $this->storage->root() : $this->root());
            }
        }
    }

    /**
     * Sets the protection of the media from their folders and moves their files.
     *
     * @param  list<string>|null  $ids  null for all
     */
    public function sync(?array $ids = null): void
    {
        $protectedFolders = self::protectedFolderIds();
        $query = Media::query()->when($ids !== null, fn ($query) => $query->whereKey($ids));

        foreach ($query->cursor() as $media) {
            $should = $media->folder_id !== null && in_array($media->folder_id, $protectedFolders, true);

            if ($media->protected !== $should) {
                $media->protected = $should;
                $media->save();
            }

            $this->apply($media);
        }
    }

    public function delete(string $relative): void
    {
        if ($relative !== '' && ! str_contains($relative, '..') && is_file($this->path($relative))) {
            @unlink($this->path($relative));
            $this->removeEmptyFolders(dirname($this->path($relative)), $this->root());
        }
    }

    /** The protected media a file of the address belongs to. */
    public function owner(string $relative): ?Media
    {
        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }

        $directory = dirname($relative);
        $candidates = Media::query()->where('protected', true)
            ->where(fn ($query) => $query->where('path', $relative)->orWhere('path', 'like', addcslashes($directory, '%_\\').'/%'))
            ->limit(200)->get();

        return $candidates->first(fn (Media $media): bool => in_array($relative, self::files($media), true));
    }

    private function removeEmptyFolders(string $folder, string $root): void
    {
        for (; $folder !== $root && str_starts_with($folder, $root); $folder = dirname($folder)) {
            if (! @rmdir($folder)) {
                break;
            }
        }
    }
}
