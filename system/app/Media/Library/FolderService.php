<?php

declare(strict_types=1);

namespace App\Media\Library;

use App\Core\System\Value;
use App\Media\MediaException;
use App\Media\Models\Media;
use App\Media\Models\MediaFolder;
use Illuminate\Support\Facades\DB;

final readonly class FolderService
{
    private const int MAX_DEPTH = 6;

    public function create(string $name, ?string $parentId): MediaFolder
    {
        $folder = new MediaFolder;
        $folder->name = $name;
        $folder->parent_id = $this->validParent($parentId, null);
        $folder->save();

        return $folder;
    }

    public function update(MediaFolder $folder, string $name, ?string $parentId): void
    {
        $moved = $folder->parent_id !== $parentId;
        $folder->name = $name;
        $folder->parent_id = $this->validParent($parentId, $folder);
        $folder->save();

        // Into or out of a protected folder: the files follow.
        if ($moved) {
            app(ProtectedFiles::class)->sync();
        }
    }

    /** Only signed-in users (or a share link) open the files of the folder and the folders in it (M11.4). */
    public function setProtected(MediaFolder $folder, bool $protected): void
    {
        $folder->protected = $protected;
        $folder->save();
        app(ProtectedFiles::class)->sync();
    }

    /** Nothing is lost: what was inside goes one level up. */
    public function delete(MediaFolder $folder): void
    {
        DB::transaction(function () use ($folder): void {
            Media::query()->where('folder_id', $folder->id)->update(['folder_id' => $folder->parent_id]);
            MediaFolder::query()->where('parent_id', $folder->id)->update(['parent_id' => $folder->parent_id]);
            $folder->delete();
        });
        app(ProtectedFiles::class)->sync();
    }

    /**
     * In order, children after their parent.
     *
     * @return list<array{id: string, name: string, parent_id: string|null, depth: int, count: int, protected: bool, locked: bool}>
     */
    public function tree(): array
    {
        $folders = MediaFolder::query()->orderBy('name')->get();
        $counts = Media::query()->whereNotNull('folder_id')->groupBy('folder_id')->selectRaw('folder_id, count(*) as aggregate')->pluck('aggregate', 'folder_id');
        $rows = [];
        $locked = ProtectedFiles::protectedFolderIds();
        $add = function (?string $parentId, int $depth) use (&$add, &$rows, $folders, $counts, $locked): void {
            foreach ($folders->where('parent_id', $parentId) as $folder) {
                // protected: set on this folder; locked: its files are protected (by it or a folder above).
                $rows[] = ['id' => $folder->id, 'name' => $folder->name, 'parent_id' => $folder->parent_id, 'depth' => $depth, 'count' => Value::int($counts[$folder->id] ?? 0), 'protected' => $folder->protected, 'locked' => in_array($folder->id, $locked, true)];
                $add($folder->id, $depth + 1);
            }
        };
        $add(null, 0);

        return $rows;
    }

    private function validParent(?string $parentId, ?MediaFolder $folder): ?string
    {
        if ($parentId === null) {
            return null;
        }

        $depth = 1;

        for ($ancestor = MediaFolder::query()->find($parentId); $ancestor !== null; $ancestor = $ancestor->parent_id === null ? null : MediaFolder::query()->find($ancestor->parent_id)) {
            if ($folder !== null && $ancestor->id === $folder->id) {
                throw MediaException::because('own_folder');
            }

            if (++$depth > self::MAX_DEPTH) {
                throw MediaException::because('folder_depth', ['max' => self::MAX_DEPTH]);
            }
        }

        return MediaFolder::query()->whereKey($parentId)->exists() ? $parentId : throw MediaException::because('folder_missing');
    }
}
