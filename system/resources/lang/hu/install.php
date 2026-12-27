<?php

declare(strict_types=1);

return [
    'wrong_code' => 'A kód nem egyezik. Másold ki pontosan a fájlból.',
    'requirements_missing' => 'Előbb javítsd a pirossal jelölt pontokat.',
    'failed' => 'A telepítés nem sikerült. A hiba részletei a site/storage/logs mappában vannak. Javítás után innen folytathatod.',
    'finished' => 'A telepítés kész. Lépj be az imént megadott fiókoddal.',
    'not_writable_title' => 'A telepítő nem tud fájlt írni',
    'not_writable_text' => 'A site mappa vagy a benne lévő storage mappa nem írható. Állítsd 755-re a jogosultságukat a cPanel fájlkezelőjében, majd töltsd újra az oldalt.',
    'database_errors' => [
        'access_denied' => 'Az adatbázis elutasította a belépést. Ellenőrizd a felhasználónevet és a jelszót, és hogy a felhasználó hozzá van-e rendelve az adatbázishoz.',
        'unknown_database' => 'Nincs ilyen nevű adatbázis. A cPanelben a név elején általában ott a fiók neve is, például fiok_cms.',
        'unreachable' => 'Az adatbázis-szerver nem érhető el ezen a címen.',
        'old_version' => 'Ez nem MariaDB, vagy túl régi. MariaDB 10.11 vagy újabb kell.',
        'in_use' => 'Ebben az adatbázisban már van egy telepítés vagy egy másik rendszer. Hozz létre egy üres adatbázist.',
        'other' => 'Nem sikerült kapcsolódni az adatbázishoz. Ellenőrizd az adatokat.',
    ],
    'kind_required' => 'Válaszd ki, milyen weboldal lesz.',
    'kinds' => [
        'blog' => ['name' => 'Blog', 'description' => 'Bejegyzések kategóriákkal és hozzászólásokkal.'],
        'landing' => ['name' => 'Landing page', 'description' => 'Egy kampány vagy termék oldala, egyetlen céllal: űrlappal és felugró ablakkal.'],
        'business' => ['name' => 'Üzleti weboldal', 'description' => 'Egy cég bemutatkozó oldala szolgáltatásokkal, referenciákkal és kapcsolati űrlappal.'],
        'portfolio' => ['name' => 'Portfólió', 'description' => 'Elkészült munkák galériával és kapcsolati űrlappal.'],
        'shop' => ['name' => 'Webshop', 'description' => 'Termékek, kosár, fizetés és szállítás, mellette blog.'],
    ],
];
