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
        'system/VERSION' => "9.9.9\n",
        'index.php' => '<?php // index',
        '.htaccess' => "# BEGIN CMS\nRewriteEngine On\n# END CMS\n",
        'system/app/Core/Thing.php' => '<?php // app',
        'site/.htaccess' => 'closed',
    ];
    $this->package = function (array $files, ?callable $change = null): string {
        $manifest = json_encode(['version' => '9.9.9', 'requires' => ['php' => '8.4.0', 'mariadb' => '10.11.0'], 'files' => array_map(fn (string $text): string => hash('sha256', $text), $files)], JSON_UNESCAPED_SLASHES);
        $file = $this->web.'/straqe-9.9.9.zip';
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('system/manifest.json', $manifest);
        $zip->addFromString('system/manifest.sig', base64_encode(sodium_crypto_sign_detached($manifest, $this->secret)));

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
        ->and(installer_home($this->web))->toBe($this->root.'/straqe');
    $manifest = installer_manifest($zip, $this->public);
    expect($manifest)->toBeArray()->and($manifest['version'])->toBe('9.9.9');

    // In two pieces, like the browser asks for them.
    $home = $this->root.'/straqe';
    $next = installer_extract($zip, $manifest, $this->web, $home, 0, 4);
    expect($next)->toBe(4);
    expect(installer_extract($zip, $manifest, $this->web, $home, $next, 4))->toBe(7);
    installer_finish($this->web, $home);

    expect(file_get_contents($this->web.'/index.php'))->toBe('<?php // index')
        ->and(file_get_contents($this->root.'/straqe/system/app/Core/Thing.php'))->toBe('<?php // app')
        ->and(file_get_contents($this->web.'/.htaccess'))->toStartWith("# BEGIN CMS\nRewriteEngine On\n# END CMS")->toContain('AddHandler application/x-httpd-ea-php84')
        ->and(is_file($home.'/site/.htaccess'))->toBeTrue()
        // The next update compares with it.
        ->and(is_file($home.'/system/manifest.json'))->toBeTrue()
        ->and(is_file($this->web.'/index.html.old'))->toBeTrue()
        ->and(is_file($zip))->toBeFalse()
        ->and(installer_other_site($this->web))->toBe(['index.php']);

    // Unpacked again (a stopped run): the cPanel lines are not doubled.
    $zip = ($this->package)($this->files);
    installer_extract($zip, installer_manifest($zip, $this->public), $this->web, $home, 0);
    expect(substr_count((string) file_get_contents($this->web.'/.htaccess'), 'AddHandler'))->toBe(1)
        ->and(substr_count((string) file_get_contents($this->web.'/.htaccess'), '# BEGIN CMS'))->toBe(1);
});

test('layout B puts everything into the web root', function (): void {
    $zip = ($this->package)($this->files);
    installer_extract($zip, installer_manifest($zip, $this->public), $this->web, $this->web, 0);

    expect(is_file($this->web.'/index.php'))->toBeTrue()->and(is_file($this->web.'/system/app/Core/Thing.php'))->toBeTrue()
        ->and(file_exists($this->root.'/straqe'))->toBeFalse();
});

test('an unsigned, foreign or changed package is refused', function (): void {
    $zip = ($this->package)($this->files);
    $other = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    expect(installer_manifest($zip, $other))->toBeString()->toContain('signature of the package is not valid');

    // A file the signed list does not know: nothing is written after it.
    $zip = ($this->package)($this->files, fn (ZipArchive $zip) => $zip->addFromString('system/app/evil.php', '<?php evil();'));
    $result = installer_extract($zip, installer_manifest($zip, $this->public), $this->web, $this->web, 0);
    expect($result)->toBeString()->toContain('system/app/evil.php');

    // Changed after signing.
    $zip = ($this->package)($this->files, fn (ZipArchive $zip) => $zip->addFromString('system/app/Core/Thing.php', '<?php changed();'));
    expect(installer_extract($zip, installer_manifest($zip, $this->public), $this->web, $this->web, 0))->toBeString();
    expect(installer_is_safe('../etc/passwd'))->toBeFalse()->and(installer_is_safe('.env'))->toBeFalse()->and(installer_is_safe('site/x.json'))->toBeFalse()->and(installer_is_safe('site/.env'))->toBeFalse()->and(installer_is_safe('media/a.php'))->toBeFalse()
        ->and(installer_is_safe('site/.htaccess'))->toBeTrue()->and(installer_is_safe('site/storage/logs/.gitignore'))->toBeTrue()->and(installer_is_safe('system/app/a.php'))->toBeTrue();
});

