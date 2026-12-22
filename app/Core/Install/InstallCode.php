<?php

declare(strict_types=1);

namespace App\Core\Install;

use Illuminate\Support\Facades\File;

/**
 * Proves that the person in the browser also has access to the hosting
 * account: the code can only be read in the file manager.
 */
final readonly class InstallCode
{
    /** No characters that are easy to mix up. */
    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private string $file) {}

    public function ensureExists(): void
    {
        if (is_file($this->file)) {
            return;
        }

        $code = '';

        for ($i = 0; $i < 8; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        File::ensureDirectoryExists(dirname($this->file));
        File::put($this->file, substr($code, 0, 4).'-'.substr($code, 4)."\n", true);
        @chmod($this->file, 0600);
    }

    public function matches(string $input): bool
    {
        $expected = is_file($this->file) ? $this->normalize((string) file_get_contents($this->file)) : '';

        return $expected !== '' && hash_equals($expected, $this->normalize($input));
    }

    public function forget(): void
    {
        File::delete($this->file);
    }

    /** Relative to the application folder, as seen in the file manager. */
    public function displayPath(): string
    {
        return ltrim(str_replace(base_path(), '', $this->file), '/');
    }

    private function normalize(string $code): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
    }
}
