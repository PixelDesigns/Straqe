<?php

declare(strict_types=1);
use App\Api\Providers\ApiServiceProvider;
use App\Blog\Providers\BlogServiceProvider;
use App\Builder\Providers\BuilderServiceProvider;
use App\Comments\Providers\CommentsServiceProvider;
use App\Forms\Providers\FormsServiceProvider;
use App\Languages\Providers\LanguagesServiceProvider;
use App\Shop\Providers\ShopServiceProvider;

/*
|--------------------------------------------------------------------------
| Modules
|--------------------------------------------------------------------------
|
| Features that a site can do without. A disabled module is not loaded at
| all: no routes, no menu items, no settings, nothing in the pages. Its data
| stays, so it is all there again when the module is switched back on.
| Which ones are off is in storage/app/private/modules.json (Modules page).
|
| "requires": modules that have to be on for this one.
| "optional": off until somebody switches it on, so an update does not put
| it on the sites that never asked for it.
|
*/

return [

    'api' => [
        'provider' => ApiServiceProvider::class,
        'requires' => [],
    ],

    'blog' => [
        'provider' => BlogServiceProvider::class,
        'requires' => [],
    ],

    'builder' => [
        'provider' => BuilderServiceProvider::class,
        'requires' => [],
    ],

    'comments' => [
        'provider' => CommentsServiceProvider::class,
        'requires' => ['blog'],
    ],

    'forms' => [
        'provider' => FormsServiceProvider::class,
        'requires' => [],
    ],

    'languages' => [
        'provider' => LanguagesServiceProvider::class,
        'requires' => [],
    ],

    'shop' => [
        'provider' => ShopServiceProvider::class,
        'requires' => [],
        'optional' => true,
    ],

];
