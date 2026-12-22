<?php

declare(strict_types=1);

use App\Content\Providers\ContentServiceProvider;
use App\Core\Providers\CoreServiceProvider;
use App\Core\Providers\FortifyServiceProvider;
use App\Core\Providers\ModuleServiceProvider;
use App\Media\Providers\MediaServiceProvider;
use App\Rendering\Providers\RenderingServiceProvider;

return [
    CoreServiceProvider::class,
    FortifyServiceProvider::class,
    ContentServiceProvider::class,
    MediaServiceProvider::class,
    // The modules build on the layers above.
    ModuleServiceProvider::class,
    // Last: the public frontend uses all of them.
    RenderingServiceProvider::class,
];
