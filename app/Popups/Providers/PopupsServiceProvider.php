<?php

declare(strict_types=1);

namespace App\Popups\Providers;

use App\Content\Schema\SchemaFolders;
use Illuminate\Support\ServiceProvider;

/**
 * The Popups module: windows that come up over the pages of the site, each
 * with rules of its own (where, when, how often; D-130). It brings their
 * content type; the builder draws them (BuilderSections::popupsFor). Switched
 * off, no popup shows and their menu is gone, but what was made stays.
 */
class PopupsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->make(SchemaFolders::class)->add(dirname(__DIR__).'/Definitions');
    }
}
