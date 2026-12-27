<?php

declare(strict_types=1);

// Online payment in the admin.
return [
    'title' => 'Online fizetés',
    'problems' => [
        'twice' => 'Egy beküldésre újabb online fizetés érkezett, pedig már ki volt fizetve vagy vissza volt térítve. Nézd meg, és ha kell, térítsd vissza.',
        'mismatch' => 'Más összeg vagy pénznem érkezett, mint amennyit fizetni kellett. Nem jelöltük kifizetettnek. Ellenőrizd a szolgáltató felületén.',
        'cancelled' => 'A fizetés akkor érkezett meg, amikor a tétel már törölve volt. Térítsd vissza, vagy egyeztess az ügyféllel.',
    ],
    'checked' => 'Megkérdeztük a szolgáltatót.',
    'refund_sent' => 'A visszatérítést elindítottuk.',
    'saved' => 'Az online fizetés beállításait elmentettük.',
    'not_subscribed' => 'Elmentve, de a szolgáltatónál nem sikerült bejegyezni az értesítési címet: :problems. Ellenőrizd a kulcsot és a teszt módot, majd írd be újra a kulcsot.',
    'errors' => [
        'busy' => 'Ezen a fizetésen éppen dolgozik a rendszer. Próbáld újra egy perc múlva.',
        'refund_amount' => 'Legfeljebb ennyit lehet visszatéríteni: :amount.',
        'refund_digits' => 'Ennyi tizedesjeggyel ebben a pénznemben nem lehet fizetni.',
        'price' => 'Az összeg szám legyen, legfeljebb 4 tizedesjeggyel.',
    ],
    'fields' => [
        'payee' => 'Barion-tárca e-mail-címe',
        'merchant' => 'kereskedői azonosító',
        'company' => 'cégnév',
        'seat' => 'székhely',
        'client' => 'Client ID',
        'secret' => 'titkos kulcs',
    ],
    'statuses' => [
        'pending' => 'Fizetésre vár',
        'paid' => 'Kifizetve',
        'refunded' => 'Visszatérítve',
        'unpaid' => 'Nem fizették ki',
    ],
];
