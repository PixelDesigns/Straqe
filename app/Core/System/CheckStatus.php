<?php

declare(strict_types=1);

namespace App\Core\System;

enum CheckStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Error = 'error';
}
