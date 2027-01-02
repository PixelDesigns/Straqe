<?php

declare(strict_types=1);

namespace App\Media\Images;

use App\Core\System\Value;

/**
 * The sizes and formats of the images, from site/config/media.json. Missing
 * or wrong values fall back to the defaults, and problems() tells about them.
 */
final class MediaConfig
{
    /** The admin needs this one for its grid, so a site may change it but not remove it. */
    public const string THUMBNAIL = 'thumbnail';

    /** Not a size: the original itself in WebP and AVIF. */
    public const string FULL = 'full';

    private const array DEFAULTS = [
        'max_dimension' => 2560,
        'formats' => ['webp', 'avif'],
        'quality' => ['jpg' => 82, 'png' => 90, 'webp' => 80, 'avif' => 60],
        'sizes' => [
            'thumbnail' => ['width' => 400, 'height' => 400, 'crop' => true],
            'small' => ['width' => 640],
            'medium' => ['width' => 1024],
            'large' => ['width' => 1600],
            'xlarge' => ['width' => 2400],
        ],
    ];

    /** @var array<string, mixed>|null */
    private ?array $loaded = null;

    /** @var list<string> */
    private array $problems = [];

    public function __construct(private readonly string $file) {}

    /** Longest side of the stored original. */
    public function maxDimension(): int
    {
        $value = $this->get('max_dimension');

        return is_int($value) && $value >= 400 && $value <= 10000 ? $value : self::DEFAULTS['max_dimension'];
    }

    /** @return list<string> extra formats beside the original one: webp, avif */
    public function formats(): array
    {
        $formats = $this->get('formats');

        return is_array($formats) ? array_values(array_intersect(['webp', 'avif'], Value::strings($formats))) : self::DEFAULTS['formats'];
    }

    public function quality(string $format): int
    {
        $quality = $this->get('quality');
        $value = is_array($quality) ? ($quality[$format] ?? null) : null;

        return is_int($value) && $value >= 1 && $value <= 100 ? $value : (self::DEFAULTS['quality'][$format] ?? 85);
    }

    /** @return array<string, ImageSize> largest first */
    public function sizes(): array
    {
        $raw = $this->get('sizes');
        $raw = is_array($raw) ? $raw : self::DEFAULTS['sizes'];
        $raw[self::THUMBNAIL] ??= self::DEFAULTS['sizes'][self::THUMBNAIL];
        $sizes = [];

        foreach ($raw as $name => $size) {
            $width = is_array($size) ? ($size['width'] ?? null) : null;
            $height = is_array($size) ? ($size['height'] ?? null) : null;

            if (! is_string($name) || preg_match('/^[a-z][a-z0-9_]{0,31}$/', $name) !== 1 || ! is_int($width) || $width < 16 || $width > 10000 || ($height !== null && (! is_int($height) || $height < 16))) {
                continue;
            }

            $crop = ($size['crop'] ?? false) === true && $height !== null;
            $sizes[$name] = new ImageSize($name, $width, $height, $crop);
        }

        uasort($sizes, fn (ImageSize $a, ImageSize $b): int => $b->width <=> $a->width);

        return $sizes;
    }

    /** @return list<string> */
    public function problems(): array
    {
        $this->get('sizes');

        return $this->problems;
    }

    private function get(string $key): mixed
    {
        if ($this->loaded === null) {
            $this->loaded = self::DEFAULTS;

            if (is_file($this->file)) {
                $json = json_decode((string) file_get_contents($this->file), true);

                if (is_array($json)) {
                    $this->loaded = [...self::DEFAULTS, ...Value::map($json)];
                } else {
                    $this->problems[] = 'site/config/media.json: '.json_last_error_msg();
                }
            }
        }

        return $this->loaded[$key] ?? null;
    }
}
