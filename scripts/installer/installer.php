<?php

declare(strict_types=1);

/*
 * Egyfájlos telepítő (one-file installer).
 *
 * Upload this file and a release zip (cms-x.y.z.zip) into the web root, then
 * open /installer.php. It checks the server, the signature of the zip and every
 * file in it, unpacks it in pieces (layout A or B, docs/INSTALLATION.md), and
 * hands over to the web installer at /install. Then it deletes itself and the
 * zip.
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

/** @return list<string> what is missing on this server, in Hungarian */
function installer_problems(string $dir): array
{
    $problems = [];

    if (version_compare(PHP_VERSION, INSTALLER_MIN_PHP, '<')) {
        $problems[] = 'A PHP verziója '.PHP_VERSION.', legalább '.INSTALLER_MIN_PHP.' kell. A cPanelben a MultiPHP Manager (vagy Select PHP Version) menüben válts.';
    }

    foreach (INSTALLER_EXTENSIONS as $extension) {
        if (! extension_loaded($extension)) {
            $problems[] = "Hiányzik a(z) {$extension} PHP-bővítmény. A cPanel PHP-beállításainál (Select PHP Version → Extensions) kapcsold be.";
        }
    }

    if (! extension_loaded('gd') && ! extension_loaded('imagick')) {
        $problems[] = 'A képek kezeléséhez a gd vagy az imagick PHP-bővítmény kell.';
    }

    if (! is_writable($dir)) {
        $problems[] = 'Ebbe a mappába nem lehet írni. Nézd meg a jogosultságait (755).';
    }

    return $problems;
}

/** The newest release zip next to this file, or null. */
function installer_zip(string $dir): ?string
{
    $found = null;
    $version = '0';

    foreach (glob($dir.'/cms-*.zip') ?: [] as $file) {
        if (preg_match('/cms-(\d+\.\d+\.\d+)\.zip$/', $file, $match) === 1 && version_compare($match[1], $version, '>')) {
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
        return 'A zip nem nyitható meg. Töltsd fel újra.';
    }

    $json = $zip->getFromName('manifest.json');
    $signature = $zip->getFromName('manifest.sig');
    $zip->close();

    if ($json === false || $signature === false) {
        return 'Ez nem a rendszer kiadási csomagja.';
    }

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
        return 'A csomag aláírása nem érvényes: nem a PixelDesigns kiadása, vagy megsérült. Ne telepítsd.';
    }

    foreach ($manifest['files'] as $path => $hash) {
        if (! is_string($path) || ! is_string($hash) || ! installer_is_safe($path)) {
            return 'A csomag hibás fájlnevet tartalmaz. Ne telepítsd.';
        }
    }

    return ['version' => $manifest['version'], 'files' => $manifest['files']];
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
        return 'A zip nem nyitható meg.';
    }

    $total = $zip->numFiles;

    for ($index = $from; $index < min($total, $from + $count); $index++) {
        $name = (string) $zip->getNameIndex($index);

        if (substr($name, -1) === '/' || $name === 'manifest.json' || $name === 'manifest.sig') {
            continue;
        }

        $hash = $manifest['files'][$name] ?? null;
        $contents = $zip->getFromIndex($index);

        // A file the signed list does not know, or not what it says: nothing more is written.
        if (! is_string($hash) || $contents === false || ! hash_equals($hash, hash('sha256', $contents))) {
            $zip->close();

            return "Sérült vagy idegen fájl a csomagban: {$name}. Töltsd fel újra a zipet.";
        }

        // The cPanel's own lines (the PHP version) stay after ours.
        $target = installer_target($dir, $layout, $name);

        if (basename($name) === '.htaccess' && is_file($target)) {
            $own = trim((string) preg_replace('/# BEGIN CMS.*?# END CMS\s*/s', '', (string) file_get_contents($target)));
            $contents = $own === '' ? $contents : rtrim($contents)."\n\n".$own."\n";
        }

        if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
            $zip->close();

            return 'Nem hozható létre a mappa: '.dirname($target);
        }

        if (file_put_contents($target, $contents) === false) {
            $zip->close();

            return "Nem írható a fájl: {$target}";
        }
    }

    $zip->close();

    return min($total, $from + $count);
}

/** The cPanel's placeholder page would be shown instead of the site. */
function installer_finish(string $dir, string $zipFile): void
{
    if (is_file($dir.'/index.html')) {
        rename($dir.'/index.html', $dir.'/index.html.regi');
    }

    @unlink($zipFile);
    @unlink($dir.'/'.INSTALLER_LOCK);
}

