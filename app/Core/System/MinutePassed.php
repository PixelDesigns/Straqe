<?php

declare(strict_types=1);

namespace App\Core\System;

/** Sent at every run of the cron (a minute, on some hosts five), for the short regular tasks of the modules. */
final readonly class MinutePassed {}
