<?php

declare(strict_types=1);

namespace App\Surprises\Providers;

use App\Content\Views\PageAdditions;
use App\Core\Navigation\Navigation;
use App\Core\Settings\Settings;
use App\Surprises\Http\SurprisesController;
use App\Surprises\Surprises;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** The Surprises module (D-184): small easter eggs for the visitors, all of them off until asked for. */
class SurprisesServiceProvider extends ServiceProvider
{
    public function boot(Settings $settings, Navigation $navigation, PageAdditions $additions): void
    {
        $settings->define(Surprises::SOURCE, []);
        $settings->define(Surprises::TAB, []);
        $settings->define(Surprises::SECRET, []);
        $settings->define(Surprises::DONE, false);
        $navigation->register('site', 'surprises', 'site.surprises', 'sparkles', 'settings.general', 159, section: 'settings');

        $additions->atEnd(fn (): string => $this->app->make(Surprises::class)->markup());
        $additions->comment(function (): string {
            $source = $this->app->make(Surprises::class)->source();

            return $source['on'] ? $source['text'] : '';
        });

        // A drawing made of signs begins with spaces.
        TrimStrings::except('source.text');

        if (! $this->app->routesAreCached()) {
            Route::middleware(['web', 'auth', 'can:settings.general'])->prefix(config()->string('cms.admin_path'))->group(function (): void {
                Route::get('site/surprises', [SurprisesController::class, 'show'])->name('site.surprises');
                Route::put('site/surprises', [SurprisesController::class, 'update'])->name('site.surprises.update');
            });
        }
    }
}
