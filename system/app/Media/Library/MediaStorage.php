<?php

declare(strict_types=1);

namespace App\Media\Library;

use App\Media\Models\Media;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Where the files live. Public files go straight to public/media (no symlink,
 * spec 3.3), files waiting to be processed stay private until then.
 */
final class MediaStorage
{
    /** Uploads only ever get served from here, never run (spec 10). */
    public const string HTACCESS = <<<'HTACCESS'
        # Written by the CMS. Files here are only served, never run.
        Options -Indexes -ExecCGI

        <IfModule mod_php.c>
            php_flag engine off
        </IfModule>

        <FilesMatch "(?i)\.(php[0-9]?|phtml|phar|pht|phps|cgi|pl|py|sh|asp|aspx|jsp|shtml|htaccess|htpasswd|ini)(\.|$)">
            Require all denied
        </FilesMatch>

        <IfModule mod_headers.c>
            Header set X-Content-Type-Options "nosniff"
            Header set Cache-Control "public, max-age=2592000"

            # The address of a JPEG or PNG may be answered with these (public/.htaccess):
            # a cache between us and the visitors must not hand them to everybody.
            <FilesMatch "(?i)\.(avif|webp)$">
                Header set Cache-Control "private, max-age=2592000"
            </FilesMatch>
            <FilesMatch "(?i)\.(jpe?g|png|avif|webp)$">
                Header append Vary Accept
            </FilesMatch>

            # An SVG opened on its own must not run anything.
            <FilesMatch "(?i)\.svg$">
                Header set Content-Security-Policy "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox"
            </FilesMatch>
        </IfModule>

        HTACCESS;

    /** Extensions of one image and of its other formats. */
    private const array IMAGES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'];

    public function root(): string
    {
        $configured = config('cms.media_path');

        return is_string($configured) && $configured !== '' ? rtrim($configured, '/') : public_path('media');
    }

    public function path(string $relative): string
    {
        return $this->root().'/'.ltrim($relative, '/');
    }

    /** Outside the web root: the files of protected folders (M11.4). */
    public function protectedRoot(): string
    {
        return storage_path('app/private/protected-media');
    }

    /** Where a file of this media is, or is to be written: a protected one is never public, not even for a moment. */
    public function pathFor(Media $media, string $relative): string
    {
        return $media->protected ? $this->protectedRoot().'/'.ltrim($relative, '/') : $this->path($relative);
    }

    /** Where an upload waits until the image is cleaned and resized. */
    public function pendingPath(Media $media): string
    {
        return storage_path("app/private/media-pending/{$media->id}.{$media->extension}");
    }

    /** The address on the site, without the host. */
    public function url(string $relative): string
    {
        return '/media/'.implode('/', array_map(rawurlencode(...), explode('/', $relative)));
    }

    /** Makes the folder, and the rules that keep scripts from running in it. */
    public function prepare(): void
    {
        File::ensureDirectoryExists($this->root(), 0755);
        $htaccess = $this->root().'/.htaccess';

        if (! is_file($htaccess) || file_get_contents($htaccess) !== self::HTACCESS) {
            File::put($htaccess, self::HTACCESS);
        }
    }

    public function isProtected(): bool
    {
        return is_dir($this->root()) && @file_get_contents($this->root().'/.htaccess') === self::HTACCESS;
    }

    /**
     * A free path for a new file under year/month, from its original name:
     * "Nyári Fotó (1).JPG" becomes "2026/12/nyari-foto-1.jpg".
     *
     * @param  callable(string): bool  $isTaken  also asked about paths that exist only in the database
     */
    public function freePath(string $originalName, string $extension, callable $isTaken): string
    {
        $folder = now()->format('Y/m');
        // "foto-1024x683" is how the sizes of "foto" are named.
        $stem = (string) preg_replace('/-(\d+)x(\d+)$/', '-$1-$2', self::stem($originalName));

        for ($number = 1; ; $number++) {
            $base = $folder.'/'.$stem.($number > 1 ? "-{$number}" : '');
            // The WebP and AVIF of an image stand under its name: logo.png must not share it with logo.jpg.
            $names = array_map(fn (string $other): string => "{$base}.{$other}", in_array($extension, self::IMAGES, true) ? self::IMAGES : [$extension]);

            if (! array_any($names, fn (string $name): bool => file_exists($this->path($name)) || $isTaken($name))) {
                return "{$base}.{$extension}";
            }
        }
    }

    /**
     * Safe file name without dots, so "kep.php.jpg" cannot become a script on
     * a server that looks at every extension.
     */
    public static function stem(string $originalName): string
    {
        $stem = Str::slug(Str::ascii(str_replace('.', ' ', pathinfo($originalName, PATHINFO_FILENAME)), 'hu'));
        $stem = trim(Str::limit($stem, 80, ''), '-');

        return $stem === '' ? 'fajl' : $stem;
    }

    /** Removes the file, and the folders left empty above it. */
    public function delete(string $relative): void
    {
        if ($relative === '' || str_contains($relative, '..')) {
            return;
        }

        $path = $this->path($relative);

        if (is_file($path)) {
            @unlink($path);
        }

        for ($folder = dirname($path); $folder !== $this->root() && str_starts_with($folder, $this->root()); $folder = dirname($folder)) {
            if (! @rmdir($folder)) {
                break;
            }
        }
    }
}
