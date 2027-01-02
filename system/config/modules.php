<?php

declare(strict_types=1);
use App\Api\Providers\ApiServiceProvider;
use App\Blog\Providers\BlogServiceProvider;
use App\Booking\Providers\BookingServiceProvider;
use App\Builder\Providers\BuilderServiceProvider;
use App\Comments\Providers\CommentsServiceProvider;
use App\DarkMode\Providers\DarkModeServiceProvider;
use App\Documents\Providers\DocumentsServiceProvider;
use App\Events\Providers\EventsServiceProvider;
use App\Forms\Providers\FormsServiceProvider;
use App\Languages\Providers\LanguagesServiceProvider;
use App\Popups\Providers\PopupsServiceProvider;
use App\Prices\Providers\PricesServiceProvider;
use App\Shop\Providers\ShopServiceProvider;
use App\Showcase\Providers\ProjectsServiceProvider;
use App\Showcase\Providers\ServicesServiceProvider;
use App\Statistics\Providers\StatisticsServiceProvider;
use App\Surprises\Providers\SurprisesServiceProvider;
use App\TypeEditor\Providers\TypeEditorServiceProvider;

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
| "group": where it stands on the Modules page (Modules::GROUPS). Its drawing is
| in resources/js/lib/moduleDrawings.ts.
| "requires": modules that have to be on for this one.
| "optional": off until somebody switches it on, so an update does not put
| it on the sites that never asked for it.
| A new site begins with the modules picked in the installer, whatever stands
| here (App\Core\Install\SiteKinds). The dashboard offers what is off.
| "stays_on_dashboard": its box stays there when it is on, to switch it off too.
| "address": where its content type lives. A site with a type of its own
| there keeps that one, and is not offered the module.
|
*/

return [

    'api' => [
        'provider' => ApiServiceProvider::class,
        'group' => 'tools',
        'icon' => 'api',
        'requires' => [],
    ],

    'blog' => [
        'provider' => BlogServiceProvider::class,
        'group' => 'content',
        'icon' => 'newspaper',
        'requires' => [],
    ],

    'builder' => [
        'provider' => BuilderServiceProvider::class,
        'group' => 'look',
        'icon' => 'layout-template',
        'requires' => [],
    ],

    'comments' => [
        'provider' => CommentsServiceProvider::class,
        'group' => 'content',
        'icon' => 'message',
        'requires' => ['blog'],
    ],

    'booking' => [
        'provider' => BookingServiceProvider::class,
        'group' => 'sales',
        'icon' => 'calendar',
        'requires' => [],
        'optional' => true,
    ],

    'documents' => [
        'provider' => DocumentsServiceProvider::class,
        'group' => 'content',
        'icon' => 'file-text',
        'requires' => [],
        'optional' => true,
        'address' => '/dokumentumok',
    ],

    'events' => [
        'provider' => EventsServiceProvider::class,
        'group' => 'content',
        'icon' => 'calendar',
        'requires' => [],
        'optional' => true,
        'address' => '/esemenyek',
    ],

    'forms' => [
        'provider' => FormsServiceProvider::class,
        'group' => 'sales',
        'icon' => 'clipboard-list',
        'requires' => [],
    ],

    'languages' => [
        'provider' => LanguagesServiceProvider::class,
        'group' => 'content',
        'icon' => 'languages',
        'requires' => [],
    ],

    // The pages in a dark look too: its colors and its switch are the builder's.
    'dark-mode' => [
        'provider' => DarkModeServiceProvider::class,
        'group' => 'look',
        'icon' => 'moon',
        'requires' => ['builder'],
        'optional' => true,
        'stays_on_dashboard' => true,
    ],

    // The popups of the site: their content is made in the builder.
    'popups' => [
        'provider' => PopupsServiceProvider::class,
        'group' => 'look',
        'icon' => 'app-window',
        'requires' => ['builder'],
        'stays_on_dashboard' => true,
    ],

    // Prices in one place, taken from there by the texts and the shop.
    'prices' => [
        'provider' => PricesServiceProvider::class,
        'group' => 'sales',
        'icon' => 'tag',
        'requires' => [],
        'optional' => true,
    ],

    'projects' => [
        'provider' => ProjectsServiceProvider::class,
        'group' => 'content',
        'icon' => 'briefcase',
        'requires' => [],
        'optional' => true,
        'address' => '/referenciak',
    ],

    'services' => [
        'provider' => ServicesServiceProvider::class,
        'group' => 'content',
        'icon' => 'wrench',
        'requires' => [],
        'optional' => true,
        'address' => '/szolgaltatasok',
    ],

    'shop' => [
        'provider' => ShopServiceProvider::class,
        'group' => 'sales',
        'icon' => 'shopping-bag',
        'requires' => [],
        'optional' => true,
    ],

    // The site's own count of its visits, without a cookie.
    'statistics' => [
        'provider' => StatisticsServiceProvider::class,
        'group' => 'tools',
        'icon' => 'chart',
        'requires' => [],
        'optional' => true,
    ],

    // Easter eggs for the visitors, each switched on by itself.
    'surprises' => [
        'provider' => SurprisesServiceProvider::class,
        'group' => 'look',
        'icon' => 'sparkles',
        'requires' => [],
        'optional' => true,
    ],

    // Content types, taxonomies and fields made in the admin, without a file.
    'type-editor' => [
        'provider' => TypeEditorServiceProvider::class,
        'group' => 'tools',
        'icon' => 'blocks',
        'requires' => [],
        'optional' => true,
    ],

];
