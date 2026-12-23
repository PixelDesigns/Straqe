<?php
/**
 * Environment check for Straqe (cPanel hosting)
 *
 * How to use it:
 *   1. Change the value of ACCESS_TOKEN to a long, random text.
 *   2. To check the database too, fill in the DB_* constants (first create an
 *      empty test database and a user in cPanel).
 *   3. Upload it to the web root (e.g. public_html), then open:
 *      https://your-domain.com/environment-check.php?token=YOUR_TOKEN
 *   4. Copy the summary at the bottom of the page when you ask for help.
 *   5. DELETE THE FILE FROM THE SERVER RIGHT AFTER USE!
 *
 * It speaks Hungarian or English, as the browser asks for.
 */

declare(strict_types=1);

const ACCESS_TOKEN = 'change-this';

const DB_HOST = 'localhost';
const DB_PORT = 3306;
const DB_NAME = '';   // when empty, the database is not checked
const DB_USER = '';
const DB_PASS = '';

// ---------------------------------------------------------------------------

/** The texts in Hungarian; the key is the English text. */
const HUNGARIAN = [
    'PHP version' => 'PHP verzió',
    'PHP 8.4 or newer is needed. You can change it in cPanel, in the "Select PHP Version" / "MultiPHP" menu.' => 'A cél PHP 8.4 vagy újabb. cPanelben a "Select PHP Version" / "MultiPHP" menüben váltható.',
    'Running mode (SAPI)' => 'Futtatási mód (SAPI)',
    'PHP binary' => 'PHP bináris',
    '(unknown)' => '(ismeretlen)',
    'The cron command needs the path of the CLI PHP, which may differ at your provider.' => 'A cron parancshoz a CLI PHP útvonala kell, ez a tárhelyszolgáltatónál eltérhet.',
    'Web server' => 'Webszerver',
    'Extensions' => 'Kiterjesztések',
    'loaded' => 'betöltve',
    'MISSING' => 'HIÁNYZIK',
    'Required. You can turn it on among the PHP extensions in cPanel.' => 'Kötelező. cPanel PHP-kiterjesztések között bekapcsolható.',
    'Image handling (imagick / gd)' => 'Képkezelés (imagick / gd)',
    'imagick is recommended (better quality, AVIF). It works with GD too.' => 'Az imagick az ajánlott (jobb minőség, AVIF). GD-vel is működik.',
    'on' => 'bekapcsolva',
    'off' => 'kikapcsolva',
    'Strongly recommended for speed.' => 'Erősen ajánlott a sebesség miatt.',
    'Settings' => 'Beállítások',
    'Goal: at least 256M.' => 'Cél: legalább 256M.',
    'Goal: at least 60 seconds.' => 'Cél: legalább 60 másodperc.',
    'Straqe uploads in pieces, but above 32M it is more comfortable.' => 'A Straqe darabolt feltöltést használ, de 32M felett kényelmesebb.',
    'It should be at least as large as upload_max_filesize.' => 'Legyen legalább akkora, mint az upload_max_filesize.',
    'Goal: at least 3000.' => 'Cél: legalább 3000.',
    '(not set)' => '(nincs beállítva)',
    '(no limit)' => '(nincs korlát)',
    'Disabled functions' => 'Letiltott függvények',
    '(none)' => '(nincs)',
    'Functions' => 'Függvények',
    'DISABLED' => 'TILTVA',
    'Fine: Straqe does not rely on it.' => 'Rendben van: a Straqe nem támaszkodik rá.',
    'File system' => 'Fájlrendszer',
    'Folder of the script' => 'Szkript könyvtára',
    'Document root writable' => 'Document root írható',
    'yes' => 'igen',
    'no' => 'nem',
    'The application can be placed OUTSIDE the public folder (recommended, layout "A").' => 'Az alkalmazás a nyilvános mappán KÍVÜL helyezhető el (ajánlott, "A" elrendezés).',
    'Only layout "B", inside the public folder, is possible.' => 'Csak a nyilvános mappán belüli "B" elrendezés lehetséges.',
    'Creating symlinks' => 'Symlink létrehozása',
    'works' => 'működik',
    'does not work' => 'nem működik',
    'Fine: Straqe does not need symlinks.' => 'Rendben van: a Straqe úgy készül, hogy ne igényeljen symlinket.',
    'Temporary folder' => 'Ideiglenes könyvtár',
    'Free space (if available)' => 'Szabad hely (ha lekérdezhető)',
    '(not available)' => '(nem lekérdezhető)',
    'Network' => 'Hálózat',
    'HTTPS connection' => 'HTTPS kapcsolat',
    'A live site needs SSL (Let\'s Encrypt in cPanel).' => 'Az élesítéshez SSL kell (Let\'s Encrypt cPanelben).',
    'Outgoing HTTPS request' => 'Kimenő HTTPS kérés',
    'failed' => 'sikertelen',
    'Needed for the integrations (payment, invoicing, newsletter).' => 'A későbbi frissítésekhez és integrációkhoz (Billingo, Barion) kell.',
    'Database' => 'Adatbázis',
    'Server version' => 'Szerver verzió',
    'Goal: MariaDB 11.4 (at least 10.11).' => 'Cél: MariaDB 11.4 (legalább 10.11).',
    'JSON functions' => 'JSON függvények',
    'utf8mb4 character set' => 'utf8mb4 karakterkészlet',
    'not available' => 'nem elérhető',
    'available' => 'elérhető',
    'cannot be tested' => 'nem tesztelhető',
    '(empty)' => '(üres)',
    'Goal: at least 16 MB.' => 'Cél: legalább 16 MB.',
    'Connection' => 'Kapcsolódás',
    'Check' => 'Ellenőrzés',
    'skipped' => 'kihagyva',
    'Fill in the DB_* constants to turn it on.' => 'A DB_* konstansok kitöltésével bekapcsolható.',
    'Cron: cPanel → Cron Jobs. Can it run every minute (* * * * *)? If not, how often at most?' => 'Cron: cPanel → Cron Jobs. Beállítható-e percenkénti futás (* * * * *)? Ha nem, mi a legkisebb gyakoriság?',
    'SSH: does this plan have SSH access? (Straqe works without it, this is only for information.)' => 'SSH: van-e SSH hozzáférés ennél a csomagnál? (A Straqe SSH nélkül is működni fog, csak az infó kell.)',
    'Document root: can the root folder of the main domain be changed (e.g. to public_html/public), or only that of subdomains and addon domains?' => 'Document root: a fődomain gyökérkönyvtára átállítható-e (pl. public_html/public), vagy csak aldomain/addon domain esetén?',
    'PHP version selector: which is the newest PHP version you can choose?' => 'PHP verzióválasztó: melyik a legújabb választható PHP verzió?',
    'WARNING' => 'FIGYELEM',
    'ERROR' => 'HIBA',
    '%s (recommended)' => '%s (ajánlott)',
    'For formatting dates and numbers.' => 'Dátum- és számformázáshoz.',
    'For exact calculations.' => 'Pontos számításokhoz.',
    'You can turn it on in cPanel.' => 'cPanelben bekapcsolható.',
    'Parent folder writable (%s)' => 'Szülőkönyvtár írható (%s)',
    'First change the value of ACCESS_TOKEN at the beginning of the file.' => 'Előbb írd át az ACCESS_TOKEN értékét a fájl elején.',
    'Access denied.' => 'Hozzáférés megtagadva.',
    'ENVIRONMENT CHECK SUMMARY' => 'KÖRNYEZET-ELLENŐRZÉS ÖSSZEFOGLALÓ',
    'Time: ' => 'Időpont: ',
    'CHECKS BY HAND (please answer them):' => 'KÉZI ELLENŐRZÉSEK (válaszold meg):',
    'Environment check' => 'Környezet-ellenőrzés',
    'Important: delete this file from the server right after the check.' => 'Fontos: az ellenőrzés után azonnal töröld ezt a fájlt a tárhelyről.',
    'Group' => 'Csoport',
    'Status' => 'Állapot',
    'Value' => 'Érték',
    'Checks by hand' => 'Kézi ellenőrzések',
    'Summary' => 'Összefoglaló',
    'Copy it, and answer the questions at the end.' => 'Másold ki, válaszold meg a kézi kérdéseket a végén.',
];

