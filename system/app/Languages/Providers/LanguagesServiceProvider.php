<?php

declare(strict_types=1);

namespace App\Languages\Providers;

use App\Content\Locales;
use App\Core\Navigation\Navigation;
use App\Core\Settings\Settings;
use App\Languages\Http\Controllers\LanguageController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The Languages module (MULTILINGUAL.md). Switched off the site has one
 * language again; the translations stay and come back with it.
 */
class LanguagesServiceProvider extends ServiceProvider
{
    public function boot(Locales $locales, Settings $settings, Navigation $navigation): void
    {
        // The further languages, in the order of the language switcher.
        $settings->define('languages.others', []);
        $locales->using(function () use ($settings): array {
            $others = $settings->get('languages.others');

            return is_array($others) ? array_values(array_filter($others, is_string(...))) : [];
        });

        $navigation->register('site', 'languages', 'languages.edit', 'languages', 'settings.general', 158, section: 'settings');

        if (! $this->app->routesAreCached()) {
            Route::middleware(['web', 'auth', 'can:settings.general'])->prefix(config()->string('cms.admin_path'))->controller(LanguageController::class)->group(function (): void {
                Route::get('site/languages', 'edit')->name('languages.edit');
                Route::put('site/languages', 'update')->name('languages.update');
                Route::put('site/languages/prefixes', 'prefixes')->name('languages.prefixes');
            });
        }
    }
}
