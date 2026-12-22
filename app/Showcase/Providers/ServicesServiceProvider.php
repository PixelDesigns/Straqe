<?php

declare(strict_types=1);

namespace App\Showcase\Providers;

use App\Content\Schema\SchemaFolders;
use Illuminate\Support\ServiceProvider;

/** The Services module: what the company does, in a tree. Switched off, it disappears. */
class ServicesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->make(SchemaFolders::class)->add(dirname(__DIR__).'/Definitions/services');
    }
}