/** The first of the two languages the browser asks for; English for every other one. */
function isHungarian(): bool
{
    return preg_match('/(?:^|,)\s*(hu|en)\b/i', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), $match) === 1 && strtolower($match[1]) === 'hu';
}

function t(string $text, string ...$values): string
{
    $line = isHungarian() ? (HUNGARIAN[$text] ?? $text) : $text;

    return $values === [] ? $line : vsprintf($line, $values);
}

if (ACCESS_TOKEN === 'change-this') {
    http_response_code(403);
    exit(t('First change the value of ACCESS_TOKEN at the beginning of the file.'));
}
if (! hash_equals(ACCESS_TOKEN, (string) ($_GET['token'] ?? ''))) {
    http_response_code(403);
    exit(t('Access denied.'));
}

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

/** @var list<array{group:string,label:string,status:string,value:string,note:string}> $results */
$results = [];

function add(string $group, string $label, string $status, string $value, string $note = ''): void
{
    global $results;
    $results[] = ['group' => t($group), 'label' => t($label), 'status' => $status, 'value' => t($value), 'note' => t($note)];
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
    'PHP version',
    $phpOk ? 'OK' : ($phpMin ? 'WARNING' : 'ERROR'),
    PHP_VERSION,
    $phpOk ? '' : 'PHP 8.4 or newer is needed. You can change it in cPanel, in the "Select PHP Version" / "MultiPHP" menu.'
);
add('PHP', 'Running mode (SAPI)', 'INFO', PHP_SAPI);
add('PHP', 'PHP binary', 'INFO', PHP_BINARY ?: '(unknown)', 'The cron command needs the path of the CLI PHP, which may differ at your provider.');
add('PHP', 'Web server', 'INFO', (string) ($_SERVER['SERVER_SOFTWARE'] ?? '(unknown)'));

