<?php

declare(strict_types=1);

/*
 * The installer of a release. It is part of the package, and works two ways.
 *
 * Unpacked (the usual way, like WordPress): the release zip is unpacked in the
 * web root with the file manager of the hosting, and the site is opened.
 * public/index.php starts this file while nothing is set up. It checks the
 * server, the signature of the package and every file against it, moves the
 * application out of the web root when it can (layout A, docs/INSTALLATION.md),
 * and hands over to the web installer at /install. Then it deletes itself.
 *
 * Beside a zip: where a hosting cannot unpack, this file (taken out of the zip)
 * and the zip are uploaded into the web root and /installer.php is opened: it
 * unpacks the zip in pieces, every file checked.
 *
 * Like the update's standalone classes (D-030) it uses no Laravel and no
 * package, and it parses on old PHP too, so that it can say which version is
 * needed. build-release.sh writes the public key of the releases into it.
 */

const INSTALLER_PUBLIC_KEY = '__PUBLIC_KEY__';
const INSTALLER_MIN_PHP = '8.4.0';
const INSTALLER_BATCH = 800;
const INSTALLER_LOCK = '.installer-lock';
const INSTALLER_EXTENSIONS = ['zip', 'sodium', 'pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'dom', 'xml', 'ctype', 'json', 'tokenizer'];

/** The texts in Hungarian; the key is the English text. */
const INSTALLER_HUNGARIAN = [
    'A file is missing, or it is not what the package holds: %s. Unpack the zip again.' => 'Egy fájl hiányzik, vagy nem az, ami a csomagban van: %s. Csomagold ki újra a zipet.',
    'This cannot be moved out of the web root: %s. Check the permissions, or choose layout B.' => 'Ezt nem lehet kiköltöztetni a nyilvános mappából: %s. Ellenőrizd a jogosultságokat, vagy válaszd a B elrendezést.',
    'This cannot be moved into the web root: %s. Remove what is there with this name, and reload the page.' => 'Ezt nem lehet a nyilvános mappába tenni: %s. Töröld, ami ezen a néven ott van, és töltsd újra az oldalt.',
    'The application moves into a <code>cms</code> folder next to <code>%s</code>, where it cannot be reached from outside. Only the public files stay here.' => 'Az alkalmazás a <code>%s</code> melletti <code>cms</code> mappába költözik, ahol kívülről nem érhető el. Ide csak a nyilvános fájlok maradnak.',
    'Everything stays in this folder; <code>.htaccess</code> closes off the internal files.' => 'Minden ebben a mappában marad; a belső fájlokat a <code>.htaccess</code> zárja el.',
    'The files were not checked yet. Reload the page and start again.' => 'A fájlok ellenőrzése még nem futott le. Töltsd újra az oldalt, és kezdd elölről.',
    'The package was unpacked over another site. Remove the files of the package, and unpack it into an empty folder or a subdomain.' => 'A csomag egy másik oldal fölé lett kicsomagolva. Töröld a csomag fájljait, és csomagold ki egy üres mappába vagy aldomainre.',
    'Check the files and continue' => 'Fájlok ellenőrzése és tovább',
    'Checking the files…' => 'Fájlok ellenőrzése…',
    'Then the browser goes on to the settings (database, site, your own account). You find the installation code in the file manager, in the file <code>storage/app/private/install-code.txt</code> (with layout A in the <code>cms</code> folder). The installer deletes itself at the end.' => 'Utána a böngésző a beállításokhoz lép tovább (adatbázis, oldal, saját fiók). A telepítőkódot a fájlkezelőben találod, a <code>storage/app/private/install-code.txt</code> fájlban (A elrendezésnél a <code>cms</code> mappában). A telepítő a végén törli magát.',
    'Checked: ' => 'Ellenőrizve: ',
    'Arranging the folders…' => 'Mappák elrendezése…',
    'The PHP version is %s, at least %s is needed. Change it in cPanel, in the MultiPHP Manager (or Select PHP Version) menu.' => 'A PHP verziója %s, legalább %s kell. A cPanelben a MultiPHP Manager (vagy Select PHP Version) menüben válts.',
    'The PHP extension %s is missing. Turn it on in the PHP settings of cPanel (Select PHP Version → Extensions).' => 'Hiányzik a(z) %s PHP-bővítmény. A cPanel PHP-beállításainál (Select PHP Version → Extensions) kapcsold be.',
    'The gd or the imagick PHP extension is needed for handling images.' => 'A képek kezeléséhez a gd vagy az imagick PHP-bővítmény kell.',
    'This folder is not writable. Check its permissions (755).' => 'Ebbe a mappába nem lehet írni. Nézd meg a jogosultságait (755).',
    'The zip cannot be opened. Upload it again.' => 'A zip nem nyitható meg. Töltsd fel újra.',
    'This is not a release package of the system.' => 'Ez nem a rendszer kiadási csomagja.',
    'The signature of the package is not valid: it is not a release of PixelDesigns, or it is damaged. Do not install it.' => 'A csomag aláírása nem érvényes: nem a PixelDesigns kiadása, vagy megsérült. Ne telepítsd.',
    'The package contains a wrong file name. Do not install it.' => 'A csomag hibás fájlnevet tartalmaz. Ne telepítsd.',
    'The zip cannot be opened.' => 'A zip nem nyitható meg.',
    'There is no zip.' => 'Nincs zip.',
    'The installation was started by another browser, or it has expired. Reload the page.' => 'A telepítést egy másik böngésző indította, vagy lejárt. Töltsd újra az oldalt.',
    'Damaged or unknown file in the package: %s. Upload the zip again.' => 'Sérült vagy idegen fájl a csomagban: %s. Töltsd fel újra a zipet.',
    'The folder cannot be created: %s' => 'Nem hozható létre a mappa: %s',
    'The file cannot be written: %s' => 'Nem írható a fájl: %s',
    'Installation' => 'Telepítés',
    'The hosting is not ready yet' => 'A tárhely még nem kész',
    'Reload the page after fixing it.' => 'Javítás után töltsd újra az oldalt.',
    'There is already a site in this folder' => 'Ebben a mappában már van egy oldal',
    'These files are already here: %s.' => 'Ezek a fájlok már itt vannak: %s.',
    'The installer stops here so that nothing gets overwritten. Upload it again into an empty folder (cPanel\'s default <code>index.html</code> and <code>cgi-bin</code> may stay).' => 'Hogy semmi ne íródjon felül, a telepítő itt megáll. Üres mappába (a cPanel alap <code>index.html</code>-je és a <code>cgi-bin</code> maradhat) töltsd fel újra.',
    'There is nothing to install' => 'Nincs mit telepíteni',
    'Upload the release package (<code>straqe-…zip</code>) here, next to <code>installer.php</code>, and reload the page.' => 'Töltsd fel ide, az <code>installer.php</code> mellé a kiadási csomagot (<code>straqe-…zip</code>), és töltsd újra az oldalt.',
    'The package cannot be installed' => 'A csomag nem telepíthető',
    'The installation is already running' => 'A telepítés már fut',
    'It was started in another browser. If that was interrupted, you can restart it from here in ten minutes.' => 'Egy másik böngészőben elindították. Ha az megszakadt, tíz perc múlva innen újraindítható.',
    'Layout A (recommended)' => 'A elrendezés (ajánlott)',
    'The application goes into a <code>cms</code> folder next to <code>%s</code>, where it cannot be reached from outside. Only the public files come here.' => 'Az alkalmazás a(z) <code>%s</code> mellé, egy <code>cms</code> mappába kerül, kívülről nem érhető el. Ide csak a nyilvános fájlok jönnek.',
    'Layout B' => 'B elrendezés',
    'Everything goes into this folder; <code>.htaccess</code> closes off the internal files.' => 'Minden ebbe a mappába kerül; a <code>.htaccess</code> zárja el a belső fájlokat.',
    '(For layout A the parent folder is not writable, or there is already a <code>cms</code> folder in it.)' => '(Az A elrendezéshez a szülőmappába nem lehet írni, vagy már van ott egy <code>cms</code> mappa.)',
    'The hosting is fine, and the signature of the package (%s) is valid.' => 'A tárhely rendben, a csomag (%s) aláírása érvényes.',
    'Unpack' => 'Kicsomagolás',
    'Unpacking…' => 'Kicsomagolás…',
    'Then the browser goes on to the settings (database, site, your own account). You find the installation code in the file manager, in the file <code>storage/app/private/install-code.txt</code>. This file and the zip delete themselves at the end.' => 'Utána a böngésző a beállításokhoz lép (adatbázis, webhely, saját fiók). A telepítőkódot a fájlkezelőben a <code>storage/app/private/install-code.txt</code> fájlban találod. Ez a fájl és a zip a végén magától törlődik.',
    'Unpacked: ' => 'Kicsomagolás: ',
    'Done, the settings come next…' => 'Kész, a beállítások következnek…',
    'The connection was lost. Reload the page and start again.' => 'A kapcsolat megszakadt. Töltsd újra az oldalt, és indítsd újra.',
];

/** The first of the two languages the browser asks for; English for every other one. */
function installer_is_hungarian(): bool
{
    return preg_match('/(?:^|,)\s*(hu|en)\b/i', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), $match) === 1 && strtolower($match[1]) === 'hu';
}

