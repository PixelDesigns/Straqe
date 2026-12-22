<?php

declare(strict_types=1);

namespace App\Media\Models;

enum MediaStatus: string
{
    /** Uploaded, the image is still being cleaned and resized. */
    case Pending = 'pending';
    case Ready = 'ready';
    /** Too large for the memory of the server: only the original exists. */
    case Limited = 'limited';
    /** The image could not be read. The original is kept. */
    case Failed = 'failed';

    public function isFinished(): bool
    {
        return $this !== self::Pending;
    }
}
