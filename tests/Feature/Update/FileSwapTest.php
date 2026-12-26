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
        // The running site: the program, what belongs to the site, and the web root.
        'home/system/app/Old.php' => 'old', 'home/system/app/Both.php' => 'old', 'home/system/VERSION' => '1',
        'home/system/manifest.json' => json_encode(['files' => ['humans.txt' => hash('sha256', 'shipped'), 'favicon.ico' => hash('sha256', 'shipped')]]),
        'home/site/definitions/schema/own.json' => 'own', 'home/site/.env' => 'secret', 'home/site/storage/logs/a.log' => 'log',
        'web/index.php' => 'old', 'web/robots.txt' => 'written by the site', 'web/humans.txt' => 'shipped', 'web/favicon.ico' => 'client logo',
        'web/assets/admin/old.js' => 'old', 'web/media/photo.jpg' => 'photo', 'web/cache/pages/index.html' => 'page',
        'web/.htaccess' => "# php -- BEGIN cPanel-generated handler\nAddHandler php84\n{$oldBlock}Redirect /a /b\n",
        // The new version.
        'new/system/app/New.php' => 'new', 'new/system/app/Both.php' => 'new', 'new/system/VERSION' => '2', 'new/system/lib/x.php' => 'new',
        'new/system/manifest.json' => '{}', 'new/system/.htaccess' => 'closed',
        'new/site/.htaccess' => 'closed', 'new/site/storage/logs/.gitignore' => '*',
        'new/index.php' => 'new', 'new/humans.txt' => 'new', 'new/favicon.ico' => 'new', 'new/installer.php' => 'installer',
        'new/assets/admin/new.js' => 'new', 'new/.htaccess' => "# BEGIN CMS\nnew rules \$1 \\1\n# END CMS\n",
    ]);

    $this->snapshot = fn (): array => collect(['home', 'web'])
        ->flatMap(fn (string $folder): array => File::allFiles("{$this->root}/{$folder}", true))
        ->mapWithKeys(fn (SplFileInfo $file): array => [substr($file->getPathname(), strlen($this->root)) => $file->getContents()])
        ->sortKeys()
        ->all();
    $this->swap = new FileSwap("{$this->root}/home/system", "{$this->root}/web", "{$this->root}/new", "{$this->root}/backup", "{$this->root}/journal");
});

afterEach(fn () => File::deleteDirectory($this->root));

test('the program is replaced, everything of the site stays', function (): void {
    $this->swap->apply();

    expect(($this->snapshot)())->toBe([
        '/home/site/.env' => 'secret',
        // Put back if it was missing: it keeps the web out.
        '/home/site/.htaccess' => 'closed',
        '/home/site/definitions/schema/own.json' => 'own',
        '/home/site/storage/logs/a.log' => 'log',
        // The program as a whole: nothing of the old one stays.
        '/home/system/.htaccess' => 'closed',
        '/home/system/VERSION' => '2',
        '/home/system/app/Both.php' => 'new',
        '/home/system/app/New.php' => 'new',
        '/home/system/lib/x.php' => 'new',
        '/home/system/manifest.json' => '{}',
        '/web/.htaccess' => "# php -- BEGIN cPanel-generated handler\nAddHandler php84\n# BEGIN CMS\nnew rules \$1 \\1\n# END CMS\nRedirect /a /b\n",
        '/web/assets/admin/new.js' => 'new',
        '/web/cache/pages/index.html' => 'page',
        '/web/favicon.ico' => 'client logo',
        '/web/humans.txt' => 'new',
        '/web/index.php' => 'new',
        '/web/media/photo.jpg' => 'photo',
        '/web/robots.txt' => 'written by the site',
    ]);
});

test('layout B: the same with everything in the web root', function (): void {
    foreach (['system', 'site'] as $folder) {
        rename("{$this->root}/home/{$folder}", "{$this->root}/web/{$folder}");
    }

    $before = ($this->snapshot)();
    $swap = new FileSwap("{$this->root}/web/system", "{$this->root}/web", "{$this->root}/new", "{$this->root}/backup", "{$this->root}/journal");
    $swap->apply();

    expect(File::get("{$this->root}/web/system/VERSION"))->toBe('2')
        ->and(File::get("{$this->root}/web/site/.env"))->toBe('secret')
        ->and(File::get("{$this->root}/web/assets/admin/new.js"))->toBe('new')
        ->and(is_file("{$this->root}/web/installer.php"))->toBeFalse();

    $swap->undo();
    expect(($this->snapshot)())->toBe($before);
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
    chmod("{$this->root}/{$broken}", 0555);

    expect(fn () => $this->swap->apply())->toThrow(ErrorException::class);

    chmod("{$this->root}/{$broken}", 0755);
    $this->swap->undo();
    expect(($this->snapshot)())->toBe($before);
})->with(['web', 'home']);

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
