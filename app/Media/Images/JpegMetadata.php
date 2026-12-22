<?php

declare(strict_types=1);

namespace App\Media\Images;

/**
 * Removes camera data (EXIF with the GPS position, XMP, IPTC, comments) from
 * a JPEG without decoding it, for images too large to process. Only the
 * orientation is written back, so the photo still stands the right way.
 */
final class JpegMetadata
{
    /** APP1 (EXIF, XMP), APP13 (IPTC) and comments. ICC colours (APP2) and the rest stay. */
    private const array DROPPED = [0xE1, 0xED, 0xFE];

    public static function strip(string $path): bool
    {
        $data = (string) file_get_contents($path);

        if (! str_starts_with($data, "\xFF\xD8")) {
            return false;
        }

        $orientation = self::orientation($path);
        $kept = "\xFF\xD8";
        $position = 2;
        $length = strlen($data);

        while ($position + 4 <= $length && $data[$position] === "\xFF") {
            $marker = ord($data[$position + 1]);

            // Start of the image data: the rest is copied as it is.
            if ($marker === 0xDA) {
                break;
            }

            $size = self::word(substr($data, $position + 2, 2));

            if ($size < 2 || $position + 2 + $size > $length) {
                return false;
            }

            if (! in_array($marker, self::DROPPED, true)) {
                $kept .= substr($data, $position, 2 + $size);
            }

            $position += 2 + $size;
        }

        if ($position >= $length || $data[$position] !== "\xFF") {
            return false;
        }

        // After the JFIF header if there is one, otherwise first.
        $exif = $orientation > 1 ? self::orientationSegment($orientation) : '';
        $split = str_starts_with(substr($kept, 2), "\xFF\xE0") ? 4 + self::word(substr($kept, 4, 2)) : 2;
        $kept = substr($kept, 0, $split).$exif.substr($kept, $split);

        return file_put_contents($path, $kept.substr($data, $position)) !== false;
    }

    /** A big-endian 16-bit number. */
    private static function word(string $bytes): int
    {
        return strlen($bytes) === 2 ? ord($bytes[0]) << 8 | ord($bytes[1]) : 0;
    }

    private static function orientation(string $path): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        $exif = @exif_read_data($path);
        $value = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;

        return is_int($value) && $value >= 1 && $value <= 8 ? $value : 1;
    }

    /** The smallest EXIF block: one IFD with the orientation in it. */
    private static function orientationSegment(int $orientation): string
    {
        $tiff = "MM\x00\x2A\x00\x00\x00\x08"
            ."\x00\x01"
            ."\x01\x12\x00\x03\x00\x00\x00\x01".pack('n', $orientation)."\x00\x00"
            ."\x00\x00\x00\x00";
        $payload = "Exif\x00\x00".$tiff;

        return "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
    }
}
