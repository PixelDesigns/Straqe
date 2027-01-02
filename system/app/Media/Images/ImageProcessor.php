<?php

declare(strict_types=1);

namespace App\Media\Images;

use App\Media\Library\MediaStorage;
use App\Media\Models\Media;
use App\Media\Models\MediaStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Intervention\Image\Config;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Encoders\AvifEncoder;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\DriverInterface;
use Intervention\Image\Interfaces\EncoderInterface;
use Intervention\Image\Interfaces\ImageInterface;
use Throwable;

/**
 * Cleans an uploaded image and makes its sizes. The work is done in steps,
 * so it can stop at a deadline and go on in the next run (spec 3.3).
 *
 *   1. The original: camera data removed, at most max_dimension large.
 *   2. Each size of site/config/media.json, in the original format and in
 *      WebP and AVIF when the server can write them; the original too, at
 *      the end. The .htaccess hands those out under the original's address.
 */
class ImageProcessor
{
    private ?ImageManager $manager = null;

    private ?DriverInterface $driver = null;

    public function __construct(
        private readonly MediaStorage $storage,
        private readonly MediaConfig $config,
        private readonly MemoryBudget $memory,
    ) {}

    /**
     * @param  bool  $inBackground  only the queue may ask for more memory or give up on an image
     * @return bool whether the image is finished
     */
    public function work(Media $media, float $deadline, bool $inBackground): bool
    {
        $lock = Cache::lock("cms.media.{$media->id}", 120);

        if (! $lock->get()) {
            return false;
        }

        try {
            $media->refresh();

            if (is_file($this->storage->pendingPath($media)) && ! $this->processOriginal($media, $inBackground)) {
                return false;
            }

            return $this->makeSizes($media, $deadline, $inBackground);
        } finally {
            $lock->release();
        }
    }

    /**
     * The sizes that a new image needs. Those larger than the image itself are left out.
     *
     * @return list<string>
     */
    public function sizesFor(int $width, int $height): array
    {
        $names = [];

        foreach ($this->config->sizes() as $name => $size) {
            if ($size->crop || $size->width < $width || ($size->height !== null && $size->height < $height)) {
                $names[] = $name;
            }
        }

        return [...$names, MediaConfig::FULL];
    }

    /** Deletes the files of the given sizes and puts them back in the queue. */
    public function redo(Media $media, ?callable $filter = null): void
    {
        $variants = $media->variants;
        $sizes = $variants['sizes'] ?? [];
        $redo = $filter === null ? array_keys($sizes) : array_keys(array_filter($sizes, $filter, ARRAY_FILTER_USE_KEY));

        foreach ($redo as $name) {
            foreach ($sizes[$name]['files'] as $file) {
                $this->storage->delete($file);
                @unlink($this->storage->protectedRoot().'/'.$file);
            }

            unset($sizes[$name]);
        }

        $variants['sizes'] = $sizes;
        $variants['pending'] = array_values(array_unique([...($variants['pending'] ?? []), ...$redo]));
        $media->variants = $variants;
    }

    public function usesImagick(): bool
    {
        return extension_loaded('imagick') && class_exists(\Imagick::class);
    }

    /** @return list<string> formats this server can write */
    public function writableFormats(): array
    {
        return array_values(array_filter(['jpg', 'png', 'webp', 'avif'], fn (string $format): bool => $this->driver()->supports($format)));
    }

