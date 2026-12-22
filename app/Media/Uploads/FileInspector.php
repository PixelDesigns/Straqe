<?php

declare(strict_types=1);

namespace App\Media\Uploads;

use App\Media\MediaException;
use App\Media\Models\MediaKind;
use finfo;

/**
 * Decides from the content, not from the name, whether a file is what it
 * claims to be (spec 10). An SVG is rewritten in place by the cleaner.
 */
final readonly class FileInspector
{
    public const int MAX_PIXELS = 100_000_000;

    public function __construct(private SvgCleaner $svg) {}

    /** The extension is allowed by now. */
    public function inspect(string $path, string $extension): InspectedFile
    {
        $detected = (new finfo(FILEINFO_MIME_TYPE))->file($path);

        if (! is_string($detected) || ! in_array($detected, FileTypes::mimes($extension), true)) {
            throw MediaException::because('content_mismatch', ['type' => strtoupper($extension)]);
        }

        if ($extension === 'svg') {
            return $this->cleanSvg($path);
        }

        // libmagic finds a PDF after a script too. Such a file is never needed.
        if (! in_array($extension, ['txt', 'csv'], true) && preg_match('/<\?(php|=)/i', (string) file_get_contents($path, length: 4096)) === 1) {
            throw MediaException::because('content_mismatch', ['type' => strtoupper($extension)]);
        }

        $kind = FileTypes::kind($extension);
        [$width, $height] = [null, null];

        if ($kind === MediaKind::Image) {
            $size = @getimagesize($path);

            if ($size === false || $size[0] < 1 || $size[1] < 1) {
                throw MediaException::because('content_mismatch', ['type' => strtoupper($extension)]);
            }

            // A small file can unfold to gigabytes: no photo is this large.
            if ($size[0] * $size[1] > self::MAX_PIXELS) {
                throw MediaException::because('too_many_pixels', ['max' => intdiv(self::MAX_PIXELS, 1_000_000)]);
            }

            [$width, $height] = [$size[0], $size[1]];
        }

        return new InspectedFile($extension, FileTypes::mime($extension), $kind, $width, $height);
    }

    private function cleanSvg(string $path): InspectedFile
    {
        $clean = $this->svg->clean((string) file_get_contents($path));

        if ($clean === null) {
            throw MediaException::because('content_mismatch', ['type' => 'SVG']);
        }

        file_put_contents($path, $clean);
        [$width, $height] = self::svgSize($clean);

        return new InspectedFile('svg', 'image/svg+xml', MediaKind::Image, $width, $height);
    }

    /** @return array{int|null, int|null} from width and height, or the viewBox */
    private static function svgSize(string $svg): array
    {
        $root = (string) (preg_match('/<svg\b[^>]*>/i', $svg, $match) === 1 ? $match[0] : '');
        $number = fn (string $name): ?int => preg_match('/\s'.$name.'="\s*([\d.]+)(px)?\s*"/i', $root, $m) === 1 ? (int) round((float) $m[1]) : null;
        [$width, $height] = [$number('width'), $number('height')];

        if (($width === null || $height === null) && preg_match('/viewBox="\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/i', $root, $m) === 1) {
            [$width, $height] = [(int) round((float) $m[1]), (int) round((float) $m[2])];
        }

        return [$width ?: null, $height ?: null];
    }
}
