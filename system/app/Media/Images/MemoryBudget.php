<?php

declare(strict_types=1);

namespace App\Media\Images;

/**
 * Whether an image fits in the memory of PHP. GD keeps every pixel in four
 * bytes, and turning or resizing makes a second copy for a moment.
 */
class MemoryBudget
{
    private const int MAX_RAISE = 1024 * 1024 * 1024;

    private const int MARGIN = 24 * 1024 * 1024;

    public static function forImage(int $width, int $height, bool $usesImagick): int
    {
        // ImageMagick keeps its pixels outside PHP, and on disk when it has to.
        return $usesImagick ? 16 * 1024 * 1024 : $width * $height * 9;
    }

    public function canAfford(int $bytes): bool
    {
        return memory_get_usage() + $bytes + self::MARGIN <= $this->limit();
    }

    /** Asks for more memory, as far as the host lets us. */
    public function raiseFor(int $bytes): bool
    {
        if ($this->canAfford($bytes)) {
            return true;
        }

        $wanted = memory_get_usage() + $bytes + self::MARGIN;

        if ($wanted > self::MAX_RAISE) {
            return false;
        }

        @ini_set('memory_limit', (string) (int) ceil($wanted / 1048576).'M');

        return $this->canAfford($bytes);
    }

    public function limit(): int
    {
        $limit = trim((string) ini_get('memory_limit'));

        if ($limit === '' || $limit === '-1') {
            return PHP_INT_MAX;
        }

        return ini_parse_quantity($limit);
    }
}
