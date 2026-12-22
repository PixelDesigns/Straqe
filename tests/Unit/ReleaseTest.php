<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/** What the release script packs: on a developer's machine a folder left out would never be missed. */
function packed(): array
{
    preg_match('/^runtime=\(\n(.*?)\n\)$/ms', File::get(base_path('scripts/build-release.sh')), $match);

    return preg_split('/\s+/', trim($match[1])) ?: [];
}

test('every folder of resources is in the release, except what is only built from', function (): void {
    $folders = array_map(fn (string $path): string => 'resources/'.basename($path), File::directories(resource_path()));

    expect(array_values(array_diff($folders, packed(), ['resources/css', 'resources/js'])))->toBe([]);
});

test('every place the code reads from is in the release', function (): void {
    $missing = [];
    // Only asked for while developing: whether it is a checkout, and the pages for Inertia's tests.
    $development = ['.git', 'resources/js'];

    foreach (['app', 'config', 'routes', 'bootstrap'] as $folder) {
        foreach (File::allFiles(base_path($folder)) as $file) {
            preg_match_all("/\b(resource|base|database)_path\(['\"]([\w.-]+)(?:\/([\w.-]+))?/", $file->getContents(), $calls, PREG_SET_ORDER);

            foreach ($calls as [, $helper, $first]) {
                $path = $helper === 'base' ? $first : "{$helper}s/{$first}";
                $path = str_replace('databases/', 'database/', $path);
                $isPacked = array_any(packed(), fn (string $entry): bool => $entry === $path || str_starts_with($entry, "{$path}/") || str_starts_with($path, "{$entry}/"));

                if (! $isPacked && ! in_array($path, $development, true)) {
                    $missing[] = "{$file->getRelativePathname()}: {$path}";
                }
            }
        }
    }

    expect($missing)->toBe([]);
});