    /** @return bool false when it has to wait for the queue */
    private function processOriginal(Media $media, bool $inBackground): bool
    {
        $source = $this->storage->pendingPath($media);
        [$width, $height] = self::dimensions($source);
        $max = $this->config->maxDimension();

        // Small enough: kept as it is, only the camera data goes. No quality is lost.
        if ($width <= $max && $height <= $max) {
            $this->publishAsIs($media, MediaStatus::Pending);

            return true;
        }

        $needed = MemoryBudget::forImage($width, $height, $this->usesImagick());

        if (! ($inBackground ? $this->memory->raiseFor($needed) : $this->memory->canAfford($needed))) {
            if ($inBackground) {
                $this->publishAsIs($media, MediaStatus::Limited, 'too_large');
            }

            return $inBackground;
        }

        try {
            $image = $this->manager()->decodePath($source)->scaleDown($max, $max);
            $target = $this->storage->pathFor($media, $media->path);
            File::ensureDirectoryExists(dirname($target), 0755);
            $image->encode($this->encoder($media->extension, main: true))->save($target);
        } catch (Throwable $exception) {
            report($exception);
            $this->publishAsIs($media, MediaStatus::Failed, 'unreadable');

            return true;
        }

        @unlink($source);
        $media->width = $image->width();
        $media->height = $image->height();
        $media->size = (int) filesize($target);
        $media->variants = ['sizes' => [], 'pending' => $this->sizesFor($media->width, $media->height)];
        $media->save();

        return true;
    }

    private function makeSizes(Media $media, float $deadline, bool $inBackground): bool
    {
        $pending = $media->variants['pending'] ?? [];

        if ($pending === []) {
            if ($media->status === MediaStatus::Pending) {
                $media->status = MediaStatus::Ready;
                $media->save();
            }

            return true;
        }

        $path = $this->storage->pathFor($media, $media->path);
        [$width, $height] = self::dimensions($path);
        $needed = MemoryBudget::forImage($width, $height, $this->usesImagick());

        if (! ($inBackground ? $this->memory->raiseFor($needed) : $this->memory->canAfford($needed))) {
            if ($inBackground) {
                $media->status = MediaStatus::Limited;
                $media->variants = [...$media->variants, 'pending' => [], 'note' => 'too_large'];
                $media->save();
            }

            return $inBackground;
        }

        try {
            $image = $this->manager()->decodePath($path);
        } catch (Throwable $exception) {
            report($exception);
            $media->status = MediaStatus::Failed;
            $media->variants = [...$media->variants, 'pending' => [], 'note' => 'unreadable'];
            $media->save();

            return true;
        }

        $sizes = $this->config->sizes();

        while ($pending !== [] && microtime(true) < $deadline) {
            $name = array_shift($pending);
            $variants = $media->variants;

            if ($name === MediaConfig::FULL) {
                $variants['sizes'][$name] = $this->makeFull($media, $image);
            } elseif (isset($sizes[$name])) {
                $variants['sizes'][$name] = $this->makeSize($media, clone $image, $sizes[$name]);
            }

            $variants['pending'] = $pending;
            $media->variants = $variants;

            if ($pending === []) {
                $media->status = MediaStatus::Ready;
            }

            // After each size, so a stopped run loses at most one.
            $media->save();
        }

        return $pending === [];
    }

    /** @return array{width: int, height: int, files: array<string, string>} */
    private function makeSize(Media $media, ImageInterface $image, ImageSize $size): array
    {
        if ($size->crop && $size->height !== null) {
            [$cropWidth, $cropHeight, $x, $y] = self::cropBox($image->width(), $image->height(), $size->width, $size->height, $media->focal_x ?? 0.5, $media->focal_y ?? 0.5);
            $image->crop($cropWidth, $cropHeight, $x, $y)->scaleDown($size->width, $size->height);
        } else {
            $image->scaleDown($size->width, $size->height);
        }

        $files = $this->write($media, $image, "-{$image->width()}x{$image->height()}", array_unique([$media->extension, ...$this->config->formats()]));

        return ['width' => $image->width(), 'height' => $image->height(), 'files' => $files];
    }

    /** @return array{width: int, height: int, files: array<string, string>} */
    private function makeFull(Media $media, ImageInterface $image): array
    {
        $formats = in_array($media->extension, ['jpg', 'jpeg', 'png'], true) ? $this->config->formats() : [];

        return ['width' => $image->width(), 'height' => $image->height(), 'files' => $this->write($media, $image, '', $formats)];
    }

