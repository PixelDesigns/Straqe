<?php

declare(strict_types=1);

namespace App\Media\Jobs;

use App\Media\Images\ImageMetadata;
use App\Media\Images\ImageProcessor;
use App\Media\Library\MediaStorage;
use App\Media\Library\ProtectedFiles;
use App\Media\Models\Media;
use App\Media\Models\MediaStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Throwable;

/** Works on an image until the deadline, then queues itself for the rest. */
class ProcessMedia implements ShouldQueue
{
    use Queueable;

    /** A run that dies of memory counts as a try as well. */
    public int $tries = 3;

    /** The worker stops after 50 seconds (spec 3.3). */
    private const int SECONDS = 35;

    public function __construct(public readonly string $mediaId) {}

    public function handle(ImageProcessor $processor): void
    {
        $media = Media::query()->find($this->mediaId);

        if ($media === null || ($media->status->isFinished() && ($media->variants['pending'] ?? []) === [])) {
            return;
        }

        if (! $processor->work($media, microtime(true) + self::SECONDS, inBackground: true)) {
            // Another run holds the image, or the deadline came: a little later.
            self::dispatch($this->mediaId)->delay(5);

            return;
        }

        // The sizes of a protected image go out of the public folder too (M11.4).
        app(ProtectedFiles::class)->apply($media->refresh());
    }

    /** The original stays usable, only the sizes are missing. */
    public function failed(?Throwable $exception): void
    {
        $media = Media::query()->find($this->mediaId);

        if ($media === null) {
            return;
        }

        $storage = app(MediaStorage::class);
        $pending = $storage->pendingPath($media);

        if (is_file($pending)) {
            $storage->prepare();
            File::ensureDirectoryExists(dirname($storage->pathFor($media, $media->path)), 0755);
            ImageMetadata::strip($pending, $media->extension);

            File::move($pending, $storage->pathFor($media, $media->path));
        }

        $media->status = MediaStatus::Failed;
        $media->variants = [...$media->variants, 'pending' => [], 'note' => 'unreadable'];
        $media->save();
    }
}
