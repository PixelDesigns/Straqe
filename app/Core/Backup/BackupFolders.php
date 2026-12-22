<?php

declare(strict_types=1);

namespace App\Core\Backup;

/**
 * The folders a backup takes (M14): each layer and module names its own
 * (the media library its files, the forms the files sent with them), so
 * the core needs to know none of them. It also says what kinds of files
 * may come back into it, because a ZIP from a computer could hold anything.
 */
final class BackupFolders
{
    /** Never brought back, whatever the folder: a server could run them, some even "x.php.jpg". */
    private const string RUNNABLE = '/\.(php\d*|phtml|phar|pht|phps|cgi|pl|py|rb|sh|asp|aspx|jsp|shtml|exe|so|ini)(\.|$)/i';

    /** @var array<string, string> absolute paths by name */
    private array $folders = [];

    /** @var array<string, list<string>> */
    private array $extensions = [];

    /** @param  list<string>  $extensions  the only ones its files have; empty when it can be anything that does not run */
    public function add(string $name, string $path, array $extensions = []): void
    {
        $this->folders[$name] = rtrim($path, '/');
        $this->extensions[$name] = $extensions;
    }

    /** @return array<string, string> */
    public function all(): array
    {
        return $this->folders;
    }

    public function accepts(string $name, string $relative): bool
    {
        // ".htaccess", ".user.ini": they change how the server treats the folder.
        if (preg_match('#(^|/)\.#', $relative) === 1 || preg_match(self::RUNNABLE, $relative) === 1) {
            return false;
        }

        $extensions = $this->extensions[$name] ?? [];

        return $extensions === [] || in_array(strtolower(pathinfo($relative, PATHINFO_EXTENSION)), $extensions, true);
    }
}
