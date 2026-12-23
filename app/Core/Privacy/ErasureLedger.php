<?php

declare(strict_types=1);

namespace App\Core\Privacy;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;

/**
 * Who asked to be forgotten, kept outside the database (audit 2026-12,
 * D-132): a backup made before the erasure still holds the person, and a
 * restore would bring them back. After a restore every erasure is done
 * again. The address is kept encrypted, only for this, for as long as an
 * older backup may still be around.
 */
final readonly class ErasureLedger
{
    /** A backup older than this is not expected to be restored any more. */
    public const int DAYS = 730;

    public function __construct(private string $file) {}

    public function record(string $email): void
    {
        if ($email === '') {
            return;
        }

        $this->write([...$this->entries(), ['email' => Crypt::encryptString($email), 'at' => now()->getTimestamp()]]);
    }

    /**
     * After a restore: the erasures once more. The entries stay: another
     * old backup may come back later.
     *
     * @param  callable(string): mixed  $erase
     */
    public function replay(callable $erase): int
    {
        $done = 0;

        foreach ($this->entries() as $entry) {
            try {
                $erase(Crypt::decryptString($entry['email']));
                $done++;
            } catch (\Throwable $error) {
                // Written with another key (a site moved): it cannot be read, and must not stop the rest.
                report($error);
            }
        }

        return $done;
    }

    public function prune(): void
    {
        $limit = now()->subDays(self::DAYS)->getTimestamp();
        $kept = array_values(array_filter($this->entries(), fn (array $entry): bool => $entry['at'] >= $limit));

        if (count($kept) !== count($this->entries())) {
            $this->write($kept);
        }
    }

    /** @return list<array{email: string, at: int}> */
    private function entries(): array
    {
        $saved = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;

        return array_values(array_filter(is_array($saved) ? $saved : [], fn (mixed $entry): bool => is_array($entry) && is_string($entry['email'] ?? null) && is_int($entry['at'] ?? null)));
    }

    /** @param list<array{email: string, at: int}> $entries */
    private function write(array $entries): void
    {
        File::ensureDirectoryExists(dirname($this->file), 0700);
        File::put($this->file, (string) json_encode($entries), lock: true);
        @chmod($this->file, 0600);
    }
}