/** @param string|int ...$values */
function installer_t(string $text, ...$values): string
{
    $line = installer_is_hungarian() ? (INSTALLER_HUNGARIAN[$text] ?? $text) : $text;

    return $values === [] ? $line : vsprintf($line, $values);
}

/** @return list<string> what is missing on this server */
function installer_problems(string $dir): array
{
    $problems = [];

    if (version_compare(PHP_VERSION, INSTALLER_MIN_PHP, '<')) {
        $problems[] = installer_t('The PHP version is %s, at least %s is needed. Change it in cPanel, in the MultiPHP Manager (or Select PHP Version) menu.', PHP_VERSION, INSTALLER_MIN_PHP);
    }

    foreach (INSTALLER_EXTENSIONS as $extension) {
        if (! extension_loaded($extension)) {
            $problems[] = installer_t('The PHP extension %s is missing. Turn it on in the PHP settings of cPanel (Select PHP Version → Extensions).', $extension);
        }
    }

    if (! extension_loaded('gd') && ! extension_loaded('imagick')) {
        $problems[] = installer_t('The gd or the imagick PHP extension is needed for handling images.');
    }

    if (! is_writable($dir)) {
        $problems[] = installer_t('This folder is not writable. Check its permissions (755).');
    }

    return $problems;
}

