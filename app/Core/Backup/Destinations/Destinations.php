<?php

declare(strict_types=1);

namespace App\Core\Backup\Destinations;

/** Where copies of the backups can go (M14.3); the ones switched on get every new backup. */
final readonly class Destinations
{
    public function __construct(private S3Destination $s3, private FtpDestination $ftp, private GoogleDriveDestination $google, private DropboxDestination $dropbox) {}

    /** @return array<string, Destination> */
    public function all(): array
    {
        return ['s3' => $this->s3, 'ftp' => $this->ftp, ...$this->clouds()];
    }

    /** @return array<string, CloudDestination> */
    public function clouds(): array
    {
        return ['google' => $this->google, 'dropbox' => $this->dropbox];
    }

    /** @return array<string, Destination> */
    public function enabled(): array
    {
        return array_filter($this->all(), fn (Destination $destination): bool => $destination->isEnabled());
    }

    public function find(string $key): ?Destination
    {
        return $this->all()[$key] ?? null;
    }
}
