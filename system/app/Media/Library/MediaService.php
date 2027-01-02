<?php

declare(strict_types=1);

namespace App\Media\Library;

use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Media\Images\ImageProcessor;
use App\Media\Images\ImageSize;
use App\Media\Images\MediaConfig;
use App\Media\Jobs\ProcessMedia;
use App\Media\MediaException;
use App\Media\Models\Media;
use App\Media\Models\MediaFolder;
use App\Media\Models\MediaStatus;
use App\Media\Models\MediaVersion;
use App\Media\Uploads\ChunkedUpload;
use App\Media\Uploads\FileInspector;
use App\Media\Uploads\FileTypes;
use App\Media\Uploads\InspectedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * The only place that changes files of the library: it keeps the files, the
 * records and the queue in step.
 */
final readonly class MediaService
{
    public const int MAX_UPLOAD_MB_LIMIT = 2048;

    public function __construct(
        private ChunkedUpload $uploads,
        private FileInspector $inspector,
        private MediaStorage $storage,
        private ImageProcessor $processor,
        private MediaConfig $config,
        private Settings $settings,
        private ActivityLogger $log,
        private ProtectedFiles $protected,
        private MediaVersions $versions,
    ) {}

    /** @return list<string> */
    public function allowedExtensions(User $user): array
    {
        $allowed = $this->settings->get('media.allowed_types');
        $allowed = array_values(array_intersect(FileTypes::extensions(), is_array($allowed) ? Value::strings($allowed) : FileTypes::DEFAULT_ALLOWED));

        // SVG can hold scripts: only developers, and only cleaned (spec 10). Fonts are theirs too.
        return $user->hasCapability('media.svg') ? $allowed : array_values(array_diff($allowed, FileTypes::DEVELOPER_ONLY));
    }

    public function maxBytes(): int
    {
        return max(1, min(self::MAX_UPLOAD_MB_LIMIT, $this->settings->integer('media.max_upload_mb'))) * 1024 * 1024;
    }

    /** Checks what can be checked before the first byte. Returns the token of the upload. */
    public function startUpload(User $user, string $name, int $size, ?string $folderId, ?Media $replacing): string
    {
        $extension = FileTypes::extensionOf($name);

        if ($extension === null || ! in_array($extension, $this->allowedExtensions($user), true)) {
            throw MediaException::because(in_array($extension, FileTypes::DEVELOPER_ONLY, true) ? 'developer_only' : 'type_not_allowed', ['name' => $name]);
        }

        if ($size < 1) {
            throw MediaException::because('empty', ['name' => $name]);
        }

        if ($size > $this->maxBytes()) {
            throw MediaException::because('too_big', ['name' => $name, 'max' => (int) ($this->maxBytes() / 1048576)]);
        }

        if ($replacing !== null && FileTypes::kind($extension) !== $replacing->kind) {
            throw MediaException::because('replace_kind');
        }

        if ($folderId !== null && ! MediaFolder::query()->whereKey($folderId)->exists()) {
            throw MediaException::because('folder_missing');
        }

        return $this->uploads->start($user->id, $name, $size, [
            'extension' => $extension,
            'folder' => $folderId,
            'replace' => $replacing?->id,
        ]);
    }

    public function receive(User $user, string $token, int $offset, string $chunk): int
    {
        return $this->uploads->receive($token, $user->id, $offset, $chunk);
    }

    /**
     * Checks the content and puts the file in the library. A file that is
     * already there is not stored twice: the one in the library comes back.
     *
     * @return array{media: Media, duplicate: bool}
     */
    public function finishUpload(User $user, string $token): array
    {
        $meta = $this->uploads->meta($token, $user->id);
        $path = $this->uploads->complete($token, $user->id);

        try {
            $file = $this->inspector->inspect($path, Value::string($meta['extension']));
            $checksum = (string) hash_file('sha256', $path);
            $replacing = is_string($meta['replace'] ?? null) ? Media::query()->find($meta['replace']) : null;

            if ($replacing === null && is_string($meta['replace'] ?? null)) {
                throw MediaException::because('missing');
            }

            $existing = $replacing === null ? Media::query()->where('checksum', $checksum)->where('size', filesize($path))->first() : null;

            if ($existing !== null) {
                return ['media' => $existing, 'duplicate' => true];
            }

            $media = $replacing ?? new Media;

            if ($replacing === null) {
                $media->folder_id = is_string($meta['folder'] ?? null) ? $meta['folder'] : null;
                $media->uploaded_by = $user->id;
                $media->protected = ProtectedFiles::folderIsProtected($media->folder_id);
            }

            $this->put($media, $path, Value::string($meta['name']), $file, $checksum, $user, $replacing === null ? 'media.uploaded' : 'media.replaced');

            if ($replacing !== null) {
                $this->versions->prune($media);
            }
        } finally {
            $this->uploads->forget($token);
        }

        if ($media->status === MediaStatus::Pending) {
            $this->process($media);
        }

        return ['media' => $media, 'duplicate' => false];
    }

    /**
     * Brings an earlier file back (D-182). The present one takes its place
     * among the earlier ones, so this can be undone too.
     */
    public function restore(Media $media, MediaVersion $version, User $user): void
    {
        $path = $this->versions->path($version);

        if (! is_file($path)) {
            throw MediaException::because('missing');
        }

        if (! in_array($version->extension, $this->allowedExtensions($user), true)) {
            throw MediaException::because(in_array($version->extension, FileTypes::DEVELOPER_ONLY, true) ? 'developer_only' : 'type_not_allowed', ['name' => $version->original_name]);
        }

        $file = $this->inspector->inspect($path, $version->extension);
        $this->put($media, $path, $version->original_name, $file, (string) hash_file('sha256', $path), $user, 'media.restored');
        // Its file is in use again.
        $this->versions->delete($version);
        $this->versions->prune($media);

        if ($media->status === MediaStatus::Pending) {
            $this->process($media);
        }
    }

    public function deleteVersion(Media $media, MediaVersion $version, User $user): void
    {
        $this->versions->delete($version);
        $this->log->log('media.version_deleted', $media, ['name' => $version->original_name], $user);
    }

    /**
     * @param  array{alt?: string|null, title?: string|null, caption?: string|null, focal?: array{float, float}|null, folder_id?: string|null}  $changes
     */
    public function update(Media $media, array $changes, string $locale): void
    {
        foreach (['alt', 'title', 'caption'] as $attribute) {
            if (array_key_exists($attribute, $changes)) {
                $values = [...Value::texts($media->getAttribute($attribute)), $locale => trim((string) $changes[$attribute])];
                $media->setAttribute($attribute, array_filter($values, fn (string $value): bool => $value !== ''));
            }
        }

        if (array_key_exists('folder_id', $changes)) {
            $media->folder_id = $changes['folder_id'];
        }

        $focusMoved = false;

        if (array_key_exists('focal', $changes) && $media->isImage()) {
            [$x, $y] = $changes['focal'] ?? [null, null];
            $focusMoved = $x !== $media->focal_x || $y !== $media->focal_y;
            [$media->focal_x, $media->focal_y] = [$x, $y];
        }

        // Only the cropped sizes depend on the focal point.
        if ($focusMoved && $media->status === MediaStatus::Ready) {
            $crop = array_keys(array_filter($this->config->sizes(), fn (ImageSize $size): bool => $size->crop));
            $this->processor->redo($media, fn (string $name): bool => in_array($name, $crop, true));

            if (($media->variants['pending'] ?? []) !== []) {
                $media->status = MediaStatus::Pending;
            }
        }

        $media->search_text = self::searchText($media);
        $folderChanged = $media->isDirty('folder_id');
        $media->save();

        if ($folderChanged) {
            // Into or out of a protected folder: the files follow, as with move().
            $this->protected->sync([$media->id]);
            $media->refresh();
        }

        if ($media->status === MediaStatus::Pending) {
            $this->process($media);
        }
    }

    /** @param list<string> $ids */
    public function move(array $ids, ?string $folderId): int
    {
        $moved = Media::query()->whereKey($ids)->update(['folder_id' => $folderId]);
        // Into or out of a protected folder: the files follow.
        $this->protected->sync($ids);

        return $moved;
    }

    /** A file in use goes only when the user has seen where it is used. */
    public function delete(Media $media, User $user, bool $confirmed): void
    {
        $usages = DB::table('media_usages')->where('media_id', $media->id)->distinct()->count('entry_id');

        if ($usages > 0 && ! $confirmed) {
            throw MediaException::because('in_use', ['count' => $usages]);
        }

        DB::transaction(function () use ($media, $user): void {
            $this->log->log('media.deleted', $media, ['name' => $media->filename], $user);
            $media->delete();
        });

        @unlink($this->storage->pendingPath($media));
        $this->deleteFiles($media->path, $media->variants);
        $this->versions->forget($media);
    }

    /**
     * Called whenever an entry is stored (EntryMediaChanged).
     *
     * @param  array<string, list<string>>  $references  media ids by field key
     */
    public function syncUsages(string $entryId, array $references): void
    {
        // The builder may be switched off: its files stay protected all the same.
        $blocks = DB::table('entries')->where('id', $entryId)->value('blocks');
        preg_match_all('/"(?:media:)?([0-9a-hjkmnp-tv-z]{26})"/', is_string($blocks) ? $blocks : '', $matches);

        if ($matches[1] !== []) {
            $references['blocks'] = array_values(array_unique($matches[1]));
        }

        $existing = Media::query()->whereKey(array_merge([], ...array_values($references)))->pluck('id')->all();
        $rows = [];

        foreach ($references as $key => $ids) {
            foreach (array_intersect($ids, Value::strings($existing)) as $id) {
                $rows[] = ['media_id' => $id, 'entry_id' => $entryId, 'field_key' => mb_substr($key, 0, 191)];
            }
        }

        DB::table('media_usages')->where('entry_id', $entryId)->delete();
        DB::table('media_usages')->insert($rows);
    }

    /** Starts the work in the queue, and right after this request when the server allows. */
    public function process(Media $media): void
    {
        ProcessMedia::dispatch($media->id);
        $this->nudge($media);
    }

    /**
     * Works on the image after the answer has gone to the browser, so a site
     * whose cron runs only every five minutes shows the sizes sooner. Without
     * fastcgi_finish_request() the visitor would wait, so then it does not.
     */
    public function nudge(Media $media): void
    {
        if (! function_exists('fastcgi_finish_request') && ! function_exists('litespeed_finish_request')) {
            return;
        }

        app()->terminating(function () use ($media): void {
            $this->processor->work($media, microtime(true) + 15, inBackground: false);
        });
    }

    public static function searchText(Media $media): string
    {
        return mb_substr(implode(' ', [$media->filename, $media->original_name, ...array_values($media->alt), ...array_values($media->title), ...array_values($media->caption)]), 0, 60000);
    }

    /** The file becomes the media's; the one it had goes to the earlier ones. */
    private function put(Media $media, string $path, string $name, InspectedFile $file, string $checksum, User $user, string $action): void
    {
        $old = $media->exists ? $media->only(['path', 'variants', 'original_name', 'extension', 'width', 'height', 'checksum']) : null;

        $media->forceFill([
            'path' => $this->storage->freePath($name, $file->extension, fn (string $candidate): bool => Cache::has(self::goneKey($candidate)) || Media::query()->where('path', $candidate)->exists()),
            'original_name' => mb_substr($name, 0, 255),
            'extension' => $file->extension,
            'mime' => $file->mime,
            'kind' => $file->kind,
            'size' => (int) filesize($path),
            'width' => $file->width,
            'height' => $file->height,
            'checksum' => $checksum,
            'status' => FileTypes::isResizable($file->extension) ? MediaStatus::Pending : MediaStatus::Ready,
            'variants' => [],
        ]);
        $media->filename = basename($media->path);
        $this->place($media, $path);

        DB::transaction(function () use ($media, $user, $action): void {
            $media->search_text = self::searchText($media);
            $media->save();
            $this->log->log($action, $media, ['name' => $media->filename], $user);
        });

        if ($old !== null) {
            // The very same file again is no earlier one.
            if ($old['checksum'] !== $checksum) {
                $this->versions->keep($media, $old, $this->storage->pathFor($media, $old['path']), $user);
            }

            $this->deleteFiles($old['path'], $old['variants']);
        }

        // A protected file goes out of the public folder at once; an image after its sizes are made.
        if ($media->status !== MediaStatus::Pending) {
            $this->protected->apply($media);
        }
    }

    /** Images wait in private until their camera data is gone, the others go public at once. */
    private function place(Media $media, string $upload): void
    {
        if ($media->getKey() === null) {
            $media->setAttribute('id', $media->newUniqueId());
        }

        // A replaced image may still have been waiting.
        @unlink($this->storage->pendingPath($media));

        if ($media->status === MediaStatus::Pending) {
            $target = $this->storage->pendingPath($media);
        } else {
            $this->storage->prepare();
            $target = $this->storage->pathFor($media, $media->path);
        }

        File::ensureDirectoryExists(dirname($target), 0755);

        if (! File::move($upload, $target)) {
            throw MediaException::because('disk');
        }
    }

    private static function goneKey(string $path): string
    {
        return 'cms.media.gone.'.sha1($path);
    }

    /** @param array<string, mixed> $variants */
    private function deleteFiles(string $path, array $variants): void
    {
        $this->storage->delete($path);
        $this->protected->delete($path);
        // Browsers keep it for 30 days (MediaStorage::HTACCESS): another file must not take over its address.
        Cache::put(self::goneKey($path), true, now()->addDays(31));

        foreach (Value::array($variants['sizes'] ?? null) as $size) {
            foreach (is_array($size) ? Value::array($size['files'] ?? null) : [] as $file) {
                $this->storage->delete(Value::string($file));
                $this->protected->delete(Value::string($file));
            }
        }
    }
}
