<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\Settings\Settings;
use RuntimeException;
use ZipArchive;

/**
 * The password of the backups (audit 2026-12, D-132): with one set, the
 * database and the files are encrypted inside the ZIP (AES-256), so a copy
 * at Dropbox, on an FTP server or on somebody's laptop is unreadable
 * without it. The manifest stays readable: it tells only the version and
 * the date. Whoever restores on another site needs the same password.
 */
final readonly class BackupPassword
{
    public const string SETTING = 'backup.password';

    public function __construct(private Settings $settings) {}

    public function get(): string
    {
        return $this->settings->string(self::SETTING);
    }

    public function isSet(): bool
    {
        return $this->get() !== '';
    }

    /** Encrypts an entry just added; without a password it stays as it is. */
    public function protect(ZipArchive $zip, string $entry): void
    {
        $password = $this->get();

        if ($password === '') {
            return;
        }

        // Rather no backup than one that only looks protected.
        if (! ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256) || ! $zip->setEncryptionName($entry, ZipArchive::EM_AES_256, $password)) {
            throw new RuntimeException('This server cannot encrypt a ZIP: take the password of the backups off, or ask the host for a newer zip extension.');
        }
    }

    public function unlock(ZipArchive $zip): void
    {
        if ($this->isSet()) {
            $zip->setPassword($this->get());
        }
    }
}