/** @return string|null the token of the browser that runs it */
function installer_lock_owner(string $dir): ?string
{
    $file = $dir.'/'.INSTALLER_LOCK;

    // A stopped run of another browser frees it after ten minutes.
    if (! is_file($file) || filemtime($file) < time() - 600) {
        return null;
    }

    return trim((string) file_get_contents($file));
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
    echo '<!DOCTYPE html><html lang="hu"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Telepítés</title>'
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
    $zipFile = installer_zip($dir);
    $step = (string) ($_GET['step'] ?? '');

    if ($step === 'extract' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $owner = installer_lock_owner($dir);
        $token = (string) ($_COOKIE['cms_installer'] ?? '');
        $manifest = $zipFile === null ? 'Nincs zip.' : installer_manifest($zipFile);
        $layout = ($_POST['layout'] ?? '') === 'A' ? 'A' : 'B';

        if ($owner === null || ! hash_equals($owner, $token) || is_string($manifest) || $problems !== []) {
            installer_json(['error' => is_string($manifest) ? $manifest : 'A telepítést egy másik böngésző indította, vagy lejárt. Töltsd újra az oldalt.'], 409);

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
        installer_page('<h1>A tárhely még nem kész</h1><ul class="bad"><li>'.implode('</li><li>', array_map('installer_e', $problems)).'</li></ul><p>Javítás után töltsd újra az oldalt.</p>');

        return;
    }

    // This browser runs it: another one cannot start or meddle meanwhile.
    $owner = installer_lock_owner($dir);
    $token = (string) ($_COOKIE['cms_installer'] ?? '');
    $isOwn = $owner !== null && hash_equals($owner, $token);
    // What a stopped run of this browser left is no other site.
    $other = $isOwn ? [] : installer_other_site($dir);

    if ($other !== []) {
        installer_page('<h1>Ebben a mappában már van egy oldal</h1><p class="bad">Ezek a fájlok már itt vannak: '.installer_e(implode(', ', $other)).'.</p><p>Hogy semmi ne íródjon felül, a telepítő itt megáll. Üres mappába (a cPanel alap <code>index.html</code>-je és a <code>cgi-bin</code> maradhat) töltsd fel újra.</p>');

        return;
    }

    if ($zipFile === null) {
        installer_page('<h1>Nincs mit telepíteni</h1><p>Töltsd fel ide, a <code>installer.php</code> mellé a kiadási csomagot (<code>cms-…zip</code>), és töltsd újra az oldalt.</p>');

        return;
    }

    $manifest = installer_manifest($zipFile);

    if (is_string($manifest)) {
        installer_page('<h1>A csomag nem telepíthető</h1><p class="bad">'.installer_e($manifest).'</p>');

        return;
    }

    if ($owner !== null && ! $isOwn) {
        installer_page('<h1>A telepítés már fut</h1><p>Egy másik böngészőben elindították. Ha az megszakadt, tíz perc múlva innen újraindítható.</p>');

        return;
    }

    if ($owner === null) {
        $token = bin2hex(random_bytes(16));
        file_put_contents($dir.'/'.INSTALLER_LOCK, $token);
        setcookie('cms_installer', $token, ['expires' => time() + 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => ! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    }

    $canA = installer_can_use_a($dir);
    $choices = ($canA ? '<label><input type="radio" name="layout" value="A" checked> <span><strong>A elrendezés (ajánlott)</strong><br><small>Az alkalmazás a <code>'.installer_e(basename($dir)).'</code> mellé, egy <code>cms</code> mappába kerül, kívülről nem érhető el. Ide csak a nyilvános fájlok jönnek.</small></span></label>' : '')
        .'<label><input type="radio" name="layout" value="B"'.($canA ? '' : ' checked').'> <span><strong>B elrendezés</strong><br><small>Minden ebbe a mappába kerül; a <code>.htaccess</code> zárja el a belső fájlokat.'.($canA ? '' : ' (Az A elrendezéshez a szülőmappába nem lehet írni, vagy már van ott egy <code>cms</code> mappa.)').'</small></span></label>';

    installer_page('<h1>Telepítés</h1><p class="ok">A tárhely rendben, a csomag ('.installer_e($manifest['version']).') aláírása érvényes.</p>'
        .'<form id="f">'.$choices.'<p><button type="submit">Kicsomagolás</button></p></form>'
        .'<div id="p" hidden><progress id="bar" value="0" max="1"></progress><p id="t" role="status">Kicsomagolás…</p></div><p id="e" class="bad" role="alert"></p>'
        .'<p><small>Utána a böngésző a beállításokhoz lép (adatbázis, webhely, saját fiók). A telepítőkódot a fájlkezelőben a <code>storage/app/private/install-code.txt</code> fájlban találod. Ez a fájl és a zip a végén magától törlődik.</small></p>'
        .'<script>document.getElementById("f").addEventListener("submit",function(ev){ev.preventDefault();var layout=new FormData(this).get("layout");this.hidden=true;document.getElementById("p").hidden=false;'
        .'(function step(from){var body=new FormData();body.append("layout",layout);body.append("from",from);fetch("?step=extract",{method:"POST",body:body,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(d){'
        .'if(d.error){document.getElementById("e").textContent=d.error;return}var bar=document.getElementById("bar");bar.max=d.total;bar.value=d.next;document.getElementById("t").textContent="Kicsomagolás: "+d.next+" / "+d.total;'
        .'if(d.next<d.total){step(d.next)}else{document.getElementById("t").textContent="Kész, a beállítások következnek…";location.href="install"}}).catch(function(){document.getElementById("e").textContent="A kapcsolat megszakadt. Töltsd újra az oldalt, és indítsd újra."})})(0)})</script>');
}

if (! defined('INSTALLER_NO_RUN')) {
    installer_main();
}
