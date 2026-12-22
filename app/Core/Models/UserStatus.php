<?php

declare(strict_types=1);

namespace App\Core\Models;

enum UserStatus: string
{
    case Active = 'active';
    case Invited = 'invited';
    case Disabled = 'disabled';
}
