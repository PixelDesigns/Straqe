<?php

declare(strict_types=1);

namespace App\Core\Providers;

use App\Core\Modules\Modules;
use Illuminate\Support\ServiceProvider;

/**
 * Loads the modules that are on. Listed last in bootstrap/providers.php, so
 * the layers they build on are registered already.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach ($this->app->make(Modules::class)->providers() as $provider) {
            $this->app->register($provider);
        }
    }
}
