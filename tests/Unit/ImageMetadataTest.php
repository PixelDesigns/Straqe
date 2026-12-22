<?php

declare(strict_types=1);

use App\Media\Images\ImageMetadata;

function pngChunk(string $type, string $data): string
{
    return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
}

function webpChunk(string $type, string $data): string
{
    return $type.pack('V', strlen($data)).$data.(strlen($data) % 2 === 1 ? "\0" : '');
}

function stripped(string $data, string $extension): string
{
    $file = (string) tempnam(sys_get_temp_dir(), 'cms');
    file_put_contents($file, $data);
    ImageMetadata::strip($file, $extension);
    $result = (string) file_get_contents($file);
    unlink($file);

    return $result;
}

test('a PNG loses its notes and stays the same picture', function (): void {
    $image = imagecreatetruecolor(3, 2);
    imagesetpixel($image, 1, 1, 0xFF8800);
    ob_start();
    imagepng($image);
    $clean = (string) ob_get_clean();
    // After the header chunk (8 + 25 bytes).
    $noted = substr($clean, 0, 33).pngChunk('eXIf', 'GPS 47.49').pngChunk('tEXt', "Author\0Titok").pngChunk('iTXt', 'XMP').substr($clean, 33).'utána';
    $result = stripped($noted, 'png');

    expect($result)->toBe($clean)->and(imagecolorat(imagecreatefromstring($result), 1, 1))->toBe(0xFF8800);
});

test('a WebP loses its notes and stays the same picture', function (): void {
    $image = imagecreatetruecolor(4, 4);
    ob_start();
    imagewebp($image, null, 80);
    $picture = substr((string) ob_get_clean(), 12);
    $header = fn (int $flags): string => webpChunk('VP8X', chr($flags)."\0\0\0\x03\0\0\x03\0\0");
    $file = fn (string $body): string => 'RIFF'.pack('V', strlen($body) + 4).'WEBP'.$body;
    $result = stripped($file($header(0x0C).$picture.webpChunk('EXIF', 'GPS 47').webpChunk('XMP ', 'titok')), 'webp');

    expect($result)->toBe($file($header(0).$picture))->and(imagesx(imagecreatefromstring($result)))->toBe(4);
});

test('what is cut off or something else stays as it is', function (string $data, string $extension): void {
    expect(stripped($data, $extension))->toBe($data);
})->with([
    ["\x89PNG\r\n\x1a\n".pack('N', 900).'IHDRabc', 'png'],
    ['nem kép', 'png'],
    ['RIFF'.pack('V', 4).'WEBPVP8 '.pack('V', 900).'x', 'webp'],
    ['GIF89a…', 'gif'],
]);
