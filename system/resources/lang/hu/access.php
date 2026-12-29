<?php

declare(strict_types=1);

return [
    'steps' => [
        'active' => 'A fiók aktív.',
        'invited' => 'A meghívót még nem fogadta el, ezért nem tud belépni.',
        'disabled' => 'A fiók le van tiltva, ezért nem tud belépni.',
        'ended' => 'A hozzáférése lejárt, az utolsó napja ez volt: :day.',
        'given' => 'Ezt a jogot egyénileg megkapta: „:right”.',
        'taken' => 'Ezt a jogot egyénileg elvették tőle: „:right”.',
        'limited' => 'Csak a kijelölt tartalmakat szerkesztheti, ez a jog viszont a teljes webhelyre vonatkozik: „:right”.',
        'two_factor' => 'A szerepköréhez kötelező a kétlépcsős azonosítás, de még nem állította be. Addig csak a beállító oldalt látja.',
        'everyone' => 'Ezt minden belépett felhasználó látja.',
        'developer' => 'A szerepköre „:role”: a fejlesztő mindent elér.',
        'has_right' => 'A „:role” szerepkörnek megvan ez a joga: „:right”.',
        'has_group' => 'A „:role” szerepkör az egész jogcsoportot megkapta, ebben ez is benne van: „:right”.',
        'no_right' => 'A „:role” szerepkörnek nincs meg ez a joga: „:right”.',
        'developer_only' => 'Ehhez a joghoz csak a fejlesztő fér hozzá: „:right”.',
        'module_off' => 'A(z) „:name” modul ki van kapcsolva, ezért senki nem látja.',
    ],
    'advice' => [
        'module' => 'Kapcsold be a modult a Fejlesztés → Modulok oldalon.',
        'invited' => 'Küldd újra a meghívót a Felhasználók oldalon.',
        'disabled' => 'Engedélyezd a fiókot a Felhasználók oldalon.',
        'ended' => 'Adj meg későbbi napot a felhasználó szerkesztésekor.',
        'person' => 'Nézd meg a Felhasználók → Egyéni jogok oldalán.',
        'two_factor' => 'A következő belépéskor végig kell mennie a beállításon.',
        'role' => 'Add meg a(z) „:role” szerepkörnek ezt a jogot: „:right”, vagy adj a felhasználónak másik szerepkört.',
        'developer_only' => 'Ezt a jogot szerepkörnek nem lehet megadni, csak a Fejlesztő szerepkör tartalmazza.',
    ],
];
