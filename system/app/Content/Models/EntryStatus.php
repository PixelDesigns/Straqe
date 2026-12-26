<?php

declare(strict_types=1);

namespace App\Content\Models;

enum EntryStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Private = 'private';
    case Trash = 'trash';

    /** Whether somebody besides the editors can, or soon will, see the entry. */
    public function isReleased(): bool
    {
        return in_array($this, [self::Scheduled, self::Published, self::Private], true);
    }
}
