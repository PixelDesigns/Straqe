<?php

declare(strict_types=1);

namespace App\Core\System;

/**
 * Where the folders are (D-152). An installed site keeps the program and what
 * belongs to the site apart:
 *
 *     system/  the program: an update replaces it as a whole
 *     site/    .env, storage/ and definitions/: an update never touches them
 *
 * The two are beside each other, outside the web root (layout "A") or inside
 * it, closed off (layout "B"). In development everything is in one folder,
 * the way Laravel has it.
 *
 * Used by bootstrap/app.php before the application exists: plain PHP, except
 * for the functions that say they need it.
 */
final class Layout
{
    /** @return string|null the folder of the site; null in development */
    public static function siteOf(string $base): ?string
    {
        $site = dirname($base).'/site';

        return basename($base) === 'system' && is_dir($site.'/storage') ? $site : null;
    }

    /** The folder that holds system/ and site/, or the project itself. Needs the application. */
    public static function root(): string
    {
        return self::siteOf(base_path()) === null ? base_path() : dirname(base_path());
    }

    /** A path of the settings: absolute, or inside root(). Needs the application. */
    public static function path(string $path): string
    {
        return str_starts_with($path, '/') ? rtrim($path, '/') : self::root().'/'.rtrim($path, '/');
    }

    /** Where the site's own content types and elements are when no setting says it, inside root(). */
    public static function definitions(): string
    {
        return self::siteOf(base_path()) === null ? 'site' : 'site/definitions';
    }

    /** The web root when nobody named it: a cron job in layout "A" cannot find it on its own. */
    public static function webRoot(string $base): string
    {
        return self::siteOf($base) === null ? $base.'/public' : dirname($base);
    }

    /** A file the way somebody finds it in the file manager of the hosting. Needs the application. */
    public static function shown(string $file): string
    {
        foreach ([public_path(), dirname(public_path()), self::root()] as $folder) {
            if (str_starts_with($file, $folder.'/')) {
                return substr($file, strlen($folder) + 1);
            }
        }

        return $file;
    }
}
