<?php

declare(strict_types=1);

use App\Content\Locales;
use App\Core\Settings\SiteOptions;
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
    // Only asked for while developing: the pages for Inertia's tests.
    $development = ['resources/js'];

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

test('the date languages of every language a site can have stay in the release', function (): void {
    preg_match('/const KEPT_LANGUAGES = \[(.*?)\];/', File::get(base_path('scripts/trim-vendor.php')), $match);
    preg_match_all("/'(\w+)'/", $match[1] ?? '', $kept);

    expect(array_diff([...array_keys(Locales::NATIVE), ...array_keys(SiteOptions::locales())], $kept[1]))->toBe([]);
});

/** A small vendor folder: what a package usually brings. */
function trimmed(string $folder, array $files): array
{
    foreach ($files as $path => $content) {
        File::ensureDirectoryExists(dirname("{$folder}/{$path}"));
        File::put("{$folder}/{$path}", $content);
    }

    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(base_path('scripts/trim-vendor.php')).' '.escapeshellarg($folder).' 2>&1', $output, $status);

    return [$status, implode("\n", $output)];
}

test('only what no site runs is taken out of the packages, and the licences stay', function (): void {
    $folder = sys_get_temp_dir().'/cms-trim-'.uniqid();
    [$status] = trimmed($folder, [
        'autoload.php' => '<?php', 'composer/LICENSE' => 'x', 'composer/installed.json' => '{}', 'composer/autoload_files.php' => '<?php return [];',
        'composer/autoload_classmap.php' => "<?php return ['A' => __DIR__.'/../a/b/src/A.php'];",
        'a/b/src/A.php' => '<?php', 'a/b/src/Tests/Kept.php' => '<?php', 'a/b/LICENSE.md' => 'x', 'a/b/docs/LICENSE' => 'x', 'a/b/openssl.cnf' => 'x',
        'a/b/README.md' => 'x', 'a/b/composer.json' => '{}', 'a/b/tests/ATest.php' => '<?php', 'a/b/bin/tool' => 'x', 'bin/tool' => 'x', 'a/b/phpunit.xml.dist' => 'x', 'a/b/docs/index.html' => 'x',
        'nesbot/carbon/src/Carbon/Lang/hu.php' => "<?php return require __DIR__.'/hu_base.php';", 'nesbot/carbon/src/Carbon/Lang/hu_base.php' => '<?php', 'nesbot/carbon/src/Carbon/Lang/zu.php' => '<?php',
    ]);
    $left = collect(File::allFiles($folder, true))->map(fn (SplFileInfo $file): string => substr($file->getPathname(), strlen((string) realpath($folder)) + 1 - (strlen((string) realpath($folder)) - strlen($folder))))->sort()->values()->all();
    File::deleteDirectory($folder);

    expect($status)->toBe(0)->and($left)->toEqualCanonicalizing([
        'a/b/LICENSE.md', 'a/b/docs/LICENSE', 'a/b/openssl.cnf', 'a/b/src/A.php', 'a/b/src/Tests/Kept.php', 'autoload.php',
        'composer/LICENSE', 'composer/autoload_classmap.php', 'composer/autoload_files.php', 'composer/installed.json',
        'nesbot/carbon/src/Carbon/Lang/hu.php', 'nesbot/carbon/src/Carbon/Lang/hu_base.php',
    ]);
});

test('the release stops when a class would be missing', function (): void {
    $folder = sys_get_temp_dir().'/cms-trim-'.uniqid();
    [$status, $output] = trimmed($folder, ['autoload.php' => '<?php', 'composer/autoload_classmap.php' => "<?php return ['A' => __DIR__.'/../a/b/tests/A.php'];", 'a/b/tests/A.php' => '<?php']);
    File::deleteDirectory($folder);

    expect($status)->toBe(1)->and($output)->toContain('a/b/tests/A.php');
});

test('system/ and site/ are closed twice: in the web root and by a file of their own', function (): void {
    $web = File::get(public_path('.htaccess'));
    $script = File::get(base_path('scripts/build-release.sh'));

    // Before every other rule that could answer.
    expect(strpos($web, 'RewriteRule ^(?:system|site)(?:/|$) - [F,NC]'))->toBeInt()->toBeLessThan(strpos($web, 'RewriteCond'))
        ->and(File::get(base_path('scripts/installer/closed.htaccess')))->toContain('Require all denied')->toContain('Deny from all')->toContain('RewriteRule ^ - [F]')
        ->and($script)->toContain('closed.htaccess" "$target/system/.htaccess"')->toContain('closed.htaccess" "$target/site/.htaccess"');
});

test('a page of the admin is fetched ahead, but runs only after the texts are there', function (): void {
    // In a release the page's own script ran before app.ts had its language, and showed the keys of the texts.
    preg_match('/@vite\((.*?)\)/', File::get(resource_path('views/app.blade.php')), $match);

    expect($match[1] ?? '')->toContain('resources/js/app.ts')->not->toContain('pages');
});
