<?php

declare(strict_types=1);

arch('all application code uses strict types')
    ->expect('App')
    ->toUseStrictTypes();

// Shared hosting disables these, and running code from the admin is a non-goal.
arch('process and eval functions are never used at runtime')
    ->expect(['exec', 'shell_exec', 'proc_open', 'popen', 'passthru', 'system', 'eval'])
    ->not->toBeUsedIn('App');

// Layering (spec 5.1): a layer may only use the ones below it.
arch('the core does not know the higher layers')
    ->expect('App\Core')
    ->not->toUse(['App\Content', 'App\Media', 'App\Api', 'App\Blog', 'App\Booking', 'App\Builder', 'App\Comments', 'App\Events', 'App\Forms', 'App\Shop', 'App\Showcase', 'App\Popups', 'App\Rendering']);

arch('content and media do not know the higher layers')
    ->expect(['App\Content', 'App\Media'])
    ->not->toUse(['App\Api', 'App\Blog', 'App\Booking', 'App\Builder', 'App\Comments', 'App\Events', 'App\Forms', 'App\Languages', 'App\Shop', 'App\Showcase', 'App\Popups', 'App\Rendering']);

arch('the showcase modules only bring definitions')
    ->expect('App\Showcase')
    ->toOnlyUse(['App\Content\Schema', 'Illuminate\Support']);

arch('the booking module knows only the content')
    ->expect('App\Booking')
    ->not->toUse(['App\Api', 'App\Blog', 'App\Builder', 'App\Comments', 'App\Events', 'App\Forms', 'App\Languages', 'App\Media', 'App\Popups', 'App\Rendering', 'App\Shop', 'App\Showcase']);

arch('the events module knows only the content')
    ->expect('App\Events')
    ->not->toUse(['App\Api', 'App\Blog', 'App\Booking', 'App\Builder', 'App\Comments', 'App\Forms', 'App\Languages', 'App\Media', 'App\Popups', 'App\Rendering', 'App\Shop', 'App\Showcase']);

arch('the popups module only brings its definition')
    ->expect('App\Popups')
    ->toOnlyUse(['App\Content\Schema', 'Illuminate\Support']);

// Modules can be switched off: nobody but the loader may depend on them.
arch('modules do not know each other')
    ->expect('App\Blog')
    ->not->toUse(['App\Builder', 'App\Forms', 'App\Rendering']);

arch('the languages module knows no other module')
    ->expect('App\Languages')
    ->not->toUse(['App\Blog', 'App\Builder', 'App\Forms', 'App\Rendering']);

arch('the forms module knows no other module')
    ->expect('App\Forms')
    ->not->toUse(['App\Blog', 'App\Builder', 'App\Rendering']);

arch('the builder meets the forms only through Embeds')
    ->expect('App\Builder')
    ->not->toUse(['App\Blog', 'App\Forms']);

// Siblings: the media layer fills in what the content fields need (MediaLibrary).
arch('content does not know the media layer')
    ->expect('App\Content')
    ->not->toUse('App\Media');

arch('the builder does not know the rendering layer')
    ->expect('App\Builder')
    ->not->toUse('App\Rendering');

arch('the comments module knows no other module')
    ->expect('App\Comments')
    ->not->toUse(['App\Api', 'App\Blog', 'App\Builder', 'App\Forms', 'App\Languages', 'App\Rendering']);

arch('the API module knows no other module')
    ->expect('App\Api')
    ->not->toUse(['App\Blog', 'App\Booking', 'App\Builder', 'App\Comments', 'App\Events', 'App\Forms', 'App\Languages', 'App\Rendering']);

arch('the shop module knows no other module')
    ->expect('App\Shop')
    ->not->toUse(['App\Api', 'App\Blog', 'App\Booking', 'App\Builder', 'App\Comments', 'App\Events', 'App\Forms', 'App\Languages', 'App\Rendering', 'App\Media']);

// A letter of the queue may find its subject deleted: QueuedMail knows what to do then.
arch('every letter is a QueuedMail')
    ->expect(['App\Comments\Mail', 'App\Forms\Mail', 'App\Shop\Mail'])
    ->classes()
    ->toExtend('App\Core\Mail\QueuedMail')
    ->ignoring('App\Forms\Mail\MailText');
