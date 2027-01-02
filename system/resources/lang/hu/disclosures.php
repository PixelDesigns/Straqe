<?php

declare(strict_types=1);

// What the site keeps in a browser and which services get data (Core\Privacy\Disclosures).
return [
    'basis' => [
        'interest' => 'Jogos érdek (süti és azonosító nélkül; kikapcsolható)',
        'necessary' => 'Szükséges (hozzájárulás nélkül)',
        'statistics' => 'Statisztikai hozzájárulás',
        'marketing' => 'Marketing-hozzájárulás',
        'action' => 'A látogató saját lépésére',
        'contract' => 'A szerződés teljesítése, jogi kötelezettség',
    ],
    'tablet' => [
        'purpose' => 'Hogy a látogató iPadet használ (a böngészője Macnek mondja magát). Csak ott kerül be, ahol a megjelenítés a rendszertől függ.',
        'kept' => '1 év',
    ],
    'theme' => [
        'purpose' => 'Ha a látogató a kapcsolóval világos vagy sötét módot választott, ezt jegyzi meg.',
        'kept' => 'amíg a látogató nem törli',
    ],
    'consent' => [
        'purpose' => 'A sütikről hozott választás megjegyzése. Ha elfogadtál valamit, egy véletlen szám is van benne, amellyel a hozzájárulás igazolható.',
        'kept' => '6 hónap',
    ],
    'ga4' => [
        'purpose' => 'Google Analytics: látogatottsági statisztika (Google Ireland Ltd.).',
        'kept' => 'legfeljebb 2 év',
    ],
    'gtm' => [
        'purpose' => 'Google Tag Manager: a benne beállított mérő- és hirdetési címkék betöltése (Google Ireland Ltd.).',
        'kept' => 'a címkéktől függ',
    ],
    'pixel' => [
        'purpose' => 'Meta Pixel: hirdetések mérése és célzása (Meta Platforms Ireland Ltd.).',
        'kept' => '3 hónap',
    ],
    'measured' => [
        'purpose' => 'Mely vásárlásokat jelentettük már a mérőkódoknak, hogy egy se számítson kétszer.',
        'kept' => 'a hozzájárulás visszavonásáig, legfeljebb 30 vásárlás',
    ],
    'lead' => [
        'purpose' => 'Honnan érkezett a látogató (kampány, hivatkozó oldal), egy űrlaphoz vagy rendeléshez csatolva.',
        'kept' => 'a böngésző bezárásáig; a hirdetés-azonosító 90 napig',
    ],
    'popup' => [
        'purpose' => 'Egy felugró ablak bezárásának napja, hogy ne nyíljon meg újra.',
        'kept' => 'a beállított gyakoriság szerint',
    ],
    'cart' => [
        'purpose' => 'A kosár azonosítója és a benne lévő tételek száma.',
        'kept' => '30 nap',
    ],
    'customer' => [
        'purpose' => 'A belépett vevő munkamenete.',
        'kept' => '30 nap',
    ],
    'captcha' => [
        'purpose' => 'Robotok kiszűrése az űrlapokon; csak akkor töltődik be, amikor a látogató az űrlaphoz nyúl.',
        'kept' => 'a szolgáltató szerint',
    ],
    'newsletter' => [
        'purpose' => 'Hírlevél-feliratkozók kezelése: név és e-mail-cím.',
        'kept' => 'a leiratkozásig',
    ],
    'payment' => [
        'purpose' => 'Online fizetés: a rendelés összege, a vevő neve, e-mail-címe és számlázási címe.',
        'kept' => 'a szolgáltató szerint',
    ],
    'invoice' => [
        'purpose' => 'Számla kiállítása: a vevő neve, címe, adószáma és a rendelés tételei.',
        'kept' => '8 év (számviteli kötelezettség)',
    ],
    'pickup' => [
        'purpose' => 'Csomagpont választása és a csomag kézbesítése: név, cím, telefonszám, e-mail-cím. A szolgáltató térképe csak kattintásra töltődik be.',
        'kept' => 'a szolgáltató szerint',
    ],
    'video' => [
        'purpose' => 'YouTube-, Vimeo-, TikTok-, Facebook- vagy Instagram-videó lejátszása; csak a lejátszás gombra töltődik be.',
        'kept' => 'a szolgáltató szerint',
    ],
    'podcast' => [
        'purpose' => 'Podcast lejátszása; csak a „Lejátszó betöltése” gombra töltődik be.',
        'kept' => 'a szolgáltató szerint',
    ],
    'background_video' => [
        'purpose' => 'YouTube-videó egy oldalrész háttereként; csak a marketing sütik elfogadása után vagy a lejátszás gombra töltődik be.',
        'kept' => 'a szolgáltató szerint',
    ],
    'map' => [
        'purpose' => 'Térkép megjelenítése a Google vagy az OpenStreetMap oldaláról; csak a „Térkép betöltése” gombra töltődik be.',
        'kept' => 'a szolgáltató szerint',
    ],
    'password' => [
        'purpose' => 'Jelszóval védett oldal megnyitásának megjegyzése.',
        'kept' => 'a böngésző bezárásáig',
    ],
    'kept' => 'Meddig marad meg',
    'why' => 'Mikor kerül oda',
    'open' => 'Sütibeállítások megnyitása',
    'scopes' => ['all' => 'Sütik és külső szolgáltatások', 'storage' => 'Csak a sütik'],
    'groups' => ['storage' => 'Sütik és a böngésző tárolója', 'services' => 'Külső szolgáltatások', 'own' => 'Saját mérés, süti nélkül'],
    'clarity' => [
        'purpose' => 'Microsoft Clarity: hogyan használják a látogatók az oldalt, hőtérképpel és képernyő-visszajátszással (Microsoft).',
        'kept' => 'a szolgáltató szerint, jellemzően 1 év',
    ],
    'hotjar' => [
        'purpose' => 'Hotjar / Contentsquare: hogyan használják a látogatók az oldalt, hőtérképpel és képernyő-visszajátszással (Contentsquare).',
        'kept' => 'a szolgáltató szerint, jellemzően 1 év',
    ],
    'tiktok' => [
        'purpose' => 'TikTok Pixel: hirdetések mérése és célzása (TikTok).',
        'kept' => '13 hónap az utolsó használattól',
    ],
    'linkedin' => [
        'purpose' => 'LinkedIn Insight Tag: hirdetések mérése és célzása (LinkedIn).',
        'kept' => '7 naptól 1 évig',
    ],
    'custom' => [
        'name' => 'Egyéb mérőkód',
        'purpose' => 'A webhely saját mérő- vagy hirdetési kódja.',
        'kept' => 'a szolgáltató szerint',
    ],
    'events' => ['all' => 'mindent elfogadott', 'some' => 'egy részét fogadta el', 'refused' => 'elutasította', 'withdrawn' => 'visszavonta'],
    // The columns of the consents' list (ConsentLog).
    'log' => ['Időpont', 'Azonosító', 'Korábbi azonosító', 'Választás', 'Statisztika', 'Marketing', 'Nyelv', 'Változat', 'A sáv címe', 'A sáv szövege', 'Mire kért hozzájárulást', 'Felsorolt sütik'],
    'visits' => [
        'name' => 'Saját látogatottság-mérés',
        'purpose' => 'Melyik oldalt hányszor nyitották meg, és honnan érkeztek a látogatók. Csak napi összesítés készül: nincs süti, nincs látogatói azonosító, az IP-címet nem tároljuk.',
        'kept' => '25 hónap',
    ],
    'visits_off' => [
        'purpose' => 'Megjegyzi, hogy a látogató kikapcsolta a saját méréseket.',
        'kept' => 'amíg a látogató vissza nem kapcsolja',
        'do' => 'Ne számoljátok a látogatásaimat',
        'undo' => 'Nem számoljuk a látogatásaidat. Visszakapcsolás',
    ],
];
