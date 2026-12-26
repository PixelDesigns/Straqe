<?php

declare(strict_types=1);

namespace App\Showcase\Providers;

use App\Content\Schema\SchemaFolders;
use Illuminate\Support\ServiceProvider;

/** The Projects module: finished work with its industry. Switched off, it disappears. */
class ProjectsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->make(SchemaFolders::class)->add(dirname(__DIR__).'/Definitions/projects');
    }
}
