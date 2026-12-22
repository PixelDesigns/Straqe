<?php

declare(strict_types=1);

namespace App\Content\Http\Requests;

use App\Content\Models\EntryStatus;

/** The same content, but it may be unfinished and nothing gets published. */
class AutosaveRequest extends EntryRequest
{
    protected function status(): EntryStatus
    {
        return EntryStatus::Draft;
    }
}
