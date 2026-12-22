<?php

declare(strict_types=1);

namespace App\Media\Uploads;

use App\Media\Models\MediaKind;

final readonly class InspectedFile
{
    public function __construct(
        public string $extension,
        public string $mime,
        public MediaKind $kind,
        public ?int $width,
        public ?int $height,
    ) {}
}
