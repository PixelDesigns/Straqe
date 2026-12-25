<?php

declare(strict_types=1);

// The Events module in the admin (M16.1).
return [
    'sources' => ['when' => 'Mikor (a következő alkalom)', 'place' => 'Hol', 'info' => 'Az esemény adatai', 'program' => 'Program'],
    'lists' => ['upcoming' => 'Közelgő események', 'past' => 'Lezajlott események', 'all' => 'Minden esemény', 'next' => 'A következő esemény'],
    'card' => ['title' => 'Események', 'note' => 'esemény a következő 30 napban', 'now' => 'Most zajlik'],
    'columns' => [
        'title' => 'Cím',
        'date' => 'Nap',
        'start' => 'Kezdete',
        'end' => 'Vége',
        'text' => 'Leírás',
        'place' => 'Helyszín',
        'online' => 'Online cím',
        'speakers' => 'Előadók',
        'track' => 'Sáv',
        'badge' => 'Címke',
        'color' => 'Szín',
        'note' => 'Megjegyzés',
    ],
    'errors' => [
        'no_title' => 'Nincs „Cím” oszlop a fájl első sorában.',
        'cell' => 'A(z) :row. sorban a „:column” oszlop értéke nem jó: :value',
        'row_title' => 'A(z) :row. sorban nincs cím.',
        'empty' => 'Nincs beolvasható sor a fájlban.',
        'too_many' => 'Legfeljebb :max tétel lehet egy programban.',
    ],
];
