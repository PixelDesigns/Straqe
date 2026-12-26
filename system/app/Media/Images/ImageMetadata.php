<?php

declare(strict_types=1);

namespace App\Media\Images;

/**
 * Takes the camera's and the editor's notes (GPS position, names) out of an
 * original that is kept as it was uploaded, without decoding it.
 */
final class ImageMetadata
{
    private const array PNG_DROPPED = ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'];

    public static function strip(string $path, string $extension): void
    {
        match ($extension) {
            'jpg' => JpegMetadata::strip($path),
            'png' => self::rewrite($path, self::png(...)),
            'webp' => self::rewrite($path, self::webp(...)),
            default => null,
        };
    }

    /** @param  callable(string): ?string  $clean */
    private static function rewrite(string $path, callable $clean): void
    {
        $data = (string) file_get_contents($path);
        $result = $clean($data);

        if ($result !== null && $result !== $data) {
            file_put_contents($path, $result);
        }
    }

    /** @return string|null null when it is not read for sure: left as it is */
    private static function png(string $data): ?string
    {
        if (! str_starts_with($data, "\x89PNG\r\n\x1a\n")) {
            return null;
        }

        $kept = substr($data, 0, 8);

        for ($at = 8; $at + 12 <= strlen($data); $at += $size) {
            /** @var array{1: int} $length */
            $length = unpack('N', substr($data, $at, 4));
            $size = 12 + $length[1];
            $type = substr($data, $at + 4, 4);

            if ($at + $size > strlen($data)) {
                return null;
            }

            if (! in_array($type, self::PNG_DROPPED, true)) {
                $kept .= substr($data, $at, $size);
            }

            if ($type === 'IEND') {
                return $kept;
            }
        }

        return null;
    }

    private static function webp(string $data): ?string
    {
        if (! str_starts_with($data, 'RIFF') || substr($data, 8, 4) !== 'WEBP') {
            return null;
        }

        $kept = '';

        for ($at = 12; $at + 8 <= strlen($data); $at += $size) {
            /** @var array{1: int} $length */
            $length = unpack('V', substr($data, $at + 4, 4));
            $size = 8 + $length[1] + $length[1] % 2;
            $type = substr($data, $at, 4);
            $chunk = substr($data, $at, $size);

            if ($at + 8 + $length[1] > strlen($data)) {
                return null;
            }

            if ($type === 'EXIF' || $type === 'XMP ') {
                continue;
            }

            if ($type === 'VP8X') {
                // The header also says whether there is EXIF (8) and XMP (4).
                $chunk[8] = chr(ord($chunk[8]) & ~0x0C);
            }

            $kept .= $chunk;
        }

        return $kept === '' ? null : 'RIFF'.pack('V', strlen($kept) + 4).'WEBP'.$kept;
    }
}
