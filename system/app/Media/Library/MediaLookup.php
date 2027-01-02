<?php

declare(strict_types=1);

namespace App\Media\Library;

use App\Content\Fields\MediaLibrary;
use App\Core\Models\User;
use App\Media\MediaException;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use App\Media\Uploads\ChunkedUpload;

/** The library as the content fields see it. */
final readonly class MediaLookup implements MediaLibrary
{
    public function __construct(private MediaPresenter $presenter, private MediaStorage $storage, private MediaService $media) {}

    public function privateFile(string $id): ?array
    {
        $media = Media::query()->where('protected', true)->find($id);
        $path = $media === null ? null : $this->storage->pathFor($media, $media->path);

        return $path === null || ! is_file($path) ? null : ['path' => $path, 'name' => $media->original_name ?: $media->filename, 'size' => (int) filesize($path)];
    }

    public function import(string $path, string $name, User $user): ?string
    {
        $contents = @file_get_contents($path);

        if ($contents === false || $contents === '') {
            return null;
        }

        try {
            $token = $this->media->startUpload($user, $name, strlen($contents), null, null);

            // In the pieces an upload comes in.
            foreach (str_split($contents, ChunkedUpload::CHUNK_BYTES) as $index => $piece) {
                $this->media->receive($user, $token, $index * ChunkedUpload::CHUNK_BYTES, $piece);
            }

            return $this->media->finishUpload($user, $token)['media']->id;
        } catch (MediaException) {
            return null;
        }
    }

    public function existing(array $ids, array $kinds = []): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<string> */
        return Media::query()->whereKey($ids)->when($kinds !== [], fn ($query) => $query->whereIn('kind', $kinds))->pluck('id')->all();
    }

    public function summaries(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Media::query()->whereKey($ids)->get()
            ->mapWithKeys(fn (Media $media): array => [$media->id => $this->presenter->summary($media)])
            ->all();
    }

    public function pictures(array $ids, string $locale): array
    {
        if ($ids === []) {
            return [];
        }

        return Media::query()->whereKey($ids)->where('kind', MediaKind::Image)->get()
            ->mapWithKeys(fn (Media $media): array => [$media->id => [
                'url' => $this->presenter->url($media),
                'alt' => $media->text('alt', $locale),
                'width' => $media->width,
                'height' => $media->height,
                'srcset' => $this->presenter->srcset($media),
            ]])->all();
    }
}
