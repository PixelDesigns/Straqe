<?php

declare(strict_types=1);

use App\Core\Models\ActivityLogEntry;
use App\Core\Models\User;
use App\Core\Update\UpdateException;
use App\Core\Update\UpdatePackage;
use App\Core\Update\Updater;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->directory = storage_path('framework/testing/update-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($this->directory);
    $pair = sodium_crypto_sign_keypair();
    $this->secretKey = sodium_crypto_sign_secretkey($pair);
    $this->publicKey = base64_encode(sodium_crypto_sign_publickey($pair));

    $this->build = function (array $changes = [], ?Closure $tamper = null, ?string $secretKey = null): string {
        $files = ['system/vendor/autoload.php' => '<?php', 'index.php' => '<?php', 'system/app/A.php' => 'új', ...($changes['contents'] ?? [])];
        $manifest = json_encode([
            'version' => $changes['version'] ?? '99.0.0',
            'requires' => ['php' => '8.4.0', 'mariadb' => '10.11.0', ...($changes['requires'] ?? [])],
            'files' => array_map(fn (string $content): string => hash('sha256', $content), $files),
        ]);
        $path = $this->directory.'/package.zip';
        File::delete($path);
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('system/manifest.json', $manifest);
        $zip->addFromString('system/manifest.sig', base64_encode(sodium_crypto_sign_detached($manifest, $secretKey ?? $this->secretKey)));

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        if ($tamper !== null) {
            $tamper($zip);
        }

        $zip->close();

        return $path;
    };
    $this->open = function (string $path): void {
        $package = new UpdatePackage($path, $this->publicKey);
        $package->ensureFits('1.0.0');
        $package->extract($this->directory.'/out', 0, microtime(true) + 10);
    };
});

afterEach(fn () => File::deleteDirectory($this->directory));

test('a signed package is unpacked', function (): void {
    ($this->open)(($this->build)());

    expect(File::get($this->directory.'/out/system/app/A.php'))->toBe('új')
        ->and(is_file($this->directory.'/out/system/manifest.json'))->toBeTrue();
});

test('unpacking goes on where it stopped', function (): void {
    $package = new UpdatePackage(($this->build)(), $this->publicKey);

    expect($package->extract($this->directory.'/out', 0, 0.0))->toBe(1)
        ->and($package->extract($this->directory.'/out', 1, 0.0))->toBe(2)
        ->and($package->extract($this->directory.'/out', 2, 0.0))->toBe(3)
        ->and(File::allFiles($this->directory.'/out'))->toHaveCount(4);
});

test('a manipulated package is refused', function (Closure $build, string $error): void {
    expect(fn () => ($this->open)($build->call($this)))->toThrow(UpdateException::class, $error);
})->with([
    'other key' => [fn () => ($this->build)([], null, sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())), 'aláírása nem érvényes'],
    'no signature' => [fn () => ($this->build)([], fn (ZipArchive $zip) => $zip->deleteName('system/manifest.sig')), 'nincs aláírva'],
    'changed manifest' => [fn () => ($this->build)([], fn (ZipArchive $zip) => $zip->addFromString('system/manifest.json', '{}')), 'aláírása nem érvényes'],
    'changed file' => [fn () => ($this->build)([], fn (ZipArchive $zip) => $zip->addFromString('system/app/A.php', 'rossz')), 'app/A.php'],
    'extra file' => [fn () => ($this->build)([], fn (ZipArchive $zip) => $zip->addFromString('system/app/Shell.php', 'rossz')), 'system/app/Shell.php'],
    'missing file' => [fn () => ($this->build)([], fn (ZipArchive $zip) => $zip->deleteName('system/app/A.php')), 'app/A.php'],
    'old version' => [fn () => ($this->build)(['version' => '1.0.0']), 'nem újabb'],
    'newer PHP' => [fn () => ($this->build)(['requires' => ['php' => '99.0.0']]), 'PHP 99.0.0'],
    'newer MariaDB' => [fn () => ($this->build)(['requires' => ['mariadb' => '99.0.0']]), 'MariaDB 99.0.0'],
    'path outside' => [fn () => ($this->build)(['contents' => ['../x.php' => 'x']]), 'nem a Straqe'],
]);

test('paths', function (string $path, bool $safe): void {
    expect(UpdatePackage::isSafe($path))->toBe($safe);
})->with([
    ['system/app/A.php', true], ['.htaccess', true], ['assets/a.js', true], ['system/vendor/a/..b/c', true],
    // Of the site only its empty folders and the file that closes it.
    ['site/.htaccess', true], ['site/storage/framework/views/.gitignore', true],
    ['site/.env', false], ['site/storage/logs/a.log', false], ['site/storage/framework/maintenance.php', false], ['site/definitions/a.json', false], ['site', false],
    ['media/a.jpg', false], ['cache/pages/index.html', false], ['robots.txt', false], ['SITE/.env', false], ["site/.htaccess\n", false],
    ['../a', false], ['a/../b', false], ['a/..', false], ['/etc/a', false], ['a//b', false], ['a\\b', false],
    ["a\nb", false], ['C:a', false], ['.env', false],
]);

test('something that is not a zip', function (): void {
    File::put($this->directory.'/x.zip', 'semmi');
    new UpdatePackage($this->directory.'/x.zip', $this->publicKey);
})->throws(UpdateException::class, 'nem érvényes zip');

test('the page needs the developer and the password', function (): void {
    $this->actingAs(User::factory()->admin()->create())->get('/admin/system/update')->assertForbidden();

    $this->actingAs(User::factory()->developer()->create());
    $this->get('/admin/system/update')->assertRedirect('/admin/user/confirm-password');

    foreach (['upload', 'verify', 'extract', 'start'] as $step) {
        $this->postJson("/admin/system/update/{$step}")->assertStatus(423);
    }

    $this->withSession(['auth.password_confirmed_at' => time()])->get('/admin/system/update')->assertOk();
});

test('a development copy never updates itself', function (): void {
    expect(app(Updater::class)->isAvailable())->toBeFalse();
    $this->actingAs(User::factory()->developer()->create())->withSession(['auth.password_confirmed_at' => time()]);

    foreach (['upload?offset=0', 'verify', 'extract', 'start'] as $step) {
        $this->postJson("/admin/system/update/{$step}")->assertUnprocessable();
    }

    expect(ActivityLogEntry::query()->where('action', 'like', 'system.%')->exists())->toBeFalse()
        ->and(Updater::isRunning())->toBeFalse();
});

test('the built-in public key is usable', function (): void {
    expect(strlen((string) base64_decode(config('cms.release_public_key'), true)))->toBe(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES);
});

test('the runner needs nothing from Laravel until the new version starts', function (): void {
    foreach (['DatabaseDump', 'FileSwap'] as $class) {
        expect(File::get(app_path("Core/Update/Standalone/{$class}.php")))
            ->not->toContain('Illuminate')->not->toContain('storage_path(')->not->toContain('config(');
    }
});
