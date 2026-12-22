<?php
/**
 * Környezet-ellenőrző a CMS-hez (cPanel tárhelyek)
 *
 * Használat:
 *   1. Írd át az ACCESS_TOKEN értékét egy hosszú, véletlen szövegre.
 *   2. Ha az adatbázist is ellenőrizni akarod, töltsd ki a DB_* konstansokat
 *      (cPanelben előtte hozz létre egy üres teszt adatbázist és felhasználót).
 *   3. Töltsd fel a tárhely gyökérkönyvtárába (pl. public_html), majd nyisd meg:
 *      https://a-te-domained.hu/environment-check.php?token=A_TE_TOKENED
 *   4. Az oldal alján lévő összefoglalót másold ki, ha segítséget kérsz.
 *   5. HASZNÁLAT UTÁN AZONNAL TÖRÖLD A FÁJLT A TÁRHELYRŐL!
 */

declare(strict_types=1);

const ACCESS_TOKEN = 'valtoztasd-meg-ezt';

const DB_HOST = 'localhost';
const DB_PORT = 3306;
const DB_NAME = '';   // üresen hagyva az adatbázis-ellenőrzés kimarad
const DB_USER = '';
const DB_PASS = '';

// ---------------------------------------------------------------------------

if (ACCESS_TOKEN === 'valtoztasd-meg-ezt') {
    http_response_code(403);
    exit('Előbb írd át az ACCESS_TOKEN értékét a fájl elején.');
}
if (! hash_equals(ACCESS_TOKEN, (string) ($_GET['token'] ?? ''))) {
    http_response_code(403);
    exit('Hozzáférés megtagadva.');
}

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

/** @var list<array{group:string,label:string,status:string,value:string,note:string}> $results */
$results = [];

function add(string $group, string $label, string $status, string $value, string $note = ''): void
{
    global $results;
    $results[] = compact('group', 'label', 'status', 'value', 'note');
}

function toBytes(string $value): int
{
    $value = trim($value);
    if ($value === '' || $value === '-1') {
        return -1;
    }
    $unit = strtolower(substr($value, -1));
    $number = (int) $value;

    return match ($unit) {
        'g' => $number * 1024 * 1024 * 1024,
        'm' => $number * 1024 * 1024,
        'k' => $number * 1024,
        default => (int) $value,
    };
}

function disabledFunctions(): array
{
    $list = (string) ini_get('disable_functions');

    return array_values(array_filter(array_map('trim', explode(',', $list))));
}

// --- PHP --------------------------------------------------------------------

$phpOk = version_compare(PHP_VERSION, '8.4.0', '>=');
$phpMin = version_compare(PHP_VERSION, '8.3.0', '>=');
add(
    'PHP',
    'PHP verzió',
    $phpOk ? 'OK' : ($phpMin ? 'FIGYELEM' : 'HIBA'),
    PHP_VERSION,
    $phpOk ? '' : 'A cél PHP 8.4 vagy újabb. cPanelben a "Select PHP Version" / "MultiPHP" menüben váltható.'
);
add('PHP', 'Futtatási mód (SAPI)', 'INFO', PHP_SAPI);
add('PHP', 'PHP bináris', 'INFO', PHP_BINARY ?: '(ismeretlen)', 'A cron parancshoz a CLI PHP útvonala kell, ez a tárhelyszolgáltatónál eltérhet.');
add('PHP', 'Webszerver', 'INFO', (string) ($_SERVER['SERVER_SOFTWARE'] ?? '(ismeretlen)'));

$required = ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'json', 'mbstring', 'openssl', 'pcre', 'pdo', 'pdo_mysql', 'session', 'tokenizer', 'xml', 'zip', 'sodium'];
foreach ($required as $ext) {
    $loaded = extension_loaded($ext);
    add('Kiterjesztések', $ext, $loaded ? 'OK' : 'HIBA', $loaded ? 'betöltve' : 'HIÁNYZIK', $loaded ? '' : 'Kötelező. cPanel PHP-kiterjesztések között bekapcsolható.');
}
$recommended = ['intl' => 'Magyar dátum- és számformázáshoz.', 'bcmath' => 'Pontos számításokhoz (később webshop).'];
foreach ($recommended as $ext => $why) {
    $loaded = extension_loaded($ext);
    add('Kiterjesztések', $ext.' (ajánlott)', $loaded ? 'OK' : 'FIGYELEM', $loaded ? 'betöltve' : 'HIÁNYZIK', $loaded ? '' : $why.' cPanelben bekapcsolható.');
}

