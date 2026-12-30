<?php

declare(strict_types=1);

use App\Core\System\Layout;

return [

    /*
    |--------------------------------------------------------------------------
    | Admin Path
    |--------------------------------------------------------------------------
    |
    | URL prefix of the admin area, configurable per installation. Keep in
    | sync with the "home" and "prefix" options in config/fortify.php, which
    | read the same environment variable.
    |
    */

    'admin_path' => trim((string) env('ADMIN_PATH', 'admin'), '/'),

    /*
    |--------------------------------------------------------------------------
    | Public Path
    |--------------------------------------------------------------------------
    |
    | Absolute path of the web root when it lives outside the application
    | (layout "A", see docs/INSTALLATION.md). Web requests detect it on their own,
    | but cron jobs need it to find the media folder and the built assets.
    |
    */

    'public_path' => env('CMS_PUBLIC_PATH'),

    /*
    |--------------------------------------------------------------------------
    | Media Path
    |--------------------------------------------------------------------------
    |
    | Folder of the uploaded files. Empty means "media" in the web root, which
    | is what the addresses on the site expect. The tests use a temporary one.
    |
    */

    'media_path' => env('CMS_MEDIA_PATH'),

    // Addresses of the proxies in front of the site (Cloudflare …), with commas; the real visitor's address is only believed from them.
    'trusted_proxies' => (string) env('CMS_TRUSTED_PROXIES', ''),

    // The tests want the optional modules too (config/modules.php).
    'optional_modules' => (bool) env('CMS_OPTIONAL_MODULES', false),

    // The large lists of pickup points, laid out every night (D-162); %s: the country.
    'pickup_lists_url' => 'https://raw.githubusercontent.com/PixelDesigns/Straqe-CMS/pickup-points/dpd-%s.json',

    // The newest release, looked at once a week (D-163). It only installs what is signed with the key below.
    // The number is the repository (PixelDesigns/Straqe-CMS): it stays the same when that gets another name (D-177).
    'releases_url' => 'https://api.github.com/repositories/1506956283/releases/latest',

    // Where the backups are (M14); empty: storage/app/private/backups.
    'backup_path' => env('CMS_BACKUP_PATH'),

    // Who asked to be forgotten, outside the database and the backups (Core\Privacy\ErasureLedger).
    'erasure_ledger' => is_string(env('CMS_ERASURE_LEDGER')) && env('CMS_ERASURE_LEDGER') !== '' ? Layout::path((string) env('CMS_ERASURE_LEDGER')) : storage_path('app/private/erasures.json'),

    /*
    |--------------------------------------------------------------------------
    | Site Path
    |--------------------------------------------------------------------------
    |
    | Folder with the definitions of this site (spec 5.3), absolute or inside
    | the project; on an installed site it is site/definitions, beside the
    | program. Development and the tests use "site.example".
    |
    */

    'site_path' => env('CMS_SITE_PATH') ?: Layout::definitions(),

    /*
    |--------------------------------------------------------------------------
    | Module State
    |--------------------------------------------------------------------------
    |
    | Which modules and content types are switched off (config/modules.php).
    | A file, so it is known before anything else starts, without a query.
    |
    */

    /*
    | Finished pages as files, served by the .htaccess (FRONTEND.md 4.).
    | Empty: "cache" in the web root, wherever that is (layout "A" has it
    | outside the application). The tests use a folder of their own, relative
    | to the project.
    */
    'page_cache' => is_string(env('CMS_PAGE_CACHE')) && env('CMS_PAGE_CACHE') !== '' ? Layout::path((string) env('CMS_PAGE_CACHE')) : null,

    /* robots.txt, written from Settings → SEO; empty: in the web root. The tests use a file of their own. */
    'robots_file' => is_string(env('CMS_ROBOTS_FILE')) && env('CMS_ROBOTS_FILE') !== '' ? Layout::path((string) env('CMS_ROBOTS_FILE')) : null,

    'modules_file' => is_string(env('CMS_MODULES_FILE')) && env('CMS_MODULES_FILE') !== ''
        ? Layout::path((string) env('CMS_MODULES_FILE'))
        : storage_path('app/private/modules.json'),

    // The content types made in the admin (the type editor module), beside those in the files of the site.
    'own_types_path' => is_string(env('CMS_OWN_TYPES_PATH')) && env('CMS_OWN_TYPES_PATH') !== ''
        ? Layout::path((string) env('CMS_OWN_TYPES_PATH'))
        : storage_path('app/private/content-types'),

    /*
    |--------------------------------------------------------------------------
    | Installation Files
    |--------------------------------------------------------------------------
    |
    | The marker that locks the installer, and the code it asks for.
    |
    */

    'installed_file' => env('CMS_INSTALLED_FILE', storage_path('app/private/installed.json')),
    'install_code_file' => Layout::siteOf(base_path()) === null
        ? storage_path('app/private/install-code.txt')
        : Layout::path('site/install-code.txt'),

    /*
    |--------------------------------------------------------------------------
    | Settings Cache
    |--------------------------------------------------------------------------
    |
    | The file store by default, so reading the settings needs no database.
    |
    */

    'settings_cache_store' => env('CMS_SETTINGS_CACHE_STORE', 'file'),

    /*
    |--------------------------------------------------------------------------
    | Release Public Key
    |--------------------------------------------------------------------------
    |
    | Updates are only accepted when they are signed with the matching secret
    | key (scripts/release-key.php). Not an environment variable on purpose.
    |
    */

    'release_public_key' => 'x6fK0siOwQrzEh/hWm+O/WaUTUsvb3pVrDkd8L+l2vA=',

];