/** The newest release zip next to this file, or null. */
function installer_zip(string $dir): ?string
{
    $found = null;
    $version = '0';

    foreach (glob($dir.'/straqe-*.zip') ?: [] as $file) {
        if (preg_match('/straqe-(\d+\.\d+\.\d+)\.zip$/', $file, $match) === 1 && version_compare($match[1], $version, '>')) {
            $found = $file;
            $version = $match[1];
        }
    }

    return $found;
}

/** Inside the folder, and nothing that belongs to the site (like UpdatePackage::isSafe). */
function installer_is_safe(string $path): bool
{
    return preg_match('#(^|/)\.\.?(/|$)|^/|//|\\\\|[\x00-\x1f:]#', $path) !== 1
        && preg_match('#^(site|\.env)(/|$)#', $path) !== 1;
}

/**
 * The signed list of the files of the zip.
 *
 * @return array{version: string, files: array<string, string>}|string the manifest, or what is wrong
 */
function installer_manifest(string $zipFile, string $publicKey = INSTALLER_PUBLIC_KEY)
{
    $zip = new ZipArchive;

    if ($zip->open($zipFile) !== true) {
        return installer_t('The zip cannot be opened. Upload it again.');
    }

    $json = $zip->getFromName('manifest.json');
    $signature = $zip->getFromName('manifest.sig');
    $zip->close();

    if ($json === false || $signature === false) {
        return installer_t('This is not a release package of the system.');
    }

    return installer_signed_list($json, $signature, $publicKey);
}

/**
 * The list of files, when its signature is that of the releases.
 *
 * @return array{version: string, files: array<string, string>}|string the manifest, or what is wrong
 */
function installer_signed_list(string $json, string $signature, string $publicKey = INSTALLER_PUBLIC_KEY)
{
    try {
        $valid = sodium_crypto_sign_verify_detached(
            sodium_base642bin(trim($signature), SODIUM_BASE64_VARIANT_ORIGINAL),
            $json,
            sodium_base642bin($publicKey, SODIUM_BASE64_VARIANT_ORIGINAL)
        );
    } catch (Throwable $error) {
        $valid = false;
    }

    $manifest = $valid ? json_decode($json, true) : null;

    if (! is_array($manifest) || ! is_string($manifest['version'] ?? null) || ! is_array($manifest['files'] ?? null) || ! isset($manifest['files']['public/index.php'])) {
        return installer_t('The signature of the package is not valid: it is not a release of PixelDesigns, or it is damaged. Do not install it.');
    }

    foreach ($manifest['files'] as $path => $hash) {
        if (! is_string($path) || ! is_string($hash) || ! installer_is_safe($path)) {
            return installer_t('The package contains a wrong file name. Do not install it.');
        }
    }

    return ['version' => $manifest['version'], 'files' => $manifest['files']];
}

/** The release was unpacked right here: its files are in place, to be checked and arranged. */
function installer_is_unpacked(string $dir): bool
{
    return is_file($dir.'/manifest.json') && is_file($dir.'/manifest.sig') && is_file($dir.'/public/index.php') && is_file($dir.'/vendor/autoload.php');
}

