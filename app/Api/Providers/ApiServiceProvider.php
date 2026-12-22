<?php

declare(strict_types=1);

namespace App\Api\Providers;

use App\Api\ApiKey;
use App\Api\Http\ApiKeyController;
use App\Core\Access\CapabilityRegistry;
use App\Core\Navigation\Navigation;
use App\Core\Security\SecurityReview;
use App\Core\System\Check;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The API module (M10.6, D-100): the keys and their page. The public
 * endpoints draw like the pages, so the rendering layer adds them while
 * this module is on; switched off, the API is not there at all.
 */
class ApiServiceProvider extends ServiceProvider
{
    public function boot(CapabilityRegistry $capabilities, Navigation $navigation): void
    {
        $capabilities->register('api', ['api.manage']);
        $navigation->register('site', 'api', 'site.api', 'api', 'api.manage', 143, section: 'integrations');

        // Keys nobody uses are open doors (D-124).
        $this->callAfterResolving(SecurityReview::class, fn (SecurityReview $review) => $review->extend(function (): Check {
            $keys = ApiKey::query()->orderBy('name')->get();
            $unused = $keys->filter(fn (ApiKey $key): bool => ($key->last_used_at ?? $key->created_at)->lt(now()->subDays(90)));

            return SecurityReview::check('api_keys', $unused->isNotEmpty(), ($unused->isNotEmpty() ? $unused : $keys)->pluck('name')->implode(', '), ['days' => 90]);
        }));

        if (! $this->app->routesAreCached()) {
            Route::middleware(['web', 'auth', 'can:api.manage'])->prefix(config()->string('cms.admin_path'))->controller(ApiKeyController::class)->group(function (): void {
                Route::get('site/api', 'index')->name('site.api');
                Route::post('site/api', 'store')->name('site.api.store');
                Route::delete('site/api/{key}', 'destroy')->name('site.api.destroy');
            });
        }
    }
}
