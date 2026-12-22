<?php

declare(strict_types=1);

return [
    'card' => ['title' => 'Hozzászólások', 'note' => 'jóváhagyásra vár'],
    'privacy_label' => 'Hozzászólások',
    'fields' => [
        'name' => 'Név',
        'email' => 'E-mail-cím',
        'body' => 'Hozzászólás',
        'status' => 'Állapot',
    ],
    'status' => [
        'pending' => 'Jóváhagyásra vár',
        'approved' => 'Jóváhagyva',
        'spam' => 'Spam',
    ],
    'done' => [
        'approved' => 'Hozzászólás jóváhagyva.',
        'held' => 'A hozzászólás újra jóváhagyásra vár.',
        'spammed' => 'Spamként megjelölve.',
        'replied' => 'Válasz elküldve.',
        'deleted' => 'Hozzászólás törölve.',
    ],
    'mail' => [
        'new_subject' => 'Új hozzászólás: :title',
        'new_intro' => 'Új hozzászólás érkezett a(z) „:title” bejegyzéshez. Jóváhagyás után jelenik meg.',
        'open' => 'Hozzászólások megnyitása',
        'reply_subject' => 'Válasz érkezett a hozzászólásodra – :site',
        'reply_intro' => ':name válaszolt a hozzászólásodra a(z) „:title” bejegyzésnél:',
        'read' => 'Elolvasom',
        'why' => 'Azért kapod ezt a levelet, mert kérted az értesítést a válaszokról.',
        'unsubscribe' => 'Nem kérek több értesítést',
    ],
    'unsubscribed' => [
        'title' => 'Leiratkozás',
        'text' => 'Erről a hozzászólásodról nem küldünk több értesítést.',
        'unknown' => 'Ez a leiratkozó link már nem érvényes.',
        'home' => 'Vissza a kezdőlapra',
    ],
];
