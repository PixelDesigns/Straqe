<?php

declare(strict_types=1);
use App\Api\Providers\ApiServiceProvider;
use App\Blog\Providers\BlogServiceProvider;
use App\Booking\Providers\BookingServiceProvider;
use App\Builder\Providers\BuilderServiceProvider;
use App\Comments\Providers\CommentsServiceProvider;
use App\Events\Providers\EventsServiceProvider;
use App\Forms\Providers\FormsServiceProvider;
use App\Languages\Providers\LanguagesServiceProvider;
use App\Popups\Providers\PopupsServiceProvider;
use App\Shop\Providers\ShopServiceProvider;
use App\Showcase\Providers\ProjectsServiceProvider;
use App\Showcase\Providers\ServicesServiceProvider;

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
| "starts_off": the installer switches it off on a new site; a site that is
| already running keeps what it has. The dashboard offers what is off.
| "stays_on_dashboard": its box stays there when it is on, to switch it off too.
| "address": where its content type lives. A site with a type of its own
| there keeps that one, and is not offered the module.
|
*/

return [

    'api' => [
        'provider' => ApiServiceProvider::class,
        'icon' => 'api',
        'requires' => [],
    ],

    'blog' => [
        'provider' => BlogServiceProvider::class,
        'icon' => 'newspaper',
        'requires' => [],
    ],

    'builder' => [
        'provider' => BuilderServiceProvider::class,
        'icon' => 'layout-template',
        'requires' => [],
    ],

    'comments' => [
        'provider' => CommentsServiceProvider::class,
        'icon' => 'message',
        'requires' => ['blog'],
        'starts_off' => true,
    ],

    'booking' => [
        'provider' => BookingServiceProvider::class,
        'icon' => 'calendar',
        'requires' => [],
        'optional' => true,
    ],

    'events' => [
        'provider' => EventsServiceProvider::class,
        'icon' => 'calendar',
        'requires' => [],
        'optional' => true,
        'address' => '/esemenyek',
    ],

    'forms' => [
        'provider' => FormsServiceProvider::class,
        'icon' => 'clipboard-list',
        'requires' => [],
    ],

    'languages' => [
        'provider' => LanguagesServiceProvider::class,
        'icon' => 'languages',
        'requires' => [],
        'starts_off' => true,
    ],

    // The popups of the site: their content is made in the builder.
    'popups' => [
        'provider' => PopupsServiceProvider::class,
        'icon' => 'app-window',
        'requires' => ['builder'],
        'starts_off' => true,
        'stays_on_dashboard' => true,
    ],

    'projects' => [
        'provider' => ProjectsServiceProvider::class,
        'icon' => 'briefcase',
        'requires' => [],
        'optional' => true,
        'address' => '/referenciak',
    ],

    'services' => [
        'provider' => ServicesServiceProvider::class,
        'icon' => 'wrench',
        'requires' => [],
        'optional' => true,
        'address' => '/szolgaltatasok',
    ],

    'shop' => [
        'provider' => ShopServiceProvider::class,
        'icon' => 'shopping-bag',
        'requires' => [],
        'optional' => true,
    ],

];
