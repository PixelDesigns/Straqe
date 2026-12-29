<?php

declare(strict_types=1);

// What the site keeps in a browser and which services get data (Core\Privacy\Disclosures).
return [
    'basis' => [
        'necessary' => 'Necessary (no consent)',
        'statistics' => 'Statistics consent',
        'marketing' => 'Marketing consent',
        'action' => 'On the visitor\'s own action',
        'contract' => 'Performing the contract, legal duty',
    ],
    'tablet' => [
        'purpose' => 'That the visitor uses an iPad (its browser calls itself a Mac). Only set where what is shown depends on the system.',
        'kept' => '1 year',
    ],
    'theme' => [
        'purpose' => 'Remembers the light or dark mode the visitor chose with the switch.',
        'kept' => 'until the visitor deletes it',
    ],
    'consent' => [
        'purpose' => 'Remembers the choice about cookies.',
        'kept' => '6 months',
    ],
    'ga4' => [
        'purpose' => 'Google Analytics: visitor statistics (Google Ireland Ltd.).',
        'kept' => 'up to 2 years',
    ],
    'gtm' => [
        'purpose' => 'Google Tag Manager: loads the measuring and advertising tags set in it (Google Ireland Ltd.).',
        'kept' => 'depends on the tags',
    ],
    'pixel' => [
        'purpose' => 'Meta Pixel: measuring and targeting ads (Meta Platforms Ireland Ltd.).',
        'kept' => '3 months',
    ],
    'measured' => [
        'purpose' => 'Which purchases were already told to the measuring codes, so that none counts twice.',
        'kept' => 'until the consent is withdrawn, 30 purchases at most',
    ],
    'lead' => [
        'purpose' => 'Where the visitor came from (campaign, referring site), attached to a form or an order.',
        'kept' => 'until the browser is closed; the ad click id for 90 days',
    ],
    'popup' => [
        'purpose' => 'The day a popup was closed, so that it does not open again.',
        'kept' => 'by the frequency set',
    ],
    'cart' => [
        'purpose' => 'The id of the cart and the number of items in it.',
        'kept' => '30 days',
    ],
    'customer' => [
        'purpose' => 'The session of a signed-in customer.',
        'kept' => '30 days',
    ],
    'captcha' => [
        'purpose' => 'Keeps robots off the forms; loads only when the visitor touches a form.',
        'kept' => 'as the service says',
    ],
    'newsletter' => [
        'purpose' => 'Handles newsletter subscribers: name and e-mail address.',
        'kept' => 'until unsubscribing',
    ],
    'payment' => [
        'purpose' => 'Online payment: the amount of the order, the customer\'s name, e-mail and billing address.',
        'kept' => 'as the service says',
    ],
    'invoice' => [
        'purpose' => 'Issuing invoices: the customer\'s name, address, tax number and the items of the order.',
        'kept' => '8 years (accounting law)',
    ],
    'pickup' => [
        'purpose' => 'Choosing a parcel point and delivering the parcel: name, address, phone number, email address. The map of the carrier loads only on click.',
        'kept' => 'as the service says',
    ],
    'video' => [
        'purpose' => 'Playing a YouTube, Vimeo, TikTok, Facebook or Instagram video; loads only on the play button.',
        'kept' => 'as the service says',
    ],
    'podcast' => [
        'purpose' => 'Playing a podcast; loads only on the “Load the player” button.',
        'kept' => 'as the service says',
    ],
    'background_video' => [
        'purpose' => 'A YouTube video behind a part of a page; loaded only after marketing cookies are accepted, or on its play button.',
        'kept' => 'as the service says',
    ],
    'map' => [
        'purpose' => 'Showing a map from Google or OpenStreetMap; loads only on the “Load the map” button.',
        'kept' => 'as the service says',
    ],
    'password' => [
        'purpose' => 'Remembers that a password-protected page was opened.',
        'kept' => 'until the browser is closed',
    ],
];
