<?php

declare(strict_types=1);

/**
 * Writes manifest.json into an unpacked release: version, requirements and the
 * SHA-256 checksum of every file (spec 11.1). Build-time only.
 *
 * Usage: php scripts/build-manifest.php <release-directory>
 */
const MIN_PHP = '8.4.0';
const MIN_MARIADB = '10.11.0';

$root = realpath($argv[1] ?? '');

if ($root === false || ! is_file($root.'/VERSION')) {
    fwrite(STDERR, "Usage: php scripts/build-manifest.php <release-directory>\n");
    exit(1);
}

$files = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
);

/** @var SplFileInfo $file */
foreach ($iterator as $file) {
    $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    $files[$path] = hash_file('sha256', $file->getPathname());
}

unset($files['manifest.json'], $files['manifest.sig']);
ksort($files, SORT_STRING);

file_put_contents($root.'/manifest.json', json_encode([
    'version' => trim((string) file_get_contents($root.'/VERSION')),
    'requires' => ['php' => MIN_PHP, 'mariadb' => MIN_MARIADB],
    'files' => $files,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

printf("manifest.json: %d files\n", count($files));
