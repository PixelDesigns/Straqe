<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// An installed site has the program in system/ and its own files in site/
// (docs/INSTALLATION.md): in this folder (layout "B"), or outside the web root
// in a folder beside it (layout "A"). Found by site/, because system/ is
// missing for a moment while an update replaces it. In development this
// folder is public/ inside the project.
$basePath = dirname(__DIR__);
$storagePath = $basePath.'/storage';

foreach ([__DIR__, dirname(__DIR__).'/straqe-'.basename(__DIR__), dirname(__DIR__).'/straqe'] as $root) {
    if (is_dir($root.'/site/storage')) {
        $basePath = $root.'/system';
        $storagePath = $root.'/site/storage';

        // The release was just unpacked here and nothing is set up yet: its
        // installer checks the server and the files, and arranges the folders
        // (it deletes itself when done). Never on a site that has its settings.
        if ($root === __DIR__ && is_file(__DIR__.'/installer.php') && is_file($basePath.'/manifest.sig') && ! is_file($root.'/site/.env')) {
            require __DIR__.'/installer.php';

            exit;
        }

        break;
    }
}

if (file_exists($maintenance = $storagePath.'/framework/maintenance.php')) {
    require $maintenance;
}

require $basePath.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $basePath.'/bootstrap/app.php';

$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
