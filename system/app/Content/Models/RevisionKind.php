<?php

declare(strict_types=1);

namespace App\Content\Models;

enum RevisionKind: string
{
    case Autosave = 'autosave';
    case Manual = 'manual';
    case Publish = 'publish';
    case Restore = 'restore';
}
