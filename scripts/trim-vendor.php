<?php

declare(strict_types=1);

/**
 * Takes out of the packages of a release what no site ever runs: their tests,
 * documentation, command-line tools and the date languages the system does not
 * offer. Fewer files to upload and to back up, and less that could be called.
 * The licences stay, whatever they are named. Build-time only, before the
 * signed list is made; it stops when a class of the autoloader would be missing.
 *
 * Usage: php scripts/trim-vendor.php <vendor-directory>
 */

/** The languages a site can have (Content\Locales::NATIVE, watched by ReleaseTest). */
const KEPT_LANGUAGES = ['hu', 'en', 'de', 'sk', 'ro', 'hr', 'sr', 'sl', 'uk', 'cs', 'pl', 'it', 'fr', 'es'];
/** Directly in a package: inside its code a folder of this name may be needed. */
const DROPPED_FOLDERS = ['tests', 'docs', 'doc', 'examples', 'bin', 'benchmarks', '.github', '.agents', '.temp'];
/** Directly in a package: how it is developed. */
const DROPPED_AT_TOP = '/\.(md|markdown|rst|dist|neon|ya?ml|toml|lock|sh|bat|editorconfig|gitattributes|gitignore|envrc)$|^composer\.json$|^(phpunit|psalm|infection)\S*\.(xml|json5?)$/i';
/** Anywhere in it: texts for developers, and the patterns "artisan make" writes from. */
const DROPPED_ANYWHERE = '/\.(md|rst|stub)$/i';
const LICENCE = '/licen[cs]e|copying|copyright|notice|authors|credits/i';

$vendor = realpath($argv[1] ?? '');

if ($vendor === false || ! is_file($vendor.'/autoload.php')) {
    fwrite(STDERR, "Usage: php scripts/trim-vendor.php <vendor-directory>\n");
    exit(1);
}

/** @return list<string> files below it, relative to it */
function files(string $folder): array
{
    $found = [];

    /** @var SplFileInfo $file */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        $found[] = substr($file->getPathname(), strlen($folder) + 1);
    }

    sort($found);

    return $found;
}

/** @return array<string, true> the kept languages, and the ones their files are built on */
function languages(string $folder): array
{
    $kept = [];
    $waiting = KEPT_LANGUAGES;

    while (($language = array_pop($waiting)) !== null) {
        $file = "{$folder}/{$language}.php";

        if (isset($kept["{$language}.php"]) || ! is_file($file)) {
            continue;
        }

        $kept["{$language}.php"] = true;
        preg_match_all("#__DIR__\s*\.\s*'/([\w@]+)\.php'#", (string) file_get_contents($file), $match);
        array_push($waiting, ...$match[1]);
    }

    return $kept;
}

$dates = 'nesbot/carbon/src/Carbon/Lang';
$languages = languages("{$vendor}/{$dates}");
$all = files($vendor);
$dropped = 0;

foreach ($all as $path) {
    $parts = explode('/', $path);
    $name = basename($path);

    $isDropped = match (true) {
        // Composer's own files at the top, and the licences.
        $parts[0] === 'composer' && count($parts) === 2, preg_match(LICENCE, $name) === 1 => false,
        $parts[0] === 'bin' => true,
        in_array(strtolower($parts[2] ?? ''), DROPPED_FOLDERS, true) && count($parts) > 3 => true,
        dirname($path) === $dates => ! isset($languages[$name]),
        count($parts) === 3 && preg_match(DROPPED_AT_TOP, $name) === 1 => true,
        default => preg_match(DROPPED_ANYWHERE, $name) === 1,
    };

    if ($isDropped) {
        unlink("{$vendor}/{$path}");
        $dropped++;
    }
}

// The folders that became empty.
$folders = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($vendor, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

/** @var SplFileInfo $folder */
foreach ($folders as $folder) {
    if ($folder->isDir() && count(scandir($folder->getPathname()) ?: []) === 2) {
        rmdir($folder->getPathname());
    }
}

$needed = [...array_values(require $vendor.'/composer/autoload_classmap.php'), ...(is_file($vendor.'/composer/autoload_files.php') ? array_values(require $vendor.'/composer/autoload_files.php') : [])];
// The classes of the program itself are beside vendor/.
$missing = array_filter($needed, fn (string $file): bool => ! is_file($file));

if ($missing !== []) {
    fwrite(STDERR, "The autoloader needs files that were taken out:\n".implode("\n", array_slice($missing, 0, 20))."\n");
    exit(1);
}

printf("vendor: %d files, %d left out\n", count($all) - $dropped, $dropped);