/**
 * Checks a piece of the unpacked files against the signed list.
 *
 * @return int|string where the next piece begins, or what is wrong
 */
function installer_verify(string $dir, array $manifest, int $from, int $count = INSTALLER_BATCH)
{
    $paths = array_keys($manifest['files']);
    $until = min(count($paths), $from + $count);

    for ($index = $from; $index < $until; $index++) {
        $path = (string) $paths[$index];
        $file = $dir.'/'.$path;
        $contents = is_file($file) ? file_get_contents($file) : false;
        $same = $contents !== false && hash_equals($manifest['files'][$path], hash('sha256', $contents));

        // The hosting writes its own lines (the PHP version) into a .htaccess: our part has to be whole.
        if (! $same && $contents !== false && basename($path) === '.htaccess' && preg_match('/# BEGIN CMS.*?# END CMS\n?/s', $contents, $block) === 1) {
            $same = hash_equals($manifest['files'][$path], hash('sha256', $block[0]));
        }

        if (! $same) {
            return installer_t('A file is missing, or it is not what the package holds: %s. Unpack the zip again.', $path);
        }
    }

    return $until;
}

/** A folder or a file to another place; copied when the two are on different disks. */
function installer_move(string $from, string $to): bool
{
    if (@rename($from, $to)) {
        return true;
    }

    if (is_dir($from)) {
        if (! is_dir($to) && ! mkdir($to, 0755, true) && ! is_dir($to)) {
            return false;
        }

        foreach (scandir($from) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && ! installer_move($from.'/'.$entry, $to.'/'.$entry)) {
                return false;
            }
        }

        return rmdir($from);
    }

    return copy($from, $to) && unlink($from);
}

/**
 * Layout A from an unpacked package: the application moves into a "cms" folder
 * beside the web root, and what was in public/ comes up into the web root.
 *
 * @return true|string true, or what is wrong
 */
function installer_arrange(string $dir, array $manifest)
{
    $app = dirname($dir).'/cms';

    if (! is_dir($app) && ! mkdir($app, 0755)) {
        return installer_t('The folder cannot be created: %s', $app);
    }

    // The two files of the signed list are not in it themselves.
    $top = ['manifest.json' => true, 'manifest.sig' => true];

    foreach (array_keys($manifest['files']) as $path) {
        $top[explode('/', (string) $path)[0]] = true;
    }

    // The lines of the hosting in the .htaccess of the package go on into the one of the web root.
    $own = is_file($dir.'/.htaccess') ? trim((string) preg_replace('/# BEGIN CMS.*?# END CMS\s*/s', '', (string) file_get_contents($dir.'/.htaccess'))) : '';

    foreach (array_keys($top) as $name) {
        // This file runs till the end; public/ comes up below; the rules of layout B are not needed.
        if ($name === 'public' || $name === '.htaccess' || $name === 'installer.php' || ! file_exists($dir.'/'.$name)) {
            continue;
        }

        if (! installer_move($dir.'/'.$name, $app.'/'.$name)) {
            return installer_t('This cannot be moved out of the web root: %s. Check the permissions, or choose layout B.', $name);
        }
    }

    @unlink($dir.'/.htaccess');

    foreach (scandir($dir.'/public') ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $from = $dir.'/public/'.$entry;
        $to = $dir.'/'.$entry;

        if ($entry === '.htaccess') {
            $rules = (string) file_get_contents($from);

            if (file_put_contents($to, $own === '' ? $rules : rtrim($rules)."\n\n".$own."\n") === false || ! unlink($from)) {
                return installer_t('The file cannot be written: %s', $to);
            }

            continue;
        }

        // A folder of the hosting with the same name (rare) is not ours to replace.
        if ((is_dir($from) && file_exists($to)) || ! installer_move($from, $to)) {
            return installer_t('This cannot be moved into the web root: %s. Remove what is there with this name, and reload the page.', $entry);
        }
    }

    @rmdir($dir.'/public');

    return true;
}

/** After an unpacked package was checked (and arranged): nothing of the installer stays. */
function installer_finish_unpacked(string $dir, string $layout): void
{
    $app = $layout === 'A' ? dirname($dir).'/cms' : $dir;

    // The signature marked a package that was not set up yet.
    @unlink($app.'/manifest.sig');
    @unlink($dir.'/'.INSTALLER_LOCK);

    foreach (glob($dir.'/straqe-*.zip') ?: [] as $zip) {
        @unlink($zip);
    }

    // The placeholder page of the hosting would be shown instead of the site.
    if ($layout === 'A' && is_file($dir.'/index.html')) {
        rename($dir.'/index.html', $dir.'/index.html.old');
    }
}

