<?php

declare(strict_types=1);

use App\Core\Update\Standalone\FileSwap;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->root = storage_path('framework/testing/swap-'.bin2hex(random_bytes(4)));
    $write = function (array $files): void {
        foreach ($files as $path => $content) {
            File::ensureDirectoryExists(dirname("{$this->root}/{$path}"));
            File::put("{$this->root}/{$path}", $content);
        }
    };

    $oldBlock = "# BEGIN CMS\nold rules\n# END CMS\n";
    $write([
        // The running site: some shipped files, some changed, some its own.
        'site/app/Old.php' => 'old', 'site/app/Both.php' => 'old', 'site/VERSION' => '1',
        'site/site/schema/own.json' => 'own', 'site/.env' => 'secret', 'site/storage/logs/a.log' => 'log',
        'site/.htaccess' => $oldBlock,
        'site/manifest.json' => json_encode(['files' => [
            'public/robots.txt' => hash('sha256', 'shipped'), 'public/favicon.svg' => hash('sha256', 'shipped'),
        ]]),
        'web/index.php' => 'old', 'web/robots.txt' => 'shipped', 'web/favicon.svg' => 'client logo',
        'web/build/old.js' => 'old', 'web/media/photo.jpg' => 'photo',
        'web/.htaccess' => "# php -- BEGIN cPanel-generated handler\nAddHandler php84\n{$oldBlock}Redirect /a /b\n",
        // The new version.
        'new/app/New.php' => 'new', 'new/app/Both.php' => 'new', 'new/VERSION' => '2', 'new/lib/x.php' => 'new',
        'new/manifest.json' => '{}', 'new/storage/logs/.gitignore' => '*',
        'new/.htaccess' => "# BEGIN CMS\nnew rules \$1 \\1\n# END CMS\n",
        'new/public/index.php' => 'new', 'new/public/robots.txt' => 'new', 'new/public/favicon.svg' => 'new',
        'new/public/build/new.js' => 'new', 'new/public/.htaccess' => "# BEGIN CMS\nnew public rules\n# END CMS\n",
    ]);

    $this->snapshot = fn (): array => collect(['site', 'web'])
        ->flatMap(fn (string $folder): array => File::allFiles("{$this->root}/{$folder}", true))
        ->mapWithKeys(fn (SplFileInfo $file): array => [substr($file->getPathname(), strlen($this->root)) => $file->getContents()])
        ->sortKeys()
        ->all();
    $this->swap = new FileSwap("{$this->root}/site", "{$this->root}/web", "{$this->root}/new", "{$this->root}/backup", "{$this->root}/journal");
});

afterEach(fn () => File::deleteDirectory($this->root));

test('the program is replaced, everything of the site stays', function (): void {
    $this->swap->apply();

    expect(($this->snapshot)())->toBe([
        '/site/.env' => 'secret',
        '/site/.htaccess' => "# BEGIN CMS\nnew rules \$1 \\1\n# END CMS\n",
        '/site/VERSION' => '2',
        '/site/app/Both.php' => 'new',
        '/site/app/New.php' => 'new',
        '/site/lib/x.php' => 'new',
        '/site/manifest.json' => '{}',
        '/site/site/schema/own.json' => 'own',
        '/site/storage/logs/a.log' => 'log',
        '/web/.htaccess' => "# php -- BEGIN cPanel-generated handler\nAddHandler php84\n# BEGIN CMS\nnew public rules\n# END CMS\nRedirect /a /b\n",
        '/web/build/new.js' => 'new',
        '/web/favicon.svg' => 'client logo',
        '/web/index.php' => 'new',
        '/web/media/photo.jpg' => 'photo',
        '/web/robots.txt' => 'new',
    ]);
});

test('undoing brings back exactly the old state', function (): void {
    $before = ($this->snapshot)();

    $this->swap->apply();
    $this->swap->undo();
    expect(($this->snapshot)())->toBe($before);

    // Undoing twice changes nothing, so an interrupted undo can be repeated.
    $this->swap->undo();
    expect(($this->snapshot)())->toBe($before);
});

test('it can be undone after a crash at any entry of the journal', function (): void {
    $before = ($this->snapshot)();
    $this->swap->apply();
    $journal = file("{$this->root}/journal");
    $this->swap->undo();

    // The last entry is written, but its operation never happens.
    foreach (array_keys($journal) as $last) {
        $entry = json_decode($journal[$last], true);

        if (! $entry['existed']) {
            continue;
        }

        File::put("{$this->root}/journal", $journal[$last]);
        $this->swap->undo();
        expect(($this->snapshot)())->toBe($before);
    }

    // Half a line, as a full disk would leave it.
    File::put("{$this->root}/journal", substr($journal[0], 0, 20));
    $this->swap->undo();
    expect(($this->snapshot)())->toBe($before);
});

test('a swap that fails half-way can be undone', function (string $broken): void {
    $before = ($this->snapshot)();
    $target = "{$this->root}/web";
    chmod($broken === 'web' ? $target : "{$this->root}/site", 0555);

    expect(fn () => $this->swap->apply())->toThrow(ErrorException::class);

    chmod($broken === 'web' ? $target : "{$this->root}/site", 0755);
    $this->swap->undo();
    expect(($this->snapshot)())->toBe($before);
})->with(['web', 'site']);

test('a rewritten .htaccess is left alone', function (): void {
    expect(FileSwap::mergeBlock("own rules\n", "# BEGIN CMS\nx\n# END CMS\n"))->toBeNull();
});

test('a removed folder never takes the target of a link with it', function (): void {
    File::makeDirectory("{$this->root}/victim");
    File::put("{$this->root}/victim/keep.txt", 'keep');
    File::makeDirectory("{$this->root}/folder");
    symlink("{$this->root}/victim", "{$this->root}/folder/link");

    FileSwap::remove("{$this->root}/folder");

    expect(is_file("{$this->root}/victim/keep.txt"))->toBeTrue()
        ->and(is_dir("{$this->root}/folder"))->toBeFalse();
});