$required = ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'json', 'mbstring', 'openssl', 'pcre', 'pdo', 'pdo_mysql', 'session', 'tokenizer', 'xml', 'zip', 'sodium'];
foreach ($required as $ext) {
    $loaded = extension_loaded($ext);
    add('Extensions', $ext, $loaded ? 'OK' : 'ERROR', $loaded ? 'loaded' : 'MISSING', $loaded ? '' : 'Required. You can turn it on among the PHP extensions in cPanel.');
}
$recommended = ['intl' => 'For formatting dates and numbers.', 'bcmath' => 'For exact calculations.'];
foreach ($recommended as $ext => $why) {
    $loaded = extension_loaded($ext);
    add('Extensions', t('%s (recommended)', $ext), $loaded ? 'OK' : 'WARNING', $loaded ? 'loaded' : 'MISSING', $loaded ? '' : t($why).' '.t('You can turn it on in cPanel.'));
}

$imagick = extension_loaded('imagick');
$gd = extension_loaded('gd');
add('Extensions', 'Image handling (imagick / gd)', ($imagick || $gd) ? 'OK' : 'ERROR', ($imagick ? 'imagick ' : '').($gd ? 'gd' : ''), $imagick ? '' : 'imagick is recommended (better quality, AVIF). It works with GD too.');
if ($imagick && class_exists('Imagick')) {
    $formats = Imagick::queryFormats();
    add('Extensions', 'Imagick WebP / AVIF', 'INFO', (in_array('WEBP', $formats, true) ? 'WebP ' : '').(in_array('AVIF', $formats, true) ? 'AVIF' : ''));
}
if ($gd && function_exists('gd_info')) {
    $info = gd_info();
    add('Extensions', 'GD WebP / AVIF', 'INFO', (! empty($info['WebP Support']) ? 'WebP ' : '').(! empty($info['AVIF Support']) ? 'AVIF' : ''));
}

