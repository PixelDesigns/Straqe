<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\Install\Installation;
use App\Core\System\Value;
use ZipArchive;

/**
 * Whether a ZIP is a backup this site can take (M14.2): its manifest, its
 * database, every name safe (no "../", nothing outside its folder), and not
 * made by a newer version than the one running.
 */
final class BackupArchive
{
    /**
     * @param  string  $password  the password of this site's backups, for an encrypted one
     * @return array{manifest: array<string, mixed>, entries: int}|string the manifest, or what is wrong (a key of core.restore.invalid)
     */
    public static function check(string $path, string $password = ''): array|string
    {
        $zip = new ZipArchive;

        if (! is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            return 'zip';
        }

        try {
            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);

            if (! is_array($manifest) || ($manifest['format'] ?? null) !== 1 || $zip->locateName('database.sql') === false) {
                return 'manifest';
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (self::where((string) $zip->getNameIndex($i)) === null) {
                    return 'names';
                }
            }

            // Encrypted with another password than this site's: nothing of it could be read.
            if (($manifest['encrypted'] ?? false) === true) {
                if ($password !== '') {
                    $zip->setPassword($password);
                }

                $database = $password === '' ? false : $zip->getStream('database.sql');

                if ($database === false || fread($database, 16) === false) {
                    return 'password';
                }

                fclose($database);
            }

            if (version_compare(Value::string($manifest['cms'] ?? '0'), Installation::version(), '>')) {
                return 'newer';
            }

            return ['manifest' => Value::map($manifest), 'entries' => $zip->numFiles];
        } finally {
            $zip->close();
        }
    }

    /**
     * What an entry is: the manifest, the database, or a file of a folder.
     *
     * @return array{0: string, 1: string}|null [folder, path inside it] ('' for the manifest and the database); null when the name is not safe
     */
    public static function where(string $name): ?array
    {
        if ($name === 'manifest.json' || $name === 'database.sql') {
            return ['', ''];
        }

        if (preg_match('#^files/([a-z][a-z0-9-]{0,39})/(.+)$#', $name, $match) !== 1) {
            return str_ends_with($name, '/') && preg_match('#^files(/[a-z][a-z0-9-]{0,39})?/$#', $name) === 1 ? ['', ''] : null;
        }

        $relative = $match[2];

        foreach (explode('/', rtrim($relative, '/')) as $part) {
            if ($part === '' || $part === '.' || $part === '..' || str_contains($part, "\0") || str_contains($part, '\\')) {
                return null;
            }
        }

        return [$match[1], $relative];
    }
}
