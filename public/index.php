<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Layout "B" and local development: this folder is inside the application.
// Layout "A": this folder is the web root and the application is next to it
// in a folder called "cms". See docs/INSTALLATION.md.
$basePath = is_file(dirname(__DIR__).'/vendor/autoload.php')
    ? dirname(__DIR__)
    : dirname(__DIR__).'/cms';

// The release zip was unpacked here and nothing is set up yet: its installer
// checks the server and the files, and arranges the folders first (it deletes
// itself when done). Only in the folder of the application, and never on a
// site that has its settings.
if ($basePath === dirname(__DIR__) && is_file($basePath.'/installer.php') && is_file($basePath.'/manifest.sig') && ! is_file($basePath.'/.env')) {
    require $basePath.'/installer.php';

    exit;
}

if (file_exists($maintenance = $basePath.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $basePath.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $basePath.'/bootstrap/app.php';

$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
