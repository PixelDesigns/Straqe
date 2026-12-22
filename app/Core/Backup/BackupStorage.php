<?php

declare(strict_types=1);

namespace App\Core\Backup;

/** Where the backups are: outside the public folder, each with a work folder while it is made. */
final readonly class BackupStorage
{
    public function root(): string
    {
        return self::folder();
    }

    /** CMS_BACKUP_PATH can move it (the tests keep theirs apart); relative to the site's folder. */
    public static function folder(): string
    {
        $configured = config('cms.backup_path');

        if (! is_string($configured) || $configured === '') {
            return storage_path('app/private/backups');
        }

        return str_starts_with($configured, '/') ? rtrim($configured, '/') : base_path(rtrim($configured, '/'));
    }

    public function path(Backup $backup): string
    {
        return $this->root().'/'.($backup->file ?? $backup->id.'.zip');
    }

    public function work(Backup $backup): string
    {
        return $this->root().'/work-'.strtolower($backup->id);
    }
}
