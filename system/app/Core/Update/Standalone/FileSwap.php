<?php

declare(strict_types=1);

namespace App\Core\Update\Standalone;

use RuntimeException;

/**
 * Puts the new files in place and can undo it from any point: the program as
 * a whole (system/), and in the web root what the release has there (assets/,
 * index.php, our part of the .htaccess). Every operation is written to a
 * journal before it happens. Folders are renamed, not copied, so the whole
 * swap takes a moment.
 *
 * Plain PHP on purpose, see UpdateRunner.
 */
final class FileSwap
{
    /** Handled on their own, or belonging to the site: never replaced by the release. */
    private const APART = ['system', 'site', 'media', 'cache', '.env', '.htaccess', 'installer.php'];

    /**
     * @param  string  $base  the program (system/); the files of the site are beside it, in site/
     * @param  string  $public  the web root
     */
    public function __construct(
        private readonly string $base,
        private readonly string $public,
        private readonly string $staging,
        private readonly string $backup,
        private readonly string $journal,
    ) {}

    public function apply(): void
    {
        $this->replace('system', $this->base, $this->staging.'/system');
        $this->closeSite();
        $this->mergeHtaccess();

        foreach ($this->entries($this->staging) as $entry) {
            if (in_array($entry, self::APART, true)) {
                continue;
            }

            $live = "{$this->public}/{$entry}";
            $new = "{$this->staging}/{$entry}";

            if (is_dir($new)) {
                $this->replace("public/{$entry}", $live, $new);
            } elseif ($entry === 'index.php' || $this->isUntouched($entry, $live)) {
                $this->overwrite("public/{$entry}", $live, (string) file_get_contents($new));
            }
        }
    }

    public function undo(): void
    {
        $lines = is_file($this->journal) ? file($this->journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

        foreach (array_reverse($lines ?: []) as $line) {
            /** @var array{key: string, live: string, existed: bool, folder: bool}|null $entry */
            $entry = json_decode($line, true);

            if ($entry === null) {
                // Half a line: the operation itself has never started.
                continue;
            }

            $saved = "{$this->backup}/{$entry['key']}";

            if ($entry['existed'] && ! file_exists($saved)) {
                // Stopped before anything happened, or already undone.
                continue;
            }

            if ($entry['folder']) {
                self::remove($entry['live']);

                if ($entry['existed']) {
                    $this->move($saved, $entry['live']);
                }
            } elseif ($entry['existed']) {
                $this->write($entry['live'], (string) file_get_contents($saved));
                unlink($saved);
            } elseif (is_file($entry['live'])) {
                unlink($entry['live']);
            }
        }
    }

    /** Deletes a file or a folder, but never follows a symbolic link. */
    public static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $child) {
                self::remove("{$path}/{$child}");
            }

            rmdir($path);
        }
    }

    /**
     * Replaces our own block and keeps everything else: cPanel writes the PHP
     * version of the site into the same file.
     */
    public static function mergeBlock(string $live, string $new): ?string
    {
        $pattern = '/^# BEGIN CMS$.*?^# END CMS$/ms';

        if (preg_match($pattern, $new, $block) !== 1 || preg_match($pattern, $live) !== 1) {
            return null;
        }

        return preg_replace_callback($pattern, static fn (): string => $block[0], $live, 1);
    }

    private function replace(string $key, string $live, string $new): void
    {
        $existed = file_exists($live);
        $this->record($key, $live, $existed, true);

        if ($existed) {
            $this->move($live, "{$this->backup}/{$key}");
        }

        $this->move($new, $live);
    }

    private function overwrite(string $key, string $live, string $content): void
    {
        $existed = is_file($live);
        $saved = "{$this->backup}/{$key}";

        if ($existed) {
            $this->makeFolder(dirname($saved));

            if (! copy($live, $saved)) {
                throw new RuntimeException("Cannot back up [{$key}].");
            }
        }

        $this->record($key, $live, $existed, false);
        $this->write($live, $content);
    }

    /** The file that keeps the web out of site/ has to be there, whatever happened to it. */
    private function closeSite(): void
    {
        $live = dirname($this->base).'/site/.htaccess';
        $new = (string) file_get_contents($this->staging.'/site/.htaccess');

        if (! is_file($live) || file_get_contents($live) !== $new) {
            $this->overwrite('site/.htaccess', $live, $new);
        }
    }

    private function mergeHtaccess(): void
    {
        $live = $this->public.'/.htaccess';
        $new = $this->staging.'/.htaccess';

        if (! is_file($live) || ! is_file($new)) {
            return;
        }

        $current = (string) file_get_contents($live);
        $merged = self::mergeBlock($current, (string) file_get_contents($new));

        // Without our markers somebody has rewritten the file: leave it alone.
        if ($merged !== null && $merged !== $current) {
            $this->overwrite('public/.htaccess', $live, $merged);
        }
    }

    /** Whether a file of the web root is still the one we shipped. */
    private function isUntouched(string $entry, string $live): bool
    {
        $manifest = json_decode((string) @file_get_contents("{$this->backup}/system/manifest.json"), true);
        $shipped = is_array($manifest) && is_array($manifest['files'] ?? null) ? ($manifest['files'][$entry] ?? null) : null;

        return is_file($live) ? $shipped === hash_file('sha256', $live) : $shipped === null;
    }

    private function record(string $key, string $live, bool $existed, bool $folder): void
    {
        $line = json_encode(compact('key', 'live', 'existed', 'folder'), JSON_THROW_ON_ERROR)."\n";

        if (file_put_contents($this->journal, $line, FILE_APPEND) !== strlen($line)) {
            throw new RuntimeException('The journal cannot be written. Is the disk full?');
        }
    }

    private function move(string $from, string $to): void
    {
        $this->makeFolder(dirname($to));

        if (! rename($from, $to)) {
            throw new RuntimeException("Cannot move [{$from}].");
        }
    }

    /** The rename replaces the file in one step, so visitors never miss it. */
    private function write(string $path, string $content): void
    {
        $temporary = $path.'.new';

        if (file_put_contents($temporary, $content) !== strlen($content) || ! rename($temporary, $path)) {
            @unlink($temporary);

            throw new RuntimeException("Cannot write [{$path}].");
        }
    }

    private function makeFolder(string $path): void
    {
        if (! is_dir($path) && ! mkdir($path, 0755, true) && ! is_dir($path)) {
            throw new RuntimeException("Cannot create [{$path}].");
        }
    }

    /** @return list<string> */
    private function entries(string $folder): array
    {
        return array_values(array_diff(scandir($folder) ?: [], ['.', '..']));
    }
}
