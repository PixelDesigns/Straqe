<?php

declare(strict_types=1);

return [
    'errors' => [
        'bad_template' => 'Ez a sablon nem ehhez a tartalomtípushoz való, vagy időközben törölték. Töltsd újra az oldalt.',
        'no_poster' => 'A szolgáltató nem adott képet ehhez a videóhoz.',
        'too_many' => 'Egy oldalon legfeljebb :max elem lehet.',
        'too_deep' => 'Az elemek legfeljebb :max szint mélyen ágyazhatók egymásba.',
        'bad_id' => 'Az elemfa sérült (hibás vagy ismétlődő azonosító). Töltsd újra az oldalt.',
        'unknown_type' => 'Ismeretlen elemtípus: :type.',
        'too_long' => '„:element”: a szöveg túl hosszú.',
        'bad_style' => '„:element”: a(z) :property értéke nem használható: :value',
        'bad_css_id' => '„:element”: a CSS-azonosító betűvel kezdődjön, és csak betűt, számot, kötőjelet és aláhúzást tartalmazzon.',
        'bad_attribute' => '„:element”: a(z) „:name” tulajdonság nem adható meg (eseménykezelő és a rendszer saját tulajdonságai tiltottak).',
        'bad_css' => '„:element”: az egyéni CSS külső fájlt tölt be vagy tiltott részt tartalmaz. Képet csak a médiatárból (/media/…) lehet használni.',
    ],
    'open' => 'Builder',
    'open_help' => 'Az oldal elrendezése elemekből, stílusokkal.',
    'design' => [
        'saved' => 'A design rendszert elmentettük.',
        'class_saved' => 'Az osztályt elmentettük.',
        'class_deleted' => 'Az osztályt töröltük. Az elemekről a következő mentéskor tűnik el.',
        'imported' => 'A design rendszert betöltöttük. A betűtípusfájlokat töltsd fel újra, és válaszd ki őket.',
        'bad_import' => 'Ez nem a Straqe-ból exportált design-fájl.',
        'bad_key' => 'A(z) „:key” név nem használható: kisbetűvel kezdődjön, és csak kisbetűt, számot, kötőjelet tartalmazzon. Egy név csak egyszer szerepelhet.',
        'bad_color' => '„:key”: a(z) :value nem szín.',
        'bad_variable' => '„:key”: a(z) :value nem használható érték.',
        'bad_font' => 'A(z) „:key” betűtípus hibás: a családnév csak betűt, számot, szóközt és kötőjelet tartalmazhat.',
        'bad_class' => 'A(z) „:name” osztálynév nem használható: kisbetűvel kezdődjön, és csak kisbetűt, számot, kötőjelet tartalmazzon.',
        'class_taken' => 'Már van „:name” nevű osztály.',
    ],
    'site_elements' => [
        'problem' => 'A(z) „:key” saját elem nem használható: :problem',
        'bad_key' => 'a mappa neve csak kisbetű, szám és kötőjel lehet (2–40 karakter).',
        'taken' => 'ilyen nevű beépített elem már van.',
        'missing_files' => 'hiányzik a component.json vagy a template.liquid.',
        'bad_json' => 'a component.json hibás, vagy nincs benne „label”.',
        'reserved' => 'a component.json „:name” kulcsát a rendszer adja, nem lehet megadni.',
        'bad_tags' => 'a „tags” csak HTML-címkék listája lehet.',
        'bad_setting' => 'a(z) „:key” beállítás hibás (kulcs, típus vagy választható értékek).',
        'bad_template' => 'a template.liquid hibás: :error',
    ],
    'breadcrumbs' => [
        'sample_parent' => 'Szülőoldal',
        'sample_page' => 'Oldal címe',
    ],
    'dynamic' => [
        'title' => 'Cím',
        'url' => 'Webcím',
        'published_at' => 'Közzététel dátuma',
        'author' => 'Szerző',
        'excerpt' => 'Kivonat (a szöveg eleje)',
        'list_title' => 'A lista címe (pl. Referenciák, vagy a kategória neve)',
        'description' => 'Leírás (a kategória vagy címke leírása)',
    ],
];
