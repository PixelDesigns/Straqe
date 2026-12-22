<?php

declare(strict_types=1);

namespace App\Media\Images;

final readonly class ImageSize
{
    /** A cropped size fills width × height around the focal point, the others keep the proportions. */
    public function __construct(public string $name, public int $width, public ?int $height, public bool $crop) {}
}
