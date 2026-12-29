<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Intervention\Image\Config;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * The pictures of the reviews: drawn anew, so nothing else that was in the
 * file (where it was taken) is kept, and never in a public folder. They are
 * given out by ReviewPages, only when the review is shown.
 */
final readonly class ReviewPhotos
{
    public const string FOLDER = 'shop-reviews';

    public const int MAX = 3;

    public const array EXTENSIONS = ['webp', 'jpg'];

    private const array MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    private const int MAX_BYTES = 8 * 1024 * 1024;

    /** What 128 MB of memory can open; the form makes them smaller before sending. */
    private const int MAX_PIXELS = 13_000_000;

    private const int LARGE = 1600;

    private const int SMALL = 320;

    /** @return string|null what is wrong with it: a key of the texts */
    public function check(UploadedFile $file): ?string
    {
        if (! $file->isValid() || (int) $file->getSize() > self::MAX_BYTES) {
            return 'photo_size';
        }

        $size = in_array($file->getMimeType(), self::MIMES, true) ? @getimagesize($file->getPathname()) : false;

        return match (true) {
            $size === false || ! in_array($size['mime'], self::MIMES, true) => 'photo_type',
            $size[0] * $size[1] > self::MAX_PIXELS => 'photo_size',
            default => null,
        };
    }

    /** @return array{id: string, extension: string, width: int, height: int}|null null: it cannot be opened */
    public function store(UploadedFile $file): ?array
    {
        $id = Str::lower((string) Str::ulid());

        try {
            $config = new Config(autoOrientation: true, decodeAnimation: false, strip: true);
            $manager = new ImageManager(extension_loaded('imagick') ? new ImagickDriver($config) : new GdDriver($config));
            $extension = $manager->driver->supports('webp') ? 'webp' : 'jpg';
            $encoder = $extension === 'webp' ? new WebpEncoder(quality: 80, strip: true) : new JpegEncoder(quality: 82, strip: true);
            $image = $manager->decodePath($file->getPathname())->scaleDown(self::LARGE, self::LARGE);
            $size = ['width' => $image->width(), 'height' => $image->height()];
            File::ensureDirectoryExists(self::folder(), 0755);
            $image->encode($encoder)->save(self::path($id, $extension));
            $image->cover(self::SMALL, self::SMALL)->encode($encoder)->save(self::path($id, $extension, small: true));
        } catch (Throwable $exception) {
            report($exception);
            File::delete(array_merge(...array_map(fn (string $ending): array => self::files($id, $ending), self::EXTENSIONS)));

            return null;
        }

        return ['id' => $id, 'extension' => $extension, ...$size];
    }

    /** @param iterable<ReviewPhoto> $photos whose rows are gone */
    public function delete(iterable $photos): void
    {
        $files = [];

        foreach ($photos as $photo) {
            array_push($files, ...self::files($photo->id, $photo->extension));
        }

        DB::afterCommit(fn () => File::delete($files));
    }

    public static function path(string $id, string $extension, bool $small = false): string
    {
        return self::folder().'/'.$id.($small ? '-s' : '').'.'.$extension;
    }

    public static function folder(): string
    {
        return storage_path('app/private/'.self::FOLDER);
    }

    /** @return list<string> */
    private static function files(string $id, string $extension): array
    {
        return [self::path($id, $extension), self::path($id, $extension, small: true)];
    }
}