test('another site in the folder stops it, and a second site of the hosting gets a folder of its own', function (): void {
    file_put_contents($this->web.'/wp-config.php', '<?php');
    expect(installer_other_site($this->web))->toBe(['wp-config.php'])
        ->and(installer_home($this->web))->toBe($this->root.'/straqe');

    mkdir($this->root.'/straqe');
    expect(installer_home($this->web))->toBe($this->root.'/straqe-public_html');
    mkdir($this->root.'/straqe-public_html');
    expect(installer_home($this->web))->toBeNull();
});

test('a release unpacked over an installed site is recognised by the settings of that site', function (): void {
    File::ensureDirectoryExists($this->root.'/straqe/site');
    expect(installer_installed($this->web))->toBeNull();

    file_put_contents($this->root.'/straqe/site/.env', "APP_KEY=\"x\"\nCMS_PUBLIC_PATH=\"{$this->root}/another\"\n");
    expect(installer_installed($this->web))->toBeNull();

    file_put_contents($this->root.'/straqe/site/.env', "APP_KEY=\"x\"\nCMS_PUBLIC_PATH=\"{$this->web}\"\nMAIL=\"\"\n");
    expect(installer_installed($this->web))->toBe('straqe');
});

test('the folder chosen at the first piece of the zip stays the same', function (): void {
    file_put_contents($this->web.'/.installer-lock', 'owner');

    expect(installer_chosen_home($this->web, 'owner', true))->toBe($this->root.'/straqe');
    // By now it is there: another one must not be begun.
    mkdir($this->root.'/straqe');
    expect(installer_chosen_home($this->web, 'owner', true))->toBe($this->root.'/straqe')
        ->and(installer_lock_owner($this->web))->toBe('owner');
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

/** A release unpacked in the web root, the way the file manager of a hosting does it. */
function unpackedRelease(object $test, array $more = []): array
{
    $files = [...$test->files, 'system/vendor/autoload.php' => '<?php // autoload', 'site/storage/app/.gitignore' => '*', 'assets/admin/app.js' => '// js', 'installer.php' => '<?php // installer', ...$more];
    $manifest = json_encode(['version' => '9.9.9', 'requires' => ['php' => '8.4.0', 'mariadb' => '10.11.0'], 'files' => array_map(fn (string $text): string => hash('sha256', $text), $files)], JSON_UNESCAPED_SLASHES);

    foreach ([...$files, 'system/manifest.json' => $manifest, 'system/manifest.sig' => base64_encode(sodium_crypto_sign_detached($manifest, $test->secret))] as $name => $text) {
        File::ensureDirectoryExists(dirname("{$test->web}/{$name}"));
        file_put_contents("{$test->web}/{$name}", $text);
    }

    return installer_signed_list($manifest, (string) file_get_contents("{$test->web}/system/manifest.sig"), $test->public);
}

test('an unpacked release is recognised, and every file of it is checked against the signed list', function (): void {
    expect(installer_is_unpacked($this->web))->toBeFalse();
    $manifest = unpackedRelease($this);

    expect(installer_is_unpacked($this->web))->toBeTrue()
        ->and($manifest)->toBeArray()
        // In pieces, like the browser asks for them.
        ->and(installer_verify($this->web, $manifest, 0, 4))->toBe(4)
        ->and(installer_verify($this->web, $manifest, 4, 4))->toBe(8)
        ->and(installer_verify($this->web, $manifest, 8, 4))->toBe(count($manifest['files']));

    // The hosting wrote its own lines into the .htaccess: our part is whole, so it is fine.
    file_put_contents($this->web.'/.htaccess', file_get_contents($this->web.'/.htaccess')."\n# php -- BEGIN cPanel-generated handler\nAddHandler application/x-httpd-ea-php84 .php\n# php -- END\n");
    expect(installer_verify($this->web, $manifest, 0))->toBe(count($manifest['files']));

    // A changed file, a changed rule or a missing file stops it.
    file_put_contents($this->web.'/system/app/Core/Thing.php', '<?php changed();');
    expect(installer_verify($this->web, $manifest, 0))->toBeString()->toContain('system/app/Core/Thing.php');
    file_put_contents($this->web.'/system/app/Core/Thing.php', '<?php // app');
    file_put_contents($this->web.'/.htaccess', "# BEGIN CMS\nRewriteRule ^ evil.php\n# END CMS\n");
    expect(installer_verify($this->web, $manifest, 0))->toBeString()->toContain('.htaccess');
    unlink($this->web.'/.htaccess');
    expect(installer_verify($this->web, $manifest, 0))->toBeString();

    // Signed by somebody else: not a release.
    $other = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    expect(installer_signed_list((string) file_get_contents($this->web.'/system/manifest.json'), (string) file_get_contents($this->web.'/system/manifest.sig'), $other))->toBeString();
});

test('layout A moves the program and the folder of the site out of the web root', function (): void {
    unpackedRelease($this);
    file_put_contents($this->web.'/.htaccess', file_get_contents($this->web.'/.htaccess')."\nAddHandler application/x-httpd-ea-php84 .php\n");
    file_put_contents($this->web.'/index.html', 'cPanel');
    file_put_contents($this->web.'/straqe-9.9.9.zip', 'the uploaded zip');
    file_put_contents($this->web.'/.installer-lock', 'owner');
    mkdir($this->web.'/cgi-bin');
    $home = (string) installer_home($this->web);

    expect($home)->toBe($this->root.'/straqe')->and(installer_arrange($this->web, $home))->toBeTrue();
    installer_finish_unpacked($this->web, $home);

    expect(file_get_contents($home.'/system/app/Core/Thing.php'))->toBe('<?php // app')
        ->and(is_file($home.'/system/vendor/autoload.php'))->toBeTrue()
        ->and(is_file($home.'/site/storage/app/.gitignore'))->toBeTrue()
        ->and(is_file($home.'/system/VERSION'))->toBeTrue()
        // Nobody but the owner of the account gets into it.
        ->and(fileperms($home.'/site') & 0777)->toBe(0700)
        // The lines of the hosting are where they were.
        ->and(file_get_contents($this->web.'/.htaccess'))->toStartWith("# BEGIN CMS\nRewriteEngine On\n# END CMS")->toContain('AddHandler application/x-httpd-ea-php84')
        // Nothing of the program or of the package stays in the web root.
        ->and(array_values(array_diff(scandir($this->web) ?: [], ['.', '..'])))->toBe(['.htaccess', 'assets', 'cgi-bin', 'index.html.old', 'index.php', 'installer.php'])
        ->and(is_file($home.'/system/manifest.sig'))->toBeFalse()
        ->and(installer_is_unpacked($this->web))->toBeFalse();
});

test('when one of the two folders cannot be moved, both stay', function (): void {
    unpackedRelease($this);
    $home = $this->root.'/straqe';
    // Something is in the way of site/.
    File::ensureDirectoryExists($home);
    file_put_contents($home.'/site', 'in the way');
    set_error_handler(fn (): bool => true);

    try {
        expect(installer_arrange($this->web, $home))->toBeString()->toContain('site');
    } finally {
        restore_error_handler();
    }

    expect(installer_is_unpacked($this->web))->toBeTrue()->and(is_dir($home.'/system'))->toBeFalse();
});

test('layout B leaves an unpacked release where it is', function (): void {
    unpackedRelease($this);
    file_put_contents($this->web.'/straqe-9.9.9.zip', 'the uploaded zip');
    installer_finish_unpacked($this->web, $this->web);

    expect(is_file($this->web.'/index.php'))->toBeTrue()->and(is_file($this->web.'/system/app/Core/Thing.php'))->toBeTrue()
        ->and(is_file($this->web.'/system/manifest.sig'))->toBeFalse()->and(is_file($this->web.'/straqe-9.9.9.zip'))->toBeFalse()
        ->and(file_exists($this->root.'/straqe'))->toBeFalse()
        ->and(installer_is_unpacked($this->web))->toBeFalse();
});

test('the installer in a zip is not unpacked over the one that runs, and the lock holds only a hash', function (): void {
    $zip = ($this->package)([...$this->files, 'installer.php' => '<?php // from the zip']);
    file_put_contents($this->web.'/installer.php', '<?php // the one that runs');
    installer_extract($zip, installer_manifest($zip, $this->public), $this->web, $this->web, 0);

    expect(file_get_contents($this->web.'/installer.php'))->toBe('<?php // the one that runs');

    $_COOKIE['cms_installer'] = 'the-token-of-this-browser';
    file_put_contents($this->web.'/.installer-lock', hash('sha256', 'the-token-of-this-browser')."\nchecked");
    expect(installer_is_own(installer_lock_owner($this->web)))->toBeTrue();
    // Reading the file from the web gives nothing to run it with.
    $_COOKIE['cms_installer'] = (string) installer_lock_owner($this->web);
    expect(installer_is_own(installer_lock_owner($this->web)))->toBeFalse();
    unset($_COOKIE['cms_installer']);
});

test('the front controller starts the installer only in a package that was just unpacked', function (): void {
    $index = (string) file_get_contents(__DIR__.'/../../../public/index.php');

    // In the web root itself, with the signature beside it, and never on a site that has its settings.
    expect($index)->toContain("\$root === __DIR__ && is_file(__DIR__.'/installer.php') && is_file(\$basePath.'/manifest.sig') && ! is_file(\$root.'/site/.env')")
        ->and(strpos($index, "require __DIR__.'/installer.php'"))->toBeLessThan(strpos($index, "require \$basePath.'/vendor/autoload.php'"))
        // An update that stopped half-way is found too: by site/, which is always there.
        ->and($index)->toContain("is_dir(\$root.'/site/storage')");
});