/** Where the site is on the server ("/", or "/folder/"), whichever way this file was started. */
function installer_base(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
    $folder = dirname($script);

    // Started by public/index.php: the site is one folder up.
    if (substr($script, -17) === '/public/index.php') {
        $folder = dirname($folder);
    }

    return rtrim($folder, '/').'/';
}

/** Layout A (the application beside the web root) when it can be made there. */
function installer_can_use_a(string $dir): bool
{
    $parent = dirname($dir);

    return is_writable($parent) && ! file_exists($parent.'/cms');
}

/** @return list<string> files here that mean another site lives in this folder */
function installer_other_site(string $dir): array
{
    $found = [];

    foreach (['wp-config.php', 'index.php', 'artisan', 'public', 'vendor', '.env'] as $name) {
        if (file_exists($dir.'/'.$name)) {
            $found[] = $name;
        }
    }

    return $found;
}

/** Where a file of the zip goes. */
function installer_target(string $dir, string $layout, string $path): string
{
    if ($layout === 'A') {
        return substr($path, 0, 7) === 'public/' ? $dir.'/'.substr($path, 7) : dirname($dir).'/cms/'.$path;
    }

    return $dir.'/'.$path;
}

/**
 * Unpacks a piece of the zip, every file checked against the signed list.
 *
 * @return int|string where the next piece begins, or what is wrong
 */
function installer_extract(string $zipFile, array $manifest, string $dir, string $layout, int $from, int $count = INSTALLER_BATCH)
{
    $zip = new ZipArchive;

    if ($zip->open($zipFile) !== true) {
        return installer_t('The zip cannot be opened.');
    }

    $total = $zip->numFiles;

    for ($index = $from; $index < min($total, $from + $count); $index++) {
        $name = (string) $zip->getNameIndex($index);

        // The zip holds this installer too: the one that runs does it all.
        if (substr($name, -1) === '/' || $name === 'manifest.json' || $name === 'manifest.sig' || $name === 'installer.php') {
            continue;
        }

        $hash = $manifest['files'][$name] ?? null;
        $contents = $zip->getFromIndex($index);

        // A file the signed list does not know, or not what it says: nothing more is written.
        if (! is_string($hash) || $contents === false || ! hash_equals($hash, hash('sha256', $contents))) {
            $zip->close();

            return installer_t('Damaged or unknown file in the package: %s. Upload the zip again.', $name);
        }

        // The cPanel's own lines (the PHP version) stay after ours.
        $target = installer_target($dir, $layout, $name);

        if (basename($name) === '.htaccess' && is_file($target)) {
            $own = trim((string) preg_replace('/# BEGIN CMS.*?# END CMS\s*/s', '', (string) file_get_contents($target)));
            $contents = $own === '' ? $contents : rtrim($contents)."\n\n".$own."\n";
        }

        if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
            $zip->close();

            return installer_t('The folder cannot be created: %s', dirname($target));
        }

        if (file_put_contents($target, $contents) === false) {
            $zip->close();

            return installer_t('The file cannot be written: %s', $target);
        }
    }

    $zip->close();

    return min($total, $from + $count);
}

/** The cPanel's placeholder page would be shown instead of the site. */
function installer_finish(string $dir, string $zipFile): void
{
    if (is_file($dir.'/index.html')) {
        rename($dir.'/index.html', $dir.'/index.html.old');
    }

    @unlink($zipFile);
    @unlink($dir.'/'.INSTALLER_LOCK);
}

/** @return string|null the hash of the token of the browser that runs it */
function installer_lock_owner(string $dir): ?string
{
    $file = $dir.'/'.INSTALLER_LOCK;

    // A stopped run of another browser frees it after ten minutes.
    if (! is_file($file) || filemtime($file) < time() - 600) {
        return null;
    }

    return explode("\n", trim((string) file_get_contents($file)))[0];
}

