<?php

declare(strict_types=1);

namespace App\Documents;

use App\Content\Events\PublicContentChanged;
use App\Content\Models\Entry;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Documents\Files\DocumentStorage;
use App\Documents\Files\FileLanguages;
use App\Documents\Models\Document;
use App\Documents\Models\DocumentFile;
use App\Documents\Models\Release;
use App\Media\MediaException;
use App\Media\Uploads\ChunkedUpload;
use App\Media\Uploads\FileInspector;
use App\Media\Uploads\FileTypes;
use Illuminate\Support\Facades\DB;

/**
 * Everything that changes a document's releases, files and rules. A file is
 * never overwritten: a new release adds, the earlier ones stay and can be
 * the current one again.
 */
final readonly class DocumentService
{
    public const string TYPE = 'document';

    public const int MAX_FILES = 30;

    public function __construct(private DocumentStorage $storage, private ChunkedUpload $uploads, private FileInspector $inspector, private Settings $settings, private ActivityLogger $log) {}

    public static function idOf(Entry $entry): string
    {
        return $entry->translation_group;
    }

    /** The document of a page; not saved yet when it has no file and no rule of its own. */
    public function of(Entry $entry): Document
    {
        return Document::query()->find(self::idOf($entry)) ?? new Document()->forceFill(['id' => self::idOf($entry)]);
    }

    /** Its row, for what hangs on it (a link). */
    public function ensure(Entry $entry): void
    {
        Document::query()->insertOrIgnore(['id' => self::idOf($entry), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<string> */
    public function extensions(): array
    {
        $allowed = $this->settings->get('media.allowed_types');

        return array_values(array_intersect(DocumentStorage::EXTENSIONS, is_array($allowed) ? Value::strings($allowed) : FileTypes::DEFAULT_ALLOWED));
    }

    public function maxBytes(): int
    {
        return max(1, $this->settings->integer('media.max_upload_mb')) * 1024 * 1024;
    }

    /** Checks what can be checked before the first byte. */
    public function startUpload(User $user, string $name, int $size): string
    {
        $extension = FileTypes::extensionOf($name);

        if ($extension === null || ! in_array($extension, $this->extensions(), true)) {
            throw MediaException::because('type_not_allowed', ['name' => $name]);
        }

        if ($size < 1) {
            throw MediaException::because('empty', ['name' => $name]);
        }

        if ($size > $this->maxBytes()) {
            throw MediaException::because('too_big', ['name' => $name, 'max' => intdiv($this->maxBytes(), 1048576)]);
        }

        return $this->uploads->start($user->id, $name, $size, ['extension' => $extension, 'for' => 'documents']);
    }

    public function receive(User $user, string $token, int $offset, string $chunk): int
    {
        return $this->uploads->receive($token, $user->id, $offset, $chunk);
    }

    /**
     * The whole file is here: looks into it, and keeps it until it is published.
     *
     * @return array{token: string, name: string, size: int, extension: string}
     */
    public function finishUpload(User $user, string $token): array
    {
        $meta = $this->uploads->meta($token, $user->id);

        try {
            $path = $this->uploads->complete($token, $user->id);
            $this->inspector->inspect($path, Value::string($meta['extension']));
        } catch (MediaException $exception) {
            $this->uploads->forget($token);

            throw $exception;
        }

        return ['token' => $token, 'name' => Value::string($meta['name']), 'size' => (int) filesize($path), 'extension' => Value::string($meta['extension'])];
    }

    /**
     * A new release, the current one from now on; or more languages for one that is there.
     *
     * @param  list<array{token: string, language: string}>  $files
     */
    public function publish(Entry $entry, User $user, string $label, string $note, array $files, ?Release $into = null): Release
    {
        $languages = array_column($files, 'language');

        if ($files === [] || count($files) > self::MAX_FILES || array_any($languages, fn (string $code): bool => ! FileLanguages::has($code))) {
            throw DocumentException::because('no_files');
        }

        if (count(array_unique($languages)) !== count($languages) || ($into !== null && $into->files()->whereIn('language', $languages)->exists())) {
            throw DocumentException::because('same_language');
        }

        $stored = [];

        try {
            foreach ($files as $file) {
                $meta = $this->uploads->meta($file['token'], $user->id);

                // An upload meant for the media library went through other checks.
                if (($meta['for'] ?? null) !== 'documents') {
                    throw MediaException::because('upload_lost');
                }

                $path = $this->uploads->complete($file['token'], $user->id);
                $this->inspector->inspect($path, Value::string($meta['extension']));
                $stored[] = ['language' => $file['language'], ...$this->storage->store($path, Value::string($meta['name']), Value::string($meta['extension']))];
            }

            $release = DB::transaction(function () use ($entry, $user, $label, $note, $stored, $into): Release {
                $document = $this->locked($entry);
                $release = $into ?? new Release()->forceFill([
                    'document_id' => $document->id, 'label' => mb_substr(trim($label), 0, 60), 'note' => trim($note) === '' ? null : trim($note),
                    'seq' => Value::int(Release::query()->where('document_id', $document->id)->max('seq')) + 1, 'created_by' => $user->id,
                ]);
                $release->save();

                foreach ($stored as $file) {
                    new DocumentFile()->forceFill([...$file, 'document_id' => $document->id, 'release_id' => $release->id, 'created_by' => $user->id])->save();
                }

                if ($into === null) {
                    $document->forceFill(['current_release_id' => $release->id, 'released_at' => $release->created_at])->save();
                }

                $this->log->log($into === null ? 'document.released' : 'document.files_added', $entry, ['title' => $entry->title, 'version' => $release->version()], $user);

                return $release;
            });
        } catch (\Throwable $error) {
            $this->storage->delete(array_column($stored, 'path'));

            throw $error;
        }

        foreach ($files as $file) {
            $this->uploads->forget($file['token']);
        }

        $this->tell($entry, $into === null ? 'release' : 'current');

        return $release;
    }

    /** The document serves this release (and what it leaves out, from those before it). */
    public function makeCurrent(Entry $entry, Release $release, User $user): void
    {
        DB::transaction(function () use ($entry, $release, $user): void {
            $this->locked($entry)->forceFill(['current_release_id' => $release->id, 'released_at' => $release->created_at])->save();
            $this->log->log('document.restored', $entry, ['title' => $entry->title, 'version' => $release->version()], $user);
        });
        $this->tell($entry, 'current');
    }

    /** What it is called and what changed; the files stay as they are. */
    public function describe(Entry $entry, Release $release, string $label, string $note): void
    {
        $release->forceFill(['label' => mb_substr(trim($label), 0, 60), 'note' => trim($note) === '' ? null : trim($note)])->save();
        $this->tell($entry, 'current');
    }

    /** A release with a wrong file in it. The one before it takes over when it was the current one. */
    public function removeRelease(Entry $entry, Release $release, User $user): void
    {
        $paths = DB::transaction(function () use ($entry, $release, $user): array {
            $document = $this->locked($entry);
            $paths = $release->files()->pluck('path')->all();
            $version = $release->version();
            $release->delete();

            if ($document->current_release_id === $release->id) {
                $before = $document->releases()->where('seq', '<', $release->seq)->first() ?? $document->releases()->first();
                $document->forceFill(['current_release_id' => $before?->id, 'released_at' => $before?->created_at])->save();
            }

            $this->log->log('document.release_deleted', $entry, ['title' => $entry->title, 'version' => $version], $user);

            return $paths;
        });
        /** @var list<string> $paths */
        $this->storage->delete($paths);
        $this->tell($entry, 'current');
    }

    /** @param array<string, mixed> $settings checked already */
    public function configure(Entry $entry, array $settings, User $user): Document
    {
        $document = DB::transaction(function () use ($entry, $settings, $user): Document {
            $document = $this->locked($entry)->forceFill($settings);

            if ($document->isDirty('valid_until')) {
                $document->warned = null;
            }

            if ($document->isDirty('access') || $document->isDirty('access_data')) {
                $this->log->log('document.access_changed', $entry, ['title' => $entry->title, 'access' => $document->access], $user);
            }

            $document->save();

            return $document;
        });
        $this->tell($entry, 'settings');

        return $document;
    }

    /** The last page of the document is gone: its files go too. */
    public function forget(Entry $entry): void
    {
        $id = self::idOf($entry);

        if (Entry::query()->withoutGlobalScope(Entry::SAVED)->where('translation_group', $id)->whereKeyNot($entry->id)->exists()) {
            return;
        }

        $paths = Value::strings(DocumentFile::query()->where('document_id', $id)->pluck('path')->all());
        Document::query()->whereKey($id)->delete();
        // Not before the row is really gone: a rolled back deletion still needs them.
        DB::afterCommit(fn () => $this->storage->delete($paths));
    }

    /** Its row, made when it is not there yet, held until the end of the transaction: two releases never get the same number. */
    private function locked(Entry $entry): Document
    {
        $this->ensure($entry);

        return Document::query()->lockForUpdate()->findOrFail(self::idOf($entry));
    }

    /** @param 'release'|'current'|'settings' $what */
    private function tell(Entry $entry, string $what): void
    {
        // Whether its pages are for everybody is a column of the entries.
        foreach (Entry::query()->where('translation_group', self::idOf($entry))->get() as $page) {
            $page->save();
        }

        event(new DocumentChanged($this->of($entry), $what));
        event(new PublicContentChanged);
    }
}