$opcache = function_exists('opcache_get_status') && ini_get('opcache.enable');
add('Extensions', 'OPcache', $opcache ? 'OK' : 'WARNING', $opcache ? 'on' : 'off', $opcache ? '' : 'Strongly recommended for speed.');

// --- Settings ---------------------------------------------------------------

$memory = toBytes((string) ini_get('memory_limit'));
$memoryStatus = $memory === -1 || $memory >= 256 * 1024 * 1024 ? 'OK' : ($memory >= 128 * 1024 * 1024 ? 'WARNING' : 'ERROR');
add('Settings', 'memory_limit', $memoryStatus, (string) ini_get('memory_limit'), 'Goal: at least 256M.');

$maxExec = (int) ini_get('max_execution_time');
add('Settings', 'max_execution_time', ($maxExec === 0 || $maxExec >= 60) ? 'OK' : 'WARNING', (string) $maxExec, 'Goal: at least 60 seconds.');

$upload = toBytes((string) ini_get('upload_max_filesize'));
$post = toBytes((string) ini_get('post_max_size'));
add('Settings', 'upload_max_filesize', $upload >= 32 * 1024 * 1024 ? 'OK' : 'WARNING', (string) ini_get('upload_max_filesize'), 'Straqe uploads in pieces, but above 32M it is more comfortable.');
add('Settings', 'post_max_size', ($post === -1 || $post >= $upload) ? 'OK' : 'WARNING', (string) ini_get('post_max_size'), 'It should be at least as large as upload_max_filesize.');
add('Settings', 'max_input_vars', (int) ini_get('max_input_vars') >= 3000 ? 'OK' : 'WARNING', (string) ini_get('max_input_vars'), 'Goal: at least 3000.');
add('Settings', 'date.timezone', 'INFO', (string) (ini_get('date.timezone') ?: '(not set)'));
add('Settings', 'allow_url_fopen', 'INFO', ini_get('allow_url_fopen') ? 'on' : 'off');
add('Settings', 'open_basedir', 'INFO', (string) (ini_get('open_basedir') ?: '(no limit)'));

$disabled = disabledFunctions();
add('Settings', 'Disabled functions', 'INFO', $disabled ? implode(', ', $disabled) : '(none)');
foreach (['symlink', 'proc_open', 'exec', 'putenv', 'set_time_limit', 'ignore_user_abort', 'flock', 'fsockopen'] as $fn) {
    $available = function_exists($fn) && ! in_array($fn, $disabled, true);
    add('Functions', $fn, $available ? 'OK' : 'INFO', $available ? 'available' : 'DISABLED', $available ? '' : 'Fine: Straqe does not rely on it.');
}

// --- File system -----------------------------------------------------------

$here = __DIR__;
$docRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
add('File system', 'Folder of the script', 'INFO', $here);
add('File system', 'Document root', 'INFO', $docRoot ?: '(unknown)');
add('File system', 'Document root writable', is_writable($here) ? 'OK' : 'ERROR', is_writable($here) ? 'yes' : 'no');