/** This browser runs it from now on: another one cannot start or meddle meanwhile. */
function installer_claim(string $dir): void
{
    $token = bin2hex(random_bytes(16));
    // Only its hash is stored: the file can be read from the web while nothing closes this folder off.
    file_put_contents($dir.'/'.INSTALLER_LOCK, hash('sha256', $token));
    setcookie('cms_installer', $token, ['expires' => time() + 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => ! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
}

function installer_is_own(?string $owner): bool
{
    return $owner !== null && hash_equals($owner, hash('sha256', (string) ($_COOKIE['cms_installer'] ?? '')));
}

/** The two layouts to choose from; A only where it can be made. */
function installer_choices(string $dir, bool $unpacked): string
{
    $canA = installer_can_use_a($dir);
    $a = $unpacked
        ? installer_t('The application moves into a <code>cms</code> folder next to <code>%s</code>, where it cannot be reached from outside. Only the public files stay here.', installer_e(basename($dir)))
        : installer_t('The application goes into a <code>cms</code> folder next to <code>%s</code>, where it cannot be reached from outside. Only the public files come here.', installer_e(basename($dir)));
    $b = $unpacked
        ? installer_t('Everything stays in this folder; <code>.htaccess</code> closes off the internal files.')
        : installer_t('Everything goes into this folder; <code>.htaccess</code> closes off the internal files.');

    return ($canA ? '<label><input type="radio" name="layout" value="A" checked> <span><strong>'.installer_t('Layout A (recommended)').'</strong><br><small>'.$a.'</small></span></label>' : '')
        .'<label><input type="radio" name="layout" value="B"'.($canA ? '' : ' checked').'> <span><strong>'.installer_t('Layout B').'</strong><br><small>'.$b.($canA ? '' : ' '.installer_t('(For layout A the parent folder is not writable, or there is already a <code>cms</code> folder in it.)')).'</small></span></label>';
}

/** The usual way: the package was unpacked here, its files are checked and arranged. */
function installer_unpacked(string $dir, array $problems): void
{
    $step = (string) ($_GET['step'] ?? '');
    $manifest = installer_signed_list((string) file_get_contents($dir.'/manifest.json'), (string) file_get_contents($dir.'/manifest.sig'));
    $owner = installer_lock_owner($dir);
    $isOwn = installer_is_own($owner);
    $lock = $dir.'/'.INSTALLER_LOCK;

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($step === 'verify' || $step === 'arrange')) {
        if (! $isOwn || is_string($manifest) || $problems !== []) {
            installer_json(['error' => is_string($manifest) ? $manifest : installer_t('The installation was started by another browser, or it has expired. Reload the page.')], 409);

            return;
        }

        touch($lock);

        if ($step === 'verify') {
            $next = installer_verify($dir, $manifest, max(0, (int) ($_POST['from'] ?? 0)));

            if (is_string($next)) {
                installer_json(['error' => $next], 422);

                return;
            }

            if ($next >= count($manifest['files'])) {
                file_put_contents($lock, $owner."\nchecked");
            }

            installer_json(['next' => $next, 'total' => count($manifest['files'])]);

            return;
        }

        // Nothing is moved before every file was checked.
        if (strpos((string) file_get_contents($lock), "\nchecked") === false) {
            installer_json(['error' => installer_t('The files were not checked yet. Reload the page and start again.')], 409);

            return;
        }

        $layout = ($_POST['layout'] ?? '') === 'A' && installer_can_use_a($dir) ? 'A' : 'B';
        $base = installer_base();
        $arranged = $layout === 'A' ? installer_arrange($dir, $manifest) : true;

        if (is_string($arranged)) {
            installer_json(['error' => $arranged], 422);

            return;
        }

        installer_finish_unpacked($dir, $layout);
        // Last of all: this file. The web installer takes over.
        @unlink(__FILE__);
        installer_json(['done' => true, 'next' => $base.'install']);

        return;
    }

    if ($problems !== []) {
        installer_page('<h1>'.installer_t('The hosting is not ready yet').'</h1><ul class="bad"><li>'.implode('</li><li>', array_map('installer_e', $problems)).'</li></ul><p>'.installer_t('Reload the page after fixing it.').'</p>');

        return;
    }

    if (is_string($manifest)) {
        installer_page('<h1>'.installer_t('The package cannot be installed').'</h1><p class="bad">'.installer_e($manifest).'</p>');

        return;
    }

    if (is_file($dir.'/wp-config.php')) {
        installer_page('<h1>'.installer_t('There is already a site in this folder').'</h1><p class="bad">'.installer_t('These files are already here: %s.', 'wp-config.php').'</p><p>'.installer_t('The package was unpacked over another site. Remove the files of the package, and unpack it into an empty folder or a subdomain.').'</p>');

        return;
    }

    if ($owner !== null && ! $isOwn) {
        installer_page('<h1>'.installer_t('The installation is already running').'</h1><p>'.installer_t('It was started in another browser. If that was interrupted, you can restart it from here in ten minutes.').'</p>');

        return;
    }

    if ($owner === null) {
        installer_claim($dir);
    }

    $js = function (string $text): string {
        return (string) json_encode($text, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    };

    installer_page('<h1>'.installer_t('Installation').'</h1><p class="ok">'.installer_t('The hosting is fine, and the signature of the package (%s) is valid.', installer_e($manifest['version'])).'</p>'
        .'<form id="f">'.installer_choices($dir, true).'<p><button type="submit">'.installer_t('Check the files and continue').'</button></p></form>'
        .'<div id="p" hidden><progress id="bar" value="0" max="1"></progress><p id="t" role="status">'.installer_t('Checking the files…').'</p></div><p id="e" class="bad" role="alert"></p>'
        .'<p><small>'.installer_t('Then the browser goes on to the settings (database, site, your own account). You find the installation code in the file manager, in the file <code>storage/app/private/install-code.txt</code> (with layout A in the <code>cms</code> folder). The installer deletes itself at the end.').'</small></p>'
        .'<script>document.getElementById("f").addEventListener("submit",function(ev){ev.preventDefault();var layout=new FormData(this).get("layout");this.hidden=true;document.getElementById("p").hidden=false;'
        .'var say=function(t){document.getElementById("t").textContent=t},fail=function(t){document.getElementById("e").textContent=t},lost=function(){fail('.$js(installer_t('The connection was lost. Reload the page and start again.')).')};'
        .'var send=function(step,fields){var body=new FormData();for(var k in fields){body.append(k,fields[k])}return fetch("?step="+step,{method:"POST",body:body,credentials:"same-origin"}).then(function(r){return r.json()})};'
        .'(function check(from){send("verify",{from:from}).then(function(d){if(d.error){fail(d.error);return}var bar=document.getElementById("bar");bar.max=d.total;bar.value=d.next;say('.$js(installer_t('Checked: ')).'+d.next+" / "+d.total);'
        .'if(d.next<d.total){check(d.next);return}say('.$js(installer_t('Arranging the folders…')).');send("arrange",{layout:layout}).then(function(a){if(a.error){fail(a.error);return}say('.$js(installer_t('Done, the settings come next…')).');location.href=a.next}).catch(lost)}).catch(lost)})(0)})</script>');
}

function installer_e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function installer_page(string $body): void
{
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="'.(installer_is_hungarian() ? 'hu' : 'en').'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><link rel="icon" href="data:image/svg+xml,%3Csvg%20xmlns=%22http://www.w3.org/2000/svg%22%20viewBox=%22-24%20-54.876%20355.564%20355.564%22%3E%3Cstyle%3Epath%7Bfill:%23171717%7D%40media(prefers-color-scheme:dark)%7Bpath%7Bfill:%23fafafa%7D%7D%3C/style%3E%3Cpath%20transform=%22translate(-102%20-185)%22%20d=%22M410.491,306.373L410.491,357.983C410.491,377.358%20402.794,395.939%20389.094,409.639C375.394,423.34%20356.812,431.036%20337.437,431.036C246.553,431.036%20103.192,431.036%20103.192,431.036L102.926,378.03L333.424,280.738L410.491,306.373Z%22/%3E%3Cpath%20transform=%22matrix(-1%200%200%20-1%20411.4173%20431.2603)%22%20d=%22M410.491,306.373L410.491,357.983C410.491,377.358%20402.794,395.939%20389.094,409.639C375.394,423.34%20356.812,431.036%20337.437,431.036C246.553,431.036%20103.192,431.036%20103.192,431.036L102.926,378.03L333.424,280.738L410.491,306.373Z%22/%3E%3C/svg%3E"><title>'.installer_t('Installation').'</title>'
        .'<style>body{margin:0;font:16px/1.5 system-ui,sans-serif;background:#f6f6f6;color:#1f1f1f}main{max-width:36rem;margin:3rem auto;padding:2rem;background:#fff;border-radius:.75rem;box-shadow:0 1px 3px rgb(0 0 0/.08)}h1{margin:0 0 1rem;font-size:1.5rem}.bad{color:#b42318}.ok{color:#067647}label{display:flex;gap:.5rem;align-items:flex-start;margin:.5rem 0}button{padding:.625rem 1.25rem;border:0;border-radius:.375rem;background:#1f1f1f;color:#fff;font:inherit;cursor:pointer}button[disabled]{opacity:.5}progress{width:100%;height:1rem}small{color:#666}</style>'
        .'</head><body><main>'.$body.'</main></body></html>';
}

function installer_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
}

function installer_main(): void
{
    $dir = __DIR__;
    $problems = installer_problems($dir);

    if (installer_is_unpacked($dir)) {
        installer_unpacked($dir, $problems);

        return;
    }

    $zipFile = installer_zip($dir);
    $step = (string) ($_GET['step'] ?? '');

    if ($step === 'extract' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $owner = installer_lock_owner($dir);
        $manifest = $zipFile === null ? installer_t('There is no zip.') : installer_manifest($zipFile);
        $layout = ($_POST['layout'] ?? '') === 'A' ? 'A' : 'B';

        if (! installer_is_own($owner) || is_string($manifest) || $problems !== []) {
            installer_json(['error' => is_string($manifest) ? $manifest : installer_t('The installation was started by another browser, or it has expired. Reload the page.')], 409);

            return;
        }

        touch($dir.'/'.INSTALLER_LOCK);
        $next = installer_extract((string) $zipFile, $manifest, $dir, $layout, max(0, (int) ($_POST['from'] ?? 0)));

        if (is_string($next)) {
            installer_json(['error' => $next], 422);

            return;
        }

        $zip = new ZipArchive;
        $zip->open((string) $zipFile);
        $total = $zip->numFiles;
        $zip->close();

        if ($next >= $total) {
            installer_finish($dir, (string) $zipFile);
            // Last of all: this file. The web installer takes over.
            @unlink(__FILE__);
        }

        installer_json(['next' => $next, 'total' => $total]);

        return;
    }

    if ($problems !== []) {
        installer_page('<h1>'.installer_t('The hosting is not ready yet').'</h1><ul class="bad"><li>'.implode('</li><li>', array_map('installer_e', $problems)).'</li></ul><p>'.installer_t('Reload the page after fixing it.').'</p>');

        return;
    }

    // This browser runs it: another one cannot start or meddle meanwhile.
    $owner = installer_lock_owner($dir);
    $isOwn = installer_is_own($owner);
    // What a stopped run of this browser left is no other site.
    $other = $isOwn ? [] : installer_other_site($dir);

    if ($other !== []) {
        installer_page('<h1>'.installer_t('There is already a site in this folder').'</h1><p class="bad">'.installer_t('These files are already here: %s.', installer_e(implode(', ', $other))).'</p><p>'.installer_t('The installer stops here so that nothing gets overwritten. Upload it again into an empty folder (cPanel\'s default <code>index.html</code> and <code>cgi-bin</code> may stay).').'</p>');

        return;
    }

    if ($zipFile === null) {
        installer_page('<h1>'.installer_t('There is nothing to install').'</h1><p>'.installer_t('Upload the release package (<code>straqe-…zip</code>) here, next to <code>installer.php</code>, and reload the page.').'</p>');

        return;
    }

    $manifest = installer_manifest($zipFile);

    if (is_string($manifest)) {
        installer_page('<h1>'.installer_t('The package cannot be installed').'</h1><p class="bad">'.installer_e($manifest).'</p>');

        return;
    }

    if ($owner !== null && ! $isOwn) {
        installer_page('<h1>'.installer_t('The installation is already running').'</h1><p>'.installer_t('It was started in another browser. If that was interrupted, you can restart it from here in ten minutes.').'</p>');

        return;
    }

    if ($owner === null) {
        installer_claim($dir);
    }

    $choices = installer_choices($dir, false);

    installer_page('<h1>'.installer_t('Installation').'</h1><p class="ok">'.installer_t('The hosting is fine, and the signature of the package (%s) is valid.', installer_e($manifest['version'])).'</p>'
        .'<form id="f">'.$choices.'<p><button type="submit">'.installer_t('Unpack').'</button></p></form>'
        .'<div id="p" hidden><progress id="bar" value="0" max="1"></progress><p id="t" role="status">'.installer_t('Unpacking…').'</p></div><p id="e" class="bad" role="alert"></p>'
        .'<p><small>'.installer_t('Then the browser goes on to the settings (database, site, your own account). You find the installation code in the file manager, in the file <code>storage/app/private/install-code.txt</code>. This file and the zip delete themselves at the end.').'</small></p>'
        .'<script>document.getElementById("f").addEventListener("submit",function(ev){ev.preventDefault();var layout=new FormData(this).get("layout");this.hidden=true;document.getElementById("p").hidden=false;'
        .'(function step(from){var body=new FormData();body.append("layout",layout);body.append("from",from);fetch("?step=extract",{method:"POST",body:body,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(d){'
        .'if(d.error){document.getElementById("e").textContent=d.error;return}var bar=document.getElementById("bar");bar.max=d.total;bar.value=d.next;document.getElementById("t").textContent='.json_encode(installer_t('Unpacked: '), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG).'+d.next+" / "+d.total;'
        .'if(d.next<d.total){step(d.next)}else{document.getElementById("t").textContent='.json_encode(installer_t('Done, the settings come next…'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG).';location.href="install"}}).catch(function(){document.getElementById("e").textContent='.json_encode(installer_t('The connection was lost. Reload the page and start again.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG).'})})(0)})</script>');
}

if (! defined('INSTALLER_NO_RUN')) {
    installer_main();
}
