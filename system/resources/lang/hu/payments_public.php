<?php

declare(strict_types=1);

// Paying online: on the pages of the shop, the forms and the bookings.
return [
    'gateways' => [
        'barion' => 'Barion',
        'simplepay' => 'SimplePay (bankkártya)',
        'stripe' => 'Stripe (bankkártya)',
        'revolut' => 'Revolut (bankkártya, Apple Pay, Google Pay)',
        'paypal' => 'PayPal',
        'mollie' => 'Mollie (bankkártya, iDEAL, Bancontact és más)',
    ],
    'refunded' => 'Az összeget visszatérítettük.',
    'next' => 'Tovább',
    'method' => 'Fizetési mód',
    'title' => 'Fizetés',
    'due' => 'Fizetendő: :total.',
    'error' => 'A fizetési oldal most nem érhető el. Az adataid megvannak, próbáld újra néhány perc múlva.',
    'test' => 'Teszt üzemmód: valódi fizetés nem történik.',
    'button' => 'Fizetek most',
    'paid' => 'Sikeres fizetés, köszönjük!',
    'id' => ':name, tranzakcióazonosító: :id',
    'authorized' => 'Sikeres fizetés, köszönjük! A szolgáltató végleges visszaigazolása néhány percen belül megérkezik, erről levelet küldünk.',
    'processing' => 'A fizetést elindítottad, a visszaigazolására várunk. Amint megérkezik, levélben értesítünk; addig ne fizess újra.',
    'failed' => "Sikertelen fizetés.\n:name, tranzakcióazonosító: :id\nKérjük, ellenőrizd a megadott adatokat. Ha mindent helyesen adtál meg, a visszautasítás okáról a kártyádat kibocsátó bank tud felvilágosítást adni.",
    'cancelled' => 'Megszakítottad a fizetést. Nem történt terhelés.',
    'expired' => 'Lejárt a fizetésre adott idő. Nem történt terhelés.',
    'unfinished' => 'A fizetés még nem fejeződött be.',
    'simplepay_logo' => 'SimplePay vásárlói tájékoztató',
    // What the provider gets of a form or a booking.
    'data' => [
        'barion' => 'a fizetés megnevezését és összegét',
        'simplepay' => 'név, e-mail-cím, a fizetés azonosítója és összege',
        'stripe' => 'a fizetés megnevezését és összegét',
        'revolut' => 'a fizetés nevét és összegét',
        'paypal' => 'a fizetés nevét és összegét',
        'mollie' => 'a fizetés nevét és összegét',
    ],
    // Barion's and SimplePay's own required texts.
    'statements' => [
        'barion' => 'A fizetés a Barion oldalán történik, a bankkártyád adatai hozzánk nem jutnak el. Neki a nevedet, az e-mail-címedet és :data adjuk át. A szolgáltatást nyújtó Barion Payment Zrt. a Magyar Nemzeti Bank felügyelete alatt álló intézmény, engedélyének száma: H-EN-I-1064/2013.',
        'simplepay' => "A fizetés indításával elfogadom az adattovábbítási nyilatkozatot:\nTudomásul veszem, hogy a(z) :company (:seat) adatkezelő által a(z) :site felhasználói adatbázisában tárolt alábbi személyes adataim átadásra kerülnek a SimplePay Zrt., mint adatfeldolgozó részére. Az adatkezelő által továbbított adatok köre az alábbi: :data.\nAz adatfeldolgozó által végzett adatfeldolgozási tevékenység jellege és célja a SimplePay Adatkezelési tájékoztatóban, az alábbi linken tekinthető meg: https://simplepay.hu/adatkezelesi-tajekoztatok/",
        'stripe' => 'A fizetés a Stripe oldalán történik, a bankkártyád adatai hozzánk nem jutnak el. Neki az e-mail-címedet és :data adjuk át.',
        'revolut' => 'A Revolut oldalán fizetsz, a kártyaadataid nem jutnak el hozzánk. Az e-mail-címedet és :data továbbítjuk.',
        'paypal' => 'A PayPal oldalán fizetsz, a kártya- és számlaadataid nem jutnak el hozzánk. Továbbítjuk :data.',
        'mollie' => 'A Mollie oldalán fizetsz, a kártya- és számlaadataid nem jutnak el hozzánk. Továbbítjuk :data.',
    ],
];
