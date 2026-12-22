<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/*
 * The one-file installer (scripts/installer/installer.php) without a web
 * server: its functions on a small signed package in a temporary folder.
 */
if (! defined('INSTALLER_NO_RUN')) {
    define('INSTALLER_NO_RUN', true);
}

require_once __DIR__.'/../../../scripts/installer/installer.php';

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/cms-installer-'.uniqid();
    $this->web = $this->root.'/public_html';
    File::ensureDirectoryExists($this->web);
    $pair = sodium_crypto_sign_keypair();
    $this->public = base64_encode(sodium_crypto_sign_publickey($pair));
    $this->secret = sodium_crypto_sign_secretkey($pair);
    $this->files = [
        'VERSION' => "9.9.9\n",
        'public/index.php' => '<?php // index',
        'public/.htaccess' => "# BEGIN CMS\nRewriteEngine On\n# END CMS\n",
        'app/Core/Thing.php' => '<?php // app',
    ];
    $this->package = function (array $files, ?callable $change = null): string {
        $manifest = json_encode(['version' => '9.9.9', 'requires' => ['php' => '8.4.0', 'mariadb' => '10.11.0'], 'files' => array_map(fn (string $text): string => hash('sha256', $text), $files)], JSON_UNESCAPED_SLASHES);
        $file = $this->web.'/straqe-9.9.9.zip';
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('manifest.json', $manifest);
        $zip->addFromString('manifest.sig', base64_encode(sodium_crypto_sign_detached($manifest, $this->secret)));

        foreach ($files as $name => $text) {
            $zip->addFromString($name, $text);
        }

        if ($change !== null) {
            $change($zip);
        }

        $zip->close();

        return $file;
    };
});

afterEach(fn () => File::deleteDirectory($this->root));

test('a signed package is unpacked beside the web root, the cPanel lines kept', function (): void {
    $zip = ($this->package)($this->files);
    file_put_contents($this->web.'/.htaccess', "# php -- BEGIN cPanel-generated handler\nAddHandler application/x-httpd-ea-php84 .php\n# php -- END\n");
    file_put_contents($this->web.'/index.html', 'cPanel');

    expect(installer_zip($this->web))->toBe($zip)
        ->and(installer_other_site($this->web))->toBe([])
        ->and(installer_can_use_a($this->web))->toBeTrue();
    $manifest = installer_manifest($zip, $this->public);
    expect($manifest)->toBeArray()->and($manifest['version'])->toBe('9.9.9');

    // In two pieces, like the browser asks for them.
    $next = installer_extract($zip, $manifest, $this->web, 'A', 0, 3);
    expect($next)->toBe(3);
    expect(installer_extract($zip, $manifest, $this->web, 'A', $next, 3))->toBe(6);
    installer_finish($this->web, $zip);

    expect(file_get_contents($this->web.'/index.php'))->toBe('<?php // index')
        ->and(file_get_contents($this->root.'/cms/app/Core/Thing.php'))->toBe('<?php // app')
        ->and(file_get_contents($this->web.'/.htaccess'))->toStartWith("# BEGIN CMS\nRewriteEngine On\n# END CMS")->toContain('AddHandler application/x-httpd-ea-php84')
        ->and(is_file($this->web.'/index.html.old'))->toBeTrue()
        ->and(is_file($zip))->toBeFalse()
        ->and(installer_other_site($this->web))->toBe(['index.php']);

    // Unpacked again (a stopped run): the cPanel lines are not doubled.
    $zip = ($this->package)($this->files);
    installer_extract($zip, installer_manifest($zip, $this->public), $this->web, 'A', 0);
    expect(substr_count((string) file_get_contents($this->web.'/.htaccess'), 'AddHandler'))->toBe(1)
        ->and(substr_count((string) file_get_contents($this->web.'/.htaccess'), '# BEGIN CMS'))->toBe(1);
});

test('layout B puts everything into the web root', function (): void {
    $zip = ($this->package)($this->files);
    installer_extract($zip, installer_manifest($zip, $this->public), $this->web, 'B', 0);

    expect(is_file($this->web.'/public/index.php'))->toBeTrue()->and(is_file($this->web.'/app/Core/Thing.php'))->toBeTrue()
        ->and(file_exists($this->root.'/cms'))->toBeFalse();
});

test('an unsigned, foreign or changed package is refused', function (): void {
    $zip = ($this->package)($this->files);
    $other = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    expect(installer_manifest($zip, $other))->toBeString()->toContain('signature of the package is not valid');

    // A file the signed list does not know: nothing is written after it.
    $zip = ($this->package)($this->files, fn (ZipArchive $zip) => $zip->addFromString('app/evil.php', '<?php evil();'));
    $result = installer_extract($zip, installer_manifest($zip, $this->public), $this->web, 'B', 0);
    expect($result)->toBeString()->toContain('app/evil.php');

    // Changed after signing.
    $zip = ($this->package)($this->files, fn (ZipArchive $zip) => $zip->addFromString('app/Core/Thing.php', '<?php changed();'));
    expect(installer_extract($zip, installer_manifest($zip, $this->public), $this->web, 'B', 0))->toBeString();
    expect(installer_is_safe('../etc/passwd'))->toBeFalse()->and(installer_is_safe('.env'))->toBeFalse()->and(installer_is_safe('site/x.json'))->toBeFalse()->and(installer_is_safe('app/a.php'))->toBeTrue();
});

test('another site in the folder stops it, and layout A needs a free parent', function (): void {
    file_put_contents($this->web.'/wp-config.php', '<?php');
    mkdir($this->root.'/cms');

    expect(installer_other_site($this->web))->toBe(['wp-config.php'])->and(installer_can_use_a($this->web))->toBeFalse();
});

test('the built installer is valid PHP with the release key', function (): void {
    $text = (string) file_get_contents(__DIR__.'/../../../scripts/installer/installer.php');
    preg_match("/'release_public_key' => '([^']*)'/", (string) file_get_contents(__DIR__.'/../../../config/cms.php'), $match);

    // The release script puts the key in its place; old PHP can still read the file and say what it needs.
    expect($text)->toContain("const INSTALLER_PUBLIC_KEY = '__PUBLIC_KEY__';")->not->toContain('str_starts_with(')->not->toContain('match (')
        ->and($match[1] ?? '')->toMatch('/^[A-Za-z0-9+\/]+=*$/');
});

test('it speaks Hungarian to a Hungarian browser and English to every other one', function (): void {
    $before = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null;

    foreach (['hu-HU,hu;q=0.9,en;q=0.8' => 'A zip nem nyitható meg.', 'en-GB,en;q=0.9,hu;q=0.8' => 'The zip cannot be opened.', 'de,en;q=0.8' => 'The zip cannot be opened.', '' => 'The zip cannot be opened.'] as $browser => $text) {
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $browser;
        expect(installer_t('The zip cannot be opened.'))->toBe($text);
    }

    $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $before;
    // Every text that is said has its pair.
    preg_match_all("/installer_t\('((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents(__DIR__.'/../../../scripts/installer/installer.php'), $match);
    expect($match[1])->not->toBeEmpty()->and(array_values(array_diff(array_map(stripslashes(...), $match[1]), array_keys(INSTALLER_HUNGARIAN))))->toBe([]);
});