$imagick = extension_loaded('imagick');
$gd = extension_loaded('gd');
add('Kiterjesztések', 'Képkezelés (imagick / gd)', ($imagick || $gd) ? 'OK' : 'HIBA', ($imagick ? 'imagick ' : '').($gd ? 'gd' : ''), $imagick ? '' : 'Az imagick az ajánlott (jobb minőség, AVIF). GD-vel is működik.');
if ($imagick && class_exists('Imagick')) {
    $formats = Imagick::queryFormats();
    add('Kiterjesztések', 'Imagick WebP / AVIF', 'INFO', (in_array('WEBP', $formats, true) ? 'WebP ' : '').(in_array('AVIF', $formats, true) ? 'AVIF' : ''));
}
if ($gd && function_exists('gd_info')) {
    $info = gd_info();
    add('Kiterjesztések', 'GD WebP / AVIF', 'INFO', (! empty($info['WebP Support']) ? 'WebP ' : '').(! empty($info['AVIF Support']) ? 'AVIF' : ''));
}

$opcache = function_exists('opcache_get_status') && ini_get('opcache.enable');
add('Kiterjesztések', 'OPcache', $opcache ? 'OK' : 'FIGYELEM', $opcache ? 'bekapcsolva' : 'kikapcsolva', $opcache ? '' : 'Erősen ajánlott a sebesség miatt.');

// --- Beállítások ------------------------------------------------------------

$memory = toBytes((string) ini_get('memory_limit'));
$memoryStatus = $memory === -1 || $memory >= 256 * 1024 * 1024 ? 'OK' : ($memory >= 128 * 1024 * 1024 ? 'FIGYELEM' : 'HIBA');
add('Beállítások', 'memory_limit', $memoryStatus, (string) ini_get('memory_limit'), 'Cél: legalább 256M.');

$maxExec = (int) ini_get('max_execution_time');
add('Beállítások', 'max_execution_time', ($maxExec === 0 || $maxExec >= 60) ? 'OK' : 'FIGYELEM', (string) $maxExec, 'Cél: legalább 60 másodperc.');

$upload = toBytes((string) ini_get('upload_max_filesize'));
$post = toBytes((string) ini_get('post_max_size'));
add('Beállítások', 'upload_max_filesize', $upload >= 32 * 1024 * 1024 ? 'OK' : 'FIGYELEM', (string) ini_get('upload_max_filesize'), 'A CMS darabolt feltöltést használ, de 32M felett kényelmesebb.');
add('Beállítások', 'post_max_size', ($post === -1 || $post >= $upload) ? 'OK' : 'FIGYELEM', (string) ini_get('post_max_size'), 'Legyen legalább akkora, mint az upload_max_filesize.');
add('Beállítások', 'max_input_vars', (int) ini_get('max_input_vars') >= 3000 ? 'OK' : 'FIGYELEM', (string) ini_get('max_input_vars'), 'Cél: legalább 3000.');
add('Beállítások', 'date.timezone', 'INFO', (string) (ini_get('date.timezone') ?: '(nincs beállítva)'));
add('Beállítások', 'allow_url_fopen', 'INFO', ini_get('allow_url_fopen') ? 'be' : 'ki');
add('Beállítások', 'open_basedir', 'INFO', (string) (ini_get('open_basedir') ?: '(nincs korlát)'));

$disabled = disabledFunctions();
add('Beállítások', 'Letiltott függvények', 'INFO', $disabled ? implode(', ', $disabled) : '(nincs)');
foreach (['symlink', 'proc_open', 'exec', 'putenv', 'set_time_limit', 'ignore_user_abort', 'flock', 'fsockopen'] as $fn) {
    $available = function_exists($fn) && ! in_array($fn, $disabled, true);
    add('Függvények', $fn, $available ? 'OK' : 'INFO', $available ? 'elérhető' : 'TILTVA', $available ? '' : 'A CMS nem támaszkodhat rá – ezt a Claude Code-nak tudnia kell.');
}

// --- Fájlrendszer -----------------------------------------------------------

$here = __DIR__;
$docRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
add('Fájlrendszer', 'Szkript könyvtára', 'INFO', $here);
add('Fájlrendszer', 'Document root', 'INFO', $docRoot ?: '(ismeretlen)');
add('Fájlrendszer', 'Document root írható', is_writable($here) ? 'OK' : 'HIBA', is_writable($here) ? 'igen' : 'nem');

$parent = dirname($docRoot ?: $here);
$parentWritable = is_writable($parent);
add(
    'Fájlrendszer',
    'Szülőkönyvtár írható ('.$parent.')',
    $parentWritable ? 'OK' : 'FIGYELEM',
    $parentWritable ? 'igen' : 'nem',
    $parentWritable ? 'Az alkalmazás a nyilvános mappán KÍVÜL helyezhető el (ajánlott, "A" elrendezés).' : 'Csak a nyilvános mappán belüli "B" elrendezés lehetséges.'
);

