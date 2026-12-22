<?php

declare(strict_types=1);

namespace App\Core\Backup\Destinations;

/**
 * Somewhere else a copy of the backups goes (M14.3). An upload stops at the
 * deadline and goes on from its state in the next step, like the backup
 * itself; a failure is a DestinationException with words for people.
 */
interface Destination
{
    /** "s3", "ftp": also the key of its settings. */
    public function key(): string;

    public function isEnabled(): bool;

    /**
     * @param  array<string, mixed>  $state  what the last step gave back, [] at first
     * @return array{done: bool, state: array<string, mixed>}
     *
     * @throws DestinationException
     */
    public function upload(string $file, string $name, array $state, float $deadline): array;

    /** @throws DestinationException */
    public function delete(string $name): void;

    /**
     * Writes and deletes a small file with the stored settings.
     *
     * @throws DestinationException
     */
    public function test(): void;
}
