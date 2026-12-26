<?php

declare(strict_types=1);

namespace App\Core\Update;

use App\Core\System\ServerRequirements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;
use ZipArchive;

/**
 * An uploaded release. Nothing of it is trusted before the signature of its
 * manifest has been checked, and then only what the manifest lists.
 */
final class UpdatePackage
{
    private const string MANIFEST = 'system/manifest.json';

    private const string SIGNATURE = 'system/manifest.sig';

    private readonly ZipArchive $zip;

    /** @var array{version: string, requires: array{php: string, mariadb: string}, files: array<string, string>} */
    private readonly array $manifest;

    public function __construct(string $path, string $publicKey)
    {
        $this->zip = new ZipArchive;

        if (! is_file($path) || $this->zip->open($path, ZipArchive::RDONLY) !== true) {
            throw UpdateException::because('not_a_zip');
        }

        $this->manifest = $this->readManifest($publicKey);
    }

    public function version(): string
    {
        return $this->manifest['version'];
    }

    public function fileCount(): int
    {
        return count($this->manifest['files']);
    }

    /** @throws UpdateException when this site cannot take the package */
    public function ensureFits(string $currentVersion): void
    {
        if (version_compare($this->version(), $currentVersion, '<=')) {
            throw UpdateException::because('not_newer', ['version' => $this->version(), 'current' => $currentVersion]);
        }

        if (version_compare(PHP_VERSION, $this->manifest['requires']['php'], '<')) {
            throw UpdateException::because('php', ['version' => $this->manifest['requires']['php']]);
        }

        $database = DB::scalar('select version()');

        if (! ServerRequirements::acceptsDatabase(is_string($database) ? $database : '', $this->manifest['requires']['mariadb'])) {
            throw UpdateException::because('mariadb', ['version' => $this->manifest['requires']['mariadb']]);
        }

        $this->ensureContentMatches();
    }

    /**
     * Writes the files from the given one on, until the deadline.
     *
     * @return int number of files written so far
     */
    public function extract(string $target, int $from, float $deadline): int
    {
        $paths = array_keys($this->manifest['files']);
        $done = $from;

        // The manifest does not list itself, but the next update needs it.
        File::ensureDirectoryExists("{$target}/system");
        File::put("{$target}/".self::MANIFEST, (string) $this->zip->getFromName(self::MANIFEST));

        foreach (array_slice($paths, $from) as $path) {
            $content = $this->zip->getFromName($path);

            if ($content === false || ! hash_equals($this->manifest['files'][$path], hash('sha256', $content))) {
                throw UpdateException::because('damaged', ['file' => $path]);
            }

            File::ensureDirectoryExists(dirname("{$target}/{$path}"));

            if (@file_put_contents("{$target}/{$path}", $content) !== strlen($content)) {
                throw UpdateException::because('disk');
            }

            $done++;

            if (microtime(true) >= $deadline) {
                return $done;
            }
        }

        return $done;
    }

    /** @return array{version: string, requires: array{php: string, mariadb: string}, files: array<string, string>} */
    private function readManifest(string $publicKey): array
    {
        $json = $this->zip->getFromName(self::MANIFEST);
        $signature = $this->zip->getFromName(self::SIGNATURE);

        if ($json === false || $signature === false) {
            throw UpdateException::because($json === false ? 'not_a_release' : 'unsigned');
        }

        if (! $this->isSigned($json, $signature, $publicKey)) {
            throw UpdateException::because('bad_signature');
        }

        $manifest = json_decode($json, true);

        if (! is_array($manifest)
            || ! is_string($manifest['version'] ?? null)
            || ! is_string($manifest['requires']['php'] ?? null)
            || ! is_string($manifest['requires']['mariadb'] ?? null)
            || ! is_array($manifest['files'] ?? null)
            || ! isset($manifest['files']['system/vendor/autoload.php'], $manifest['files']['index.php'])
        ) {
            throw UpdateException::because('not_a_release');
        }

        foreach ($manifest['files'] as $path => $hash) {
            if (! is_string($path) || ! is_string($hash) || ! self::isSafe($path)) {
                throw UpdateException::because('not_a_release');
            }
        }

        /** @var array{version: string, requires: array{php: string, mariadb: string}, files: array<string, string>} $manifest */
        return $manifest;
    }

    /** Inside the folder, and nothing that belongs to the site: only the empty folders of its storage and the file that closes it. */
    public static function isSafe(string $path): bool
    {
        return preg_match('#(^|/)\.\.?(/|$)|^/|//|\\\\|[\x00-\x1f:]#', $path) !== 1
            && (preg_match('#^(site|media|cache|robots\.txt|\.env)(/|$)#i', $path) !== 1
                || preg_match('#^site/(\.htaccess|storage/([\w-]+/)*\.gitignore)$#D', $path) === 1);
    }

    private function isSigned(string $json, string $signature, string $publicKey): bool
    {
        try {
            $signature = sodium_base642bin(trim($signature), SODIUM_BASE64_VARIANT_ORIGINAL);
            $publicKey = sodium_base642bin($publicKey, SODIUM_BASE64_VARIANT_ORIGINAL);

            return $signature !== '' && $publicKey !== '' && sodium_crypto_sign_verify_detached($signature, $json, $publicKey);
        } catch (Throwable) {
            return false;
        }
    }

    /** No file may hide in the zip that the signed manifest does not know. */
    private function ensureContentMatches(): void
    {
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $name = (string) $this->zip->getNameIndex($i);

            if (! str_ends_with($name, '/') && ! in_array($name, [self::MANIFEST, self::SIGNATURE], true) && ! isset($this->manifest['files'][$name])) {
                throw UpdateException::because('damaged', ['file' => $name]);
            }
        }
    }
}
