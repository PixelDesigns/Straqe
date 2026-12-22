<?php

declare(strict_types=1);

return [
    'usage_blocks' => 'Builder-tartalom',
    'usage_variants' => 'Termékváltozatok',
    'errors' => [
        'type_not_allowed' => 'A(z) „:name” típusa nem tölthető fel. Az engedélyezett típusokat a Beállítások → Médiatár oldalon lehet módosítani.',
        'developer_only' => 'SVG-t és betűtípust csak fejlesztő tölthet fel.',
        'empty' => 'A(z) „:name” üres fájl.',
        'too_big' => 'A(z) „:name” nagyobb, mint :max MB.',
        'content_mismatch' => 'A fájl tartalma nem :type, csak a neve. Nem töltöttük fel.',
        'upload_lost' => 'A feltöltés megszakadt. Próbáld újra.',
        'upload_broken' => 'A feltöltés egy része elveszett. Próbáld újra.',
        'too_many_pixels' => 'A kép túl nagy: legfeljebb :max megapixeles lehet.',
        'disk' => 'A fájlt nem sikerült a tárhelyre írni. Lehet, hogy betelt a tárhely.',
        'replace_kind' => 'Csak azonos fajtájú fájlra cserélhető (képet képre, dokumentumot dokumentumra).',
        'missing' => 'Ez a fájl közben törlődött.',
        'folder_missing' => 'Ez a mappa közben törlődött.',
        'own_folder' => 'Egy mappa nem kerülhet önmagába vagy az almappájába.',
        'folder_depth' => 'Legfeljebb :max szint mély mappa hozható létre.',
        'in_use' => 'Ezt a fájlt :count bejegyzés használja. Ha törlöd, ott hiányozni fog.',
    ],
];