$symlinkWorks = false;
if (function_exists('symlink') && ! in_array('symlink', $disabled, true)) {
    $target = $here.'/.envcheck_target_'.bin2hex(random_bytes(4));
    $link = $here.'/.envcheck_link_'.bin2hex(random_bytes(4));
    if (@mkdir($target) && @symlink($target, $link)) {
        $symlinkWorks = is_link($link);
    }
    @unlink($link);
    @rmdir($target);
}
add('Fájlrendszer', 'Symlink létrehozása', $symlinkWorks ? 'OK' : 'INFO', $symlinkWorks ? 'működik' : 'nem működik', $symlinkWorks ? '' : 'Rendben van: a CMS úgy készül, hogy ne igényeljen symlinket.');

$tmp = sys_get_temp_dir();
add('Fájlrendszer', 'Ideiglenes könyvtár', is_writable($tmp) ? 'OK' : 'FIGYELEM', $tmp);

$free = function_exists('disk_free_space') ? @disk_free_space($here) : false;
add('Fájlrendszer', 'Szabad hely (ha lekérdezhető)', 'INFO', $free !== false ? round($free / 1024 / 1024 / 1024, 2).' GB' : '(nem lekérdezhető)');

// --- Hálózat ----------------------------------------------------------------

$https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
add('Hálózat', 'HTTPS kapcsolat', $https ? 'OK' : 'FIGYELEM', $https ? 'igen' : 'nem', $https ? '' : 'Az élesítéshez SSL kell (Let\'s Encrypt cPanelben).');

