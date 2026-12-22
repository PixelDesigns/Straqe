<?php

declare(strict_types=1);

namespace App\Media\Models;

/** The groups that the type filter and the "accept" option of media fields use. */
enum MediaKind: string
{
    case Image = 'image';
    case Video = 'video';
    case Audio = 'audio';
    case Document = 'document';
    /** Web fonts for the design system of the builder. */
    case Font = 'font';
}
