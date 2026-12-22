<?php

declare(strict_types=1);

namespace App\Core\Install;

use Illuminate\Support\Facades\File;

/**
 * Whether this copy is installed. The marker file locks the installer for
 * good; updates never touch storage/, so it stays in place.
 */
final readonly class Installation
{
    public function __construct(private string $markerFile) {}

    public function isInstalled(): bool
    {
        return is_file($this->markerFile);
    }

    public function markInstalled(): void
    {
        File::ensureDirectoryExists(dirname($this->markerFile));
        File::put($this->markerFile, json_encode([
            'version' => self::version(),
            'installed_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n", true);
    }

    public static function version(): string
    {
        return trim((string) @file_get_contents(base_path('VERSION')));
    }
}
