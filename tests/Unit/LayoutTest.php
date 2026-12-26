<?php

declare(strict_types=1);

use App\Core\System\Layout;
use App\Core\System\WebExposure;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/cms-layout-'.uniqid();
    $this->base = base_path();
    $this->public = public_path();
    $this->storage = storage_path();
    File::ensureDirectoryExists($this->root.'/straqe/system');
    File::ensureDirectoryExists($this->root.'/straqe/site/storage/framework');
    File::ensureDirectoryExists($this->root.'/public_html');

    /** Moves the application over there, for the functions that ask it. */
    $this->install = function (string $web): void {
        app()->setBasePath($this->root.'/straqe/system');
        app()->useStoragePath($this->root.'/straqe/site/storage');
        app()->usePublicPath($web);
    };
});

afterEach(function (): void {
    app()->setBasePath($this->base);
    app()->useStoragePath($this->storage);
    app()->usePublicPath($this->public);
    File::deleteDirectory($this->root);
});

test('in development everything is in the project', function (): void {
    expect(Layout::siteOf(base_path()))->toBeNull()
        ->and(Layout::root())->toBe(base_path())
        ->and(Layout::definitions())->toBe('site')
        ->and(Layout::path('site.example'))->toBe(base_path('site.example'))
        ->and(Layout::path('/somewhere/else/'))->toBe('/somewhere/else')
        ->and(Layout::webRoot(base_path()))->toBe(base_path('public'));
});

test('an installed site is known by the two folders beside each other', function (): void {
    $home = $this->root.'/straqe';

    expect(Layout::siteOf($home.'/system'))->toBe($home.'/site')
        // The program under another name, or without its pair, is not one.
        ->and(Layout::siteOf($home))->toBeNull()
        ->and(Layout::siteOf($this->root.'/public_html/system'))->toBeNull();

    ($this->install)($this->root.'/public_html');
    expect(Layout::root())->toBe($home)
        ->and(Layout::path(Layout::definitions()))->toBe($home.'/site/definitions')
        ->and(Layout::webRoot(base_path()))->toBe($home)
        // The way the file manager of the hosting shows them, in both layouts.
        ->and(Layout::shown($home.'/site/install-code.txt'))->toBe('straqe/site/install-code.txt');

    app()->usePublicPath($home);
    expect(Layout::shown($home.'/site/install-code.txt'))->toBe('site/install-code.txt');
});

test('the check from outside asks for the folder of the site and for the program', function (): void {
    ($this->install)($this->root.'/straqe');
    File::put(base_path('composer.json'), '{"name": "x"}');
    $answers = fn (bool $site, bool $system): Closure => fn ($request) => match ($request->url()) {
        'https://pelda.hu/site/storage/framework/cms-proba.txt' => Http::response($site ? File::get(storage_path('framework/cms-proba.txt')) : 'Forbidden', $site ? 200 : 403),
        'https://pelda.hu/system/composer.json' => Http::response($system ? '{"name": "x"}' : 'Forbidden', $system ? 200 : 403),
    };

    foreach ([[false, false, false], [true, false, true], [false, true, true]] as [$site, $system, $exposed]) {
        Http::swap(new Factory);
        Http::fake($answers($site, $system));
        expect(app(WebExposure::class)->check('https://pelda.hu'))->toBe($exposed);
    }
});