if (function_exists('curl_init')) {
    $ch = curl_init('https://repo.packagist.org/packages.json');
    curl_setopt_array($ch, [
        CURLOPT_NOBODY => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $ok = curl_exec($ch) !== false;
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    add('Hálózat', 'Kimenő HTTPS kérés', ($ok && $code > 0 && $code < 500) ? 'OK' : 'FIGYELEM', $ok ? 'HTTP '.$code : 'sikertelen', 'A későbbi frissítésekhez és integrációkhoz (Billingo, Barion) kell.');
}

// --- Adatbázis --------------------------------------------------------------

if (DB_NAME !== '') {
    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME),
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
        );
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $isMaria = stripos($version, 'mariadb') !== false;
        preg_match('/^(\d+\.\d+(\.\d+)?)/', $version, $m);
        $numeric = $m[1] ?? '0';
        $dbOk = $isMaria && version_compare($numeric, '10.11', '>=');
        add('Adatbázis', 'Szerver verzió', $dbOk ? 'OK' : 'FIGYELEM', $version, $dbOk ? '' : 'Cél: MariaDB 11.4 (legalább 10.11).');

        $json = $pdo->query("SELECT JSON_VALUE('{\"a\":1}', '$.a')")->fetchColumn();
        add('Adatbázis', 'JSON függvények', $json === '1' ? 'OK' : 'HIBA', $json === '1' ? 'működik' : 'nem működik');

        $charset = $pdo->query("SHOW CHARACTER SET LIKE 'utf8mb4'")->fetch();
        add('Adatbázis', 'utf8mb4 karakterkészlet', $charset ? 'OK' : 'HIBA', $charset ? 'elérhető' : 'nem elérhető');

        try {
            $pdo->exec('CREATE TEMPORARY TABLE envcheck_ft (id INT PRIMARY KEY, body TEXT, FULLTEXT KEY ft_body (body)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $pdo->exec('DROP TEMPORARY TABLE envcheck_ft');
            add('Adatbázis', 'InnoDB FULLTEXT index', 'OK', 'működik');
        } catch (Throwable $e) {
            add('Adatbázis', 'InnoDB FULLTEXT index', 'FIGYELEM', 'nem tesztelhető', $e->getMessage());
        }

        $sqlMode = (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        add('Adatbázis', 'sql_mode', 'INFO', $sqlMode ?: '(üres)');
        $maxPacket = (int) $pdo->query('SELECT @@max_allowed_packet')->fetchColumn();
        add('Adatbázis', 'max_allowed_packet', $maxPacket >= 16 * 1024 * 1024 ? 'OK' : 'FIGYELEM', round($maxPacket / 1024 / 1024, 1).' MB', 'Cél: legalább 16 MB.');
    } catch (Throwable $e) {
        add('Adatbázis', 'Kapcsolódás', 'HIBA', 'sikertelen', $e->getMessage());
    }
} else {
    add('Adatbázis', 'Ellenőrzés', 'INFO', 'kihagyva', 'A DB_* konstansok kitöltésével bekapcsolható.');
}

// --- Kézi ellenőrzések ------------------------------------------------------

$manual = [
    'Cron: cPanel → Cron Jobs. Beállítható-e percenkénti futás (* * * * *)? Ha nem, mi a legkisebb gyakoriság?',
    'SSH: van-e SSH hozzáférés ennél a csomagnál? (A CMS SSH nélkül is működni fog, csak az infó kell.)',
    'Document root: a fődomain gyökérkönyvtára átállítható-e (pl. public_html/public), vagy csak aldomain/addon domain esetén?',
    'PHP verzióválasztó: melyik a legújabb választható PHP verzió?',
];

// --- Kimenet ----------------------------------------------------------------

$counts = ['OK' => 0, 'FIGYELEM' => 0, 'HIBA' => 0, 'INFO' => 0];
foreach ($results as $r) {
    $counts[$r['status']]++;
}

$summary = "KÖRNYEZET-ELLENŐRZÉS ÖSSZEFOGLALÓ\n";
$summary .= 'Domain: '.($_SERVER['HTTP_HOST'] ?? '?')."\n";
$summary .= 'Időpont: '.date('Y-m-d H:i:s')."\n";
$summary .= sprintf("OK: %d | FIGYELEM: %d | HIBA: %d | INFO: %d\n\n", $counts['OK'], $counts['FIGYELEM'], $counts['HIBA'], $counts['INFO']);
foreach ($results as $r) {
    $summary .= sprintf("[%s] %s / %s: %s%s\n", $r['status'], $r['group'], $r['label'], $r['value'], $r['note'] !== '' ? ' — '.$r['note'] : '');
}
$summary .= "\nKÉZI ELLENŐRZÉSEK (válaszold meg):\n";
foreach ($manual as $q) {
    $summary .= '- '.$q."\n";
}

$colors = ['OK' => '#1d7a46', 'FIGYELEM' => '#9a6200', 'HIBA' => '#b42318', 'INFO' => '#4b5563'];
$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="hu">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Környezet-ellenőrzés</title>
<style>
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;margin:2rem auto;max-width:1000px;padding:0 1rem;color:#111827;line-height:1.5}
h1{font-size:1.4rem;margin-bottom:.25rem}
.warn{background:#fef3c7;border:1px solid #f59e0b;padding:.75rem 1rem;border-radius:8px;margin:1rem 0}
table{width:100%;border-collapse:collapse;font-size:.9rem}
th,td{text-align:left;padding:.45rem .6rem;border-bottom:1px solid #e5e7eb;vertical-align:top}
th{background:#f9fafb}
.badge{display:inline-block;font-weight:600;font-size:.75rem;padding:.1rem .45rem;border-radius:4px;color:#fff}
.note{color:#4b5563;font-size:.85rem}
textarea{width:100%;height:320px;font-family:ui-monospace,Menlo,monospace;font-size:.8rem;margin-top:.5rem}
</style>
</head>
<body>
<h1>Környezet-ellenőrzés</h1>
<p><?= $h((string) ($_SERVER['HTTP_HOST'] ?? '')) ?> · OK: <?= $counts['OK'] ?> · Figyelem: <?= $counts['FIGYELEM'] ?> · Hiba: <?= $counts['HIBA'] ?></p>
<div class="warn"><strong>Fontos:</strong> az ellenőrzés után azonnal töröld ezt a fájlt a tárhelyről.</div>
<table>
<thead><tr><th>Csoport</th><th>Ellenőrzés</th><th>Állapot</th><th>Érték</th></tr></thead>
<tbody>
<?php foreach ($results as $r) { ?>
<tr>
<td><?= $h($r['group']) ?></td>
<td><?= $h($r['label']) ?><?php if ($r['note'] !== '') { ?><div class="note"><?= $h($r['note']) ?></div><?php } ?></td>
<td><span class="badge" style="background:<?= $colors[$r['status']] ?>"><?= $h($r['status']) ?></span></td>
<td><?= $h($r['value']) ?></td>
</tr>
<?php } ?>
</tbody>
</table>
<h2 style="font-size:1.1rem;margin-top:2rem">Kézi ellenőrzések</h2>
<ul>
<?php foreach ($manual as $q) { ?><li><?= $h($q) ?></li><?php } ?>
</ul>
<h2 style="font-size:1.1rem;margin-top:2rem">Összefoglaló</h2>
<p class="note">Másold ki, válaszold meg a kézi kérdéseket a végén.</p>
<textarea readonly><?= $h($summary) ?></textarea>
</body>
</html>
