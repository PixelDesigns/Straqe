<?php

declare(strict_types=1);

// The document library in the admin (M18).
return [
    'sources' => ['version' => 'Verzió', 'released' => 'Kiadás napja', 'file' => 'Fájltípus és méret', 'valid_until' => 'Érvényes eddig', 'box' => 'Letöltés doboz', 'history' => 'Korábbi verziók'],
    'lists' => ['all' => 'Minden dokumentum', 'category' => 'Kategória', 'type' => 'Típus', 'product' => 'A termékhez tartozók (termékoldalon)'],
    'columns' => ['version' => 'Verzió', 'access' => 'Ki láthatja', 'until' => 'Érvényes eddig', 'downloads' => 'Letöltés'],
    'access' => ['all' => 'Mindenki', 'signed_in' => 'Bejelentkezettek', 'people' => 'Kiválasztott emberek', 'users' => 'Admin felhasználók', 'link' => 'Csak lejáró linkkel', 'buyers' => 'Vásárlók'],
    'no_file' => 'Nincs fájl',
    'expired' => 'lejárt',
    'emails' => 'E-mail-címek',
    'days' => 'Érvényesség napokban',
    'privacy' => 'Dokumentumok (visszaigazolás, linkek)',
    'readers' => ['read' => 'Elolvasta', 'link' => 'Lejáró link', 'name' => 'Név', 'email' => 'E-mail-cím', 'note' => 'Megjegyzés', 'language' => 'Nyelv', 'when' => 'Időpont'],
    'expiry' => ['subject' => 'Lejáró dokumentumok', 'text' => 'Ezek a dokumentumok hamarosan lejárnak, vagy már lejártak. Tölts fel új verziót, vagy módosítsd az érvényességüket.', 'card' => 'Lejáró dokumentumok', 'note' => 'lejárt, vagy 30 napon belül lejár'],
    'shop' => ['privacy' => 'Értesítés új dokumentumverzióról'],
    'gaps' => ['product' => 'Termék', 'type' => 'Dokumentumtípus', 'reason' => 'Mi a gond', 'missing' => 'Hiányzik', 'expired' => 'Lejárt'],
    'errors' => [
        'no_files' => 'Adj hozzá legalább egy fájlt, és válaszd ki a nyelvét.',
        'same_language' => 'Egy verzióban nyelvenként csak egy fájl lehet.',
    ],
];