    /**
     * @param  array<string>  $formats
     * @return array<string, string> the paths by format
     */
    private function write(Media $media, ImageInterface $image, string $suffix, array $formats): array
    {
        $stem = substr($media->path, 0, -strlen($media->extension) - 1).$suffix;
        $files = [];

        foreach ($formats as $format) {
            if (! in_array($format, $this->writableFormats(), true)) {
                continue;
            }

            $relative = "{$stem}.{$format}";
            $image->encode($this->encoder($format))->save($this->storage->pathFor($media, $relative));
            $files[$format] = $relative;
        }

        return $files;
    }

    /**
     * The largest part of the image with the proportions of the size, as close
     * to the focal point in its middle as the edges allow.
     *
     * @return array{int, int, int, int} width, height, left, top
     */
    public static function cropBox(int $width, int $height, int $targetWidth, int $targetHeight, float $focalX, float $focalY): array
    {
        $ratio = $targetWidth / $targetHeight;
        [$cropWidth, $cropHeight] = $width / $height > $ratio
            ? [(int) round($height * $ratio), $height]
            : [$width, (int) round($width / $ratio)];

        $x = (int) round(min(max($focalX * $width - $cropWidth / 2, 0), $width - $cropWidth));
        $y = (int) round(min(max($focalY * $height - $cropHeight / 2, 0), $height - $cropHeight));

        return [max(1, $cropWidth), max(1, $cropHeight), $x, $y];
    }

    /** Moves the upload to its place without decoding it. A JPEG still loses its camera data. */
    private function publishAsIs(Media $media, MediaStatus $status, ?string $note = null): void
    {
        $source = $this->storage->pendingPath($media);
        $target = $this->storage->pathFor($media, $media->path);
        $this->storage->prepare();
        File::ensureDirectoryExists(dirname($target), 0755);

        ImageMetadata::strip($source, $media->extension);

        File::move($source, $target);
        [$width, $height] = self::dimensions($target);
        $media->width = $width ?: $media->width;
        $media->height = $height ?: $media->height;
        $media->size = (int) filesize($target);
        $media->status = $status;
        $media->variants = $status === MediaStatus::Pending
            ? ['sizes' => [], 'pending' => $this->sizesFor($width, $height)]
            : ['sizes' => [], 'pending' => [], ...($note === null ? [] : ['note' => $note])];
        $media->save();
    }

    /**
     * As it stands: a JPEG photo taken upright may be stored lying, with an
     * EXIF note to turn it.
     *
     * @return array{int, int}
     */
    private static function dimensions(string $path): array
    {
        $size = @getimagesize($path);

        if ($size === false) {
            return [0, 0];
        }

        $exif = $size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $turned = is_array($exif) && in_array($exif['Orientation'] ?? 1, [5, 6, 7, 8], true);

        return $turned ? [$size[1], $size[0]] : [$size[0], $size[1]];
    }

    private function encoder(string $format, bool $main = false): EncoderInterface
    {
        $quality = $main ? 90 : $this->config->quality($format);

        return match ($format) {
            'png' => new PngEncoder(strip: true),
            'webp' => new WebpEncoder(quality: $quality, strip: true),
            'avif' => new AvifEncoder(quality: $quality, strip: true),
            default => new JpegEncoder(quality: $quality, progressive: true, strip: true),
        };
    }

    private function manager(): ImageManager
    {
        return $this->manager ??= new ImageManager($this->driver());
    }

    private function driver(): DriverInterface
    {
        if ($this->driver === null) {
            $config = new Config(autoOrientation: true, decodeAnimation: false, strip: true);

            if ($this->usesImagick()) {
                // Beyond these ImageMagick works on disk instead of in memory.
                \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_MEMORY, 64 * 1024 * 1024);
                \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_MAP, 128 * 1024 * 1024);
            }

            $this->driver = $this->usesImagick() ? new ImagickDriver($config) : new GdDriver($config);
        }

        return $this->driver;
    }
}
