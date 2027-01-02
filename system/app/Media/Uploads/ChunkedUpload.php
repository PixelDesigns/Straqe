<?php

declare(strict_types=1);

namespace App\Media\Uploads;

use App\Core\System\Value;
use App\Media\MediaException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Receives a file in small parts, so the upload limit of the hosting does not
 * matter (spec 12, M3). Each part is a separate request with its offset.
 */
final class ChunkedUpload
{
    /** Below the smallest post_max_size we have seen on shared hosting. */
    public const int CHUNK_BYTES = 2 * 1024 * 1024;

    private const int KEEP_HOURS = 24;

    /**
     * @param  array<string, mixed>  $meta  kept until the file is complete
     * @return string the token of the upload
     */
    public function start(int $userId, string $name, int $size, array $meta): string
    {
        File::ensureDirectoryExists($this->folder(), 0700);
        $token = strtolower((string) Str::ulid());
        File::put($this->path($token, 'json'), json_encode([...$meta, 'user' => $userId, 'name' => $name, 'size' => $size], JSON_THROW_ON_ERROR));
        File::put($this->path($token, 'part'), '');

        return $token;
    }

    /** @return array<string, mixed> */
    public function meta(string $token, int $userId): array
    {
        $file = $this->path($token, 'json');
        $meta = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (! is_array($meta) || ($meta['user'] ?? null) !== $userId) {
            throw MediaException::because('upload_lost');
        }

        return Value::map($meta);
    }

    /** @return int bytes received so far */
    public function receive(string $token, int $userId, int $offset, string $chunk): int
    {
        $meta = $this->meta($token, $userId);
        $part = $this->path($token, 'part');
        clearstatcache(true, $part);
        $received = (int) filesize($part);

        // Sent again after a lost answer: the part is already here.
        if ($offset + strlen($chunk) === $received && $chunk !== '') {
            return $received;
        }

        if ($offset !== $received || strlen($chunk) > self::CHUNK_BYTES || $received + strlen($chunk) > Value::int($meta['size'])) {
            throw MediaException::because('upload_broken');
        }

        if (@file_put_contents($part, $chunk, FILE_APPEND | LOCK_EX) !== strlen($chunk)) {
            throw MediaException::because('disk');
        }

        return $received + strlen($chunk);
    }

    /** The complete file. Its owner moves or deletes it. */
    public function complete(string $token, int $userId): string
    {
        $meta = $this->meta($token, $userId);
        $part = $this->path($token, 'part');
        clearstatcache(true, $part);

        if ((int) filesize($part) !== Value::int($meta['size'])) {
            throw MediaException::because('upload_broken');
        }

        return $part;
    }

    public function forget(string $token): void
    {
        @unlink($this->path($token, 'json'));
        @unlink($this->path($token, 'part'));
    }

    /** Uploads the browser gave up on. Called by the daily maintenance. */
    public function clean(): void
    {
        foreach (glob($this->folder().'/*') ?: [] as $file) {
            if (filemtime($file) < time() - self::KEEP_HOURS * 3600) {
                @unlink($file);
            }
        }
    }

    private function folder(): string
    {
        return storage_path('app/private/media-uploads');
    }

    private function path(string $token, string $suffix): string
    {
        if (preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $token) !== 1) {
            throw MediaException::because('upload_lost');
        }

        return $this->folder()."/{$token}.{$suffix}";
    }
}
