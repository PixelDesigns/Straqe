<?php

declare(strict_types=1);

namespace App\Core\System;

use App\Core\Settings\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

final readonly class Cron
{
    public const int LATE_AFTER_MINUTES = 10;

    public function __construct(private Settings $settings) {}

    public function recordRun(): void
    {
        $this->settings->set(['system.cron_last_run' => now()->toIso8601String()]);
    }

    public function lastRun(): ?CarbonInterface
    {
        $value = $this->settings->get('system.cron_last_run');

        return is_string($value) ? Date::parse($value) : null;
    }

    public function isLate(): bool
    {
        return $this->lastRun()?->lt(now()->subMinutes(self::LATE_AFTER_MINUTES)) ?? true;
    }

    /** For the "Command" field of cPanel → Cron Jobs, which asks for the timing separately. */
    public function command(): string
    {
        // PHP_BINARY is the web server's PHP here; the CLI one sits in PHP_BINDIR.
        return sprintf(
            '%s %s schedule:run >/dev/null 2>&1',
            PHP_BINDIR.'/php',
            escapeshellarg(base_path('artisan')),
        );
    }
}