$parent = dirname($docRoot ?: $here);
$parentWritable = is_writable($parent);
add(
    'File system',
    t('Parent folder writable (%s)', $parent),
    $parentWritable ? 'OK' : 'WARNING',
    $parentWritable ? 'yes' : 'no',
    $parentWritable ? 'The application can be placed OUTSIDE the public folder (recommended, layout "A").' : 'Only layout "B", inside the public folder, is possible.'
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
add('File system', 'Creating symlinks', $symlinkWorks ? 'OK' : 'INFO', $symlinkWorks ? 'works' : 'does not work', $symlinkWorks ? '' : 'Fine: Straqe does not need symlinks.');

$tmp = sys_get_temp_dir();
add('File system', 'Temporary folder', is_writable($tmp) ? 'OK' : 'WARNING', $tmp);

$free = function_exists('disk_free_space') ? @disk_free_space($here) : false;
add('File system', 'Free space (if available)', 'INFO', $free !== false ? round($free / 1024 / 1024 / 1024, 2).' GB' : '(not available)');

// --- Network ----------------------------------------------------------------

$https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
add('Network', 'HTTPS connection', $https ? 'OK' : 'WARNING', $https ? 'yes' : 'no', $https ? '' : 'A live site needs SSL (Let\'s Encrypt in cPanel).');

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
    add('Network', 'Outgoing HTTPS request', ($ok && $code > 0 && $code < 500) ? 'OK' : 'WARNING', $ok ? 'HTTP '.$code : 'failed', 'Needed for the integrations (payment, invoicing, newsletter).');
}

// --- Database ---------------------------------------------------------------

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
        add('Database', 'Server version', $dbOk ? 'OK' : 'WARNING', $version, $dbOk ? '' : 'Goal: MariaDB 11.4 (at least 10.11).');

        $json = $pdo->query("SELECT JSON_VALUE('{\"a\":1}', '$.a')")->fetchColumn();
        add('Database', 'JSON functions', $json === '1' ? 'OK' : 'ERROR', $json === '1' ? 'works' : 'does not work');

        $charset = $pdo->query("SHOW CHARACTER SET LIKE 'utf8mb4'")->fetch();
        add('Database', 'utf8mb4 character set', $charset ? 'OK' : 'ERROR', $charset ? 'available' : 'not available');

        try {
            $pdo->exec('CREATE TEMPORARY TABLE envcheck_ft (id INT PRIMARY KEY, body TEXT, FULLTEXT KEY ft_body (body)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $pdo->exec('DROP TEMPORARY TABLE envcheck_ft');
            add('Database', 'InnoDB FULLTEXT index', 'OK', 'works');
        } catch (Throwable $e) {
            add('Database', 'InnoDB FULLTEXT index', 'WARNING', 'cannot be tested', $e->getMessage());
        }

        $sqlMode = (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        add('Database', 'sql_mode', 'INFO', $sqlMode ?: '(empty)');
        $maxPacket = (int) $pdo->query('SELECT @@max_allowed_packet')->fetchColumn();
        add('Database', 'max_allowed_packet', $maxPacket >= 16 * 1024 * 1024 ? 'OK' : 'WARNING', round($maxPacket / 1024 / 1024, 1).' MB', 'Goal: at least 16 MB.');
    } catch (Throwable $e) {
        add('Database', 'Connection', 'ERROR', 'failed', $e->getMessage());
    }
} else {
    add('Database', 'Check', 'INFO', 'skipped', 'Fill in the DB_* constants to turn it on.');
}

// --- Checks by hand ---------------------------------------------------------

$manual = [
    'Cron: cPanel → Cron Jobs. Can it run every minute (* * * * *)? If not, how often at most?',
    'SSH: does this plan have SSH access? (Straqe works without it, this is only for information.)',
    'Document root: can the root folder of the main domain be changed (e.g. to public_html/public), or only that of subdomains and addon domains?',
    'PHP version selector: which is the newest PHP version you can choose?',
];

// --- Output -----------------------------------------------------------------

$counts = ['OK' => 0, 'WARNING' => 0, 'ERROR' => 0, 'INFO' => 0];
foreach ($results as $r) {
    $counts[$r['status']]++;
}

