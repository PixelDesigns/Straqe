<?php

declare(strict_types=1);

return [
    'maintenance_title' => 'Karbantartás',
    'maintenance_text' => 'Az oldalt éppen frissítjük. Néhány perc múlva újra elérhető.',
    'errors' => [
        'check' => 'A GitHub most nem válaszol. Próbáld újra később.',
        'download' => 'A letöltés megszakadt. Próbáld újra, vagy töltsd fel a csomagot fájlból.',
        'no_release' => 'Nincs újabb verzió.',
        'development' => 'Fejlesztői példányon nem futtatható frissítés.',
        'upload' => 'A feltöltés megszakadt. Válaszd ki újra a fájlt.',
        'disk' => 'Nem sikerült fájlt írni. Valószínűleg elfogyott a tárhely.',
        'not_a_zip' => 'Ez nem érvényes zip fájl, vagy a feltöltés megsérült.',
        'not_a_release' => 'Ez nem a Straqe kiadási csomagja.',
        'unsigned' => 'A csomag nincs aláírva. A kiadási szkriptet azon a gépen futtasd, ahol a kiadási kulcs van.',
        'bad_signature' => 'A csomag aláírása nem érvényes. Nem a te kulcsoddal készült, vagy módosították.',
        'not_newer' => 'A csomag verziója :version, ami nem újabb a mostaninál (:current).',
        'php' => 'Ehhez a verzióhoz PHP :version vagy újabb kell. A cPanelben váltható.',
        'mariadb' => 'Ehhez a verzióhoz MariaDB :version vagy újabb kell.',
        'damaged' => 'A csomag sérült vagy módosított: :file',
        'not_ready' => 'A csomag nincs előkészítve. Töltsd fel újra.',
        'not_replaceable' => 'A rendszer nem tudja lecserélni ennek a mappának a tartalmát: :folder. Ellenőrizd a jogosultságokat. Az oldal nem változott.',
    ],
];
