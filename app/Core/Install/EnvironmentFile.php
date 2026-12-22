<?php

declare(strict_types=1);

namespace App\Core\Install;

use InvalidArgumentException;
use RuntimeException;

/** Writes single values of the .env file and leaves the rest as it is. */
final readonly class EnvironmentFile
{
    public function __construct(private string $path) {}

    /** @param array<string, string> $values */
    public function set(array $values): void
    {
        $content = is_file($this->path) ? (string) file_get_contents($this->path) : '';

        foreach ($values as $key => $value) {
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', $key) !== 1 || preg_match('/[\r\n\0]/', $value) === 1) {
                throw new InvalidArgumentException("Invalid environment value for [{$key}].");
            }

            $line = $key.'="'.addcslashes($value, '"\\$').'"';
            $pattern = '/^'.$key.'=.*$/m';

            $content = preg_match($pattern, $content) === 1
                ? (string) preg_replace_callback($pattern, fn (): string => $line, $content, 1)
                : rtrim($content, "\n").($content === '' ? '' : "\n").$line."\n";
        }

        $this->write($content);
    }

    /** Through a temporary file, so a full disk cannot leave half a file behind. */
    private function write(string $content): void
    {
        $temporary = $this->path.'.'.bin2hex(random_bytes(6));

        if (@file_put_contents($temporary, $content) !== strlen($content)) {
            @unlink($temporary);

            throw new RuntimeException('The .env file cannot be written.');
        }

        chmod($temporary, 0600);

        if (! rename($temporary, $this->path)) {
            @unlink($temporary);

            throw new RuntimeException('The .env file cannot be replaced.');
        }
    }
}