$summary = t('ENVIRONMENT CHECK SUMMARY')."\n";
$summary .= 'Domain: '.($_SERVER['HTTP_HOST'] ?? '?')."\n";
$summary .= t('Time: ').date('Y-m-d H:i:s')."\n";
$summary .= sprintf("OK: %d | %s: %d | %s: %d | INFO: %d\n\n", $counts['OK'], t('WARNING'), $counts['WARNING'], t('ERROR'), $counts['ERROR'], $counts['INFO']);
foreach ($results as $r) {
    $summary .= sprintf("[%s] %s / %s: %s%s\n", t($r['status']), $r['group'], $r['label'], $r['value'], $r['note'] !== '' ? ' — '.$r['note'] : '');
}
$summary .= "\n".t('CHECKS BY HAND (please answer them):')."\n";
foreach ($manual as $q) {
    $summary .= '- '.t($q)."\n";
}

$colors = ['OK' => '#1d7a46', 'WARNING' => '#9a6200', 'ERROR' => '#b42318', 'INFO' => '#4b5563'];
$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="<?= isHungarian() ? 'hu' : 'en' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="data:image/svg+xml,%3Csvg%20xmlns=%22http://www.w3.org/2000/svg%22%20viewBox=%22-24%20-54.876%20355.564%20355.564%22%3E%3Cstyle%3Epath%7Bfill:%23171717%7D%40media(prefers-color-scheme:dark)%7Bpath%7Bfill:%23fafafa%7D%7D%3C/style%3E%3Cpath%20transform=%22translate(-102%20-185)%22%20d=%22M410.491,306.373L410.491,357.983C410.491,377.358%20402.794,395.939%20389.094,409.639C375.394,423.34%20356.812,431.036%20337.437,431.036C246.553,431.036%20103.192,431.036%20103.192,431.036L102.926,378.03L333.424,280.738L410.491,306.373Z%22/%3E%3Cpath%20transform=%22matrix(-1%200%200%20-1%20411.4173%20431.2603)%22%20d=%22M410.491,306.373L410.491,357.983C410.491,377.358%20402.794,395.939%20389.094,409.639C375.394,423.34%20356.812,431.036%20337.437,431.036C246.553,431.036%20103.192,431.036%20103.192,431.036L102.926,378.03L333.424,280.738L410.491,306.373Z%22/%3E%3C/svg%3E">
<title><?= $h(t('Environment check')) ?></title>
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
<h1><?= $h(t('Environment check')) ?></h1>
<p><?= $h((string) ($_SERVER['HTTP_HOST'] ?? '')) ?> · OK: <?= $counts['OK'] ?> · <?= $h(t('WARNING')) ?>: <?= $counts['WARNING'] ?> · <?= $h(t('ERROR')) ?>: <?= $counts['ERROR'] ?></p>
<div class="warn"><strong><?= $h(t('Important: delete this file from the server right after the check.')) ?></strong></div>
<table>
<thead><tr><th><?= $h(t('Group')) ?></th><th><?= $h(t('Check')) ?></th><th><?= $h(t('Status')) ?></th><th><?= $h(t('Value')) ?></th></tr></thead>
<tbody>
<?php foreach ($results as $r) { ?>
<tr>
<td><?= $h($r['group']) ?></td>
<td><?= $h($r['label']) ?><?php if ($r['note'] !== '') { ?><div class="note"><?= $h($r['note']) ?></div><?php } ?></td>
<td><span class="badge" style="background:<?= $colors[$r['status']] ?>"><?= $h(t($r['status'])) ?></span></td>
<td><?= $h($r['value']) ?></td>
</tr>
<?php } ?>
</tbody>
</table>
<h2 style="font-size:1.1rem;margin-top:2rem"><?= $h(t('Checks by hand')) ?></h2>
<ul>
<?php foreach ($manual as $q) { ?><li><?= $h(t($q)) ?></li><?php } ?>
</ul>
<h2 style="font-size:1.1rem;margin-top:2rem"><?= $h(t('Summary')) ?></h2>
<p class="note"><?= $h(t('Copy it, and answer the questions at the end.')) ?></p>
<textarea readonly><?= $h($summary) ?></textarea>
</body>
</html>
