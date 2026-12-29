<?php

declare(strict_types=1);

namespace App\Rendering\Cache;

use Illuminate\Support\Facades\File;

/**
 * Finished pages as files (FRONTEND.md 4.): public/cache/pages/{path}/index.html,
 * which the .htaccess hands out before PHP starts. Emptied as a whole on
 * any change (D-070), so it never shows anything old.
 */
final readonly class PageCache
{
    /** Only plain addresses: the .htaccess looks them up by the same name. */
    private const string PATH = '#^/([a-z0-9][a-z0-9-]*(/[a-z0-9][a-z0-9-]*)*)?$#';

    public function __construct(private string $folder) {}

    /** The folder the .htaccess serves from (public/cache). */
    public function root(): string
    {
        return $this->folder;
    }

    public function canStore(string $path): bool
    {
        return preg_match(self::PATH, $path) === 1;
    }

    /** Changes with every clear(): a page drawn from the state before it is not stored any more. */
    public function generation(): string
    {
        return (string) @file_get_contents("{$this->folder}/generation");
    }

    public function store(string $path, string $html, ?string $generation = null): void
    {
        if (! $this->canStore($path) || ($generation !== null && $generation !== $this->generation())) {
            return;
        }

        $this->prepare();
        $file = $this->pages().rtrim($path, '/').'/index.html';
        self::folder(dirname($file));
        // Written next to it, then renamed: a visitor never gets half a page.
        $temporary = $file.'.'.bin2hex(random_bytes(4)).'.tmp';
        File::put($temporary, $html);
        rename($temporary, $file);
    }

    /** How many pages are stored now. */
    public function count(): int
    {
        return is_dir($this->pages()) ? count(File::allFiles($this->pages())) : 0;
    }

    /**
     * A display condition flips at this site time ("YYYY-MM-DDTHH:MM", M12.3):
     * the stored pages have to go then. Only the earliest moment is kept.
     */
    public function expireAt(string $siteTime): void
    {
        $file = "{$this->folder}/expires";
        $current = is_file($file) ? trim((string) file_get_contents($file)) : '';

        if ($current === '' || strcmp($siteTime, $current) < 0) {
            self::folder($this->folder);
            File::put($file, $siteTime);
        }
    }

    /** Run every minute: empties the stored pages when a display condition has flipped. */
    public function clearIfExpired(string $now): bool
    {
        $file = "{$this->folder}/expires";
        $at = is_file($file) ? trim((string) file_get_contents($file)) : '';

        if ($at === '' || strcmp($now, $at) < 0) {
            return false;
        }

        @unlink($file);
        $this->clear();

        return true;
    }

    /**
     * Empties it: the folders are moved aside at once (the next visitor gets
     * a fresh page), and deleted once the answer has gone out.
     */
    public function clear(): void
    {
        self::folder($this->folder);
        File::put("{$this->folder}/generation", bin2hex(random_bytes(8)));
        $moved = [];

        foreach (['pages', 'assets'] as $name) {
            $folder = "{$this->folder}/{$name}";

            if (is_dir($folder)) {
                $aside = "{$this->folder}/old-".bin2hex(random_bytes(6));

                if (@rename($folder, $aside)) {
                    $moved[] = $aside;
                }
            }
        }

        if ($moved !== []) {
            app()->terminating(function () use ($moved): void {
                foreach ($moved as $folder) {
                    File::deleteDirectory($folder);
                }
            });
        }
    }

    /**
     * A shared stylesheet by the hash of its content, so a browser may keep
     * it long: the design system of every page.
     *
     * @return string its address
     */
    public function asset(string $css): string
    {
        $name = 'site-'.substr(hash('sha256', $css), 0, 16).'.css';
        $file = "{$this->folder}/assets/{$name}";

        if (! is_file($file)) {
            $this->prepare();
            self::folder(dirname($file));
            $temporary = $file.'.'.bin2hex(random_bytes(4)).'.tmp';
            File::put($temporary, $css);
            rename($temporary, $file);
        }

        return '/cache/assets/'.$name;
    }

    private function pages(): string
    {
        return "{$this->folder}/pages";
    }

    /** The folder's own rules: no PHP, pages checked again by the browser, styles kept. */
    private function prepare(): void
    {
        $file = "{$this->folder}/.htaccess";
        // The same headers PHP gives (AddSecurityHeaders), because PHP does not start here.
        $https = str_starts_with(config()->string('app.url'), 'https://') ? "\n        Header set Strict-Transport-Security \"max-age=31536000\"" : '';
        $rules = str_replace('#HTTPS#', $https, <<<'HTACCESS'
                # Written by the CMS (FRONTEND.md 4.).
                Options -Indexes
                <FilesMatch "\.(php|phtml|phar)$">
                    Require all denied
                </FilesMatch>
                <IfModule mod_headers.c>
                    <FilesMatch "\.html$">
                        Header set Cache-Control "no-cache"
                        Header set X-CMS-Cache "hit"
                        Header set X-Content-Type-Options "nosniff"
                        Header set X-Frame-Options "SAMEORIGIN"
                        Header set Referrer-Policy "strict-origin-when-cross-origin"
                        Header set Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=()"#HTTPS#
                    </FilesMatch>
                    <FilesMatch "\.css$">
                        Header set Cache-Control "public, max-age=31536000, immutable"
                    </FilesMatch>
                </IfModule>

                HTACCESS);

        if (! is_file($file) || file_get_contents($file) !== $rules) {
            self::folder($this->folder);
            File::put($file, $rules);
        }
    }

    /** Two first visitors make it at the same moment: whoever is second has nothing to complain about. */
    private static function folder(string $path): void
    {
        File::makeDirectory($path, 0755, recursive: true, force: true);
    }
}
