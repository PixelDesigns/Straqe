<?php

declare(strict_types=1);

use App\Core\Backup\Http\BlockWhileRestoring;
use App\Core\Http\Middleware\AddContentSecurityPolicy;
use App\Core\Http\Middleware\AddSecurityHeaders;
use App\Core\Http\Middleware\EnsureAccountIsReady;
use App\Core\Http\Middleware\HandleAppearance;
use App\Core\Http\Middleware\HandleInertiaRequests;
use App\Core\Http\Middleware\PrepareInstallation;
use App\Core\Http\Middleware\RedirectToInstaller;
use App\Core\Http\Middleware\SetAdminLanguage;
use App\Core\System\Layout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('web')
                ->prefix(config()->string('cms.admin_path'))
                ->group([__DIR__.'/../routes/admin.php', __DIR__.'/../routes/content.php', __DIR__.'/../routes/media.php']);

            Route::middleware([PrepareInstallation::class, 'web'])
                ->prefix('install')
                ->name('install.')
                ->group(__DIR__.'/../routes/install.php');

            Route::group([], __DIR__.'/../routes/public.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // A restore (M14.2) answers before anything reads the database.
        $middleware->prepend(BlockWhileRestoring::class);

        $middleware->append([
            AddSecurityHeaders::class,
            RedirectToInstaller::class,
        ]);

        // Other sessions end when the password changes.
        $middleware->authenticateSessions();

        $middleware->web(append: [
            SetAdminLanguage::class,
            AddContentSecurityPolicy::class,
            EnsureAccountIsReady::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            // Not AddLinkHeadersForPreloadedAssets: its header grows over the 8 KB that
            // Apache takes from PHP-FPM. The head of the page has the same links.
        ]);
        // Before the route's models: a content type names itself in the user's language.
        $middleware->prependToPriorityList(SubstituteBindings::class, SetAdminLanguage::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // The same error over and over (a robot's odd requests) must not fill the host with logs.
        // Not for the database's own: the counter may be in it.
        $exceptions->throttle(fn (Throwable $error) => $error instanceof PDOException || app()->runningInConsole()
            ? Limit::none()
            : Limit::perMinute(10)->by($error::class.'|'.$error->getFile().'|'.$error->getLine()));
    })->create();

// An installed site has its settings and its files outside the program (D-152).
$site = Layout::siteOf(dirname(__DIR__));

if ($site !== null) {
    $app->useEnvironmentPath($site);
    $app->useStoragePath($site.'/storage');
    // For cron jobs in layout "B"; public/index.php and CMS_PUBLIC_PATH say better.
    $app->usePublicPath(Layout::webRoot(dirname(__DIR__)));
}

return $app;
