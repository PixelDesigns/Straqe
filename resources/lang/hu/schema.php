<?php

declare(strict_types=1);

return [
    'bad_json' => 'A fájl nem érvényes JSON. Gyakori ok egy hiányzó vagy felesleges vessző. (:reason)',
    'not_an_object' => ':at: itt egy objektumnak kell állnia, kapcsos zárójelek között.',
    'not_a_list' => ':at: itt egy listának kell állnia, szögletes zárójelek között.',
    'not_a_string' => ':at: itt szövegnek kell állnia, idézőjelek között.',
    'not_a_boolean' => ':at: csak true vagy false lehet, idézőjel nélkül.',
    'not_a_number' => ':at: csak szám lehet, idézőjel nélkül.',
    'not_allowed' => ':at: nem megengedett érték. Lehetséges: :allowed.',
    'missing' => ':at: hiányzik vagy üres.',
    'unknown_setting' => ':at: ismeretlen beállítás. Ellenőrizd, nincs-e elírva.',
    'bad_key' => ':at: kisbetűvel kezdődjön, és csak ékezet nélküli kisbetűt, számot, kötőjelet és aláhúzást tartalmazzon (legfeljebb 40 karakter).',
    'key_is_not_file_name' => 'A key értéke („:key”) egyezzen meg a fájl nevével (:file).',
    'bad_prefix' => ':at: perjellel kezdődjön, és csak ékezet nélküli kisbetűt, számot és kötőjelet tartalmazzon, például /referenciak.',
    'bad_field_key' => ':at: kisbetűvel kezdődjön, és csak ékezet nélküli kisbetűt, számot és aláhúzást tartalmazzon.',
    'duplicate_field' => ':at: ilyen kulcsú mező már van ezen a szinten.',
    'long_field_key' => ':at: a kulcs a szülőmezőkkel együtt legfeljebb :max karakter lehet.',
    'unknown_field_type' => ':at: ismeretlen mezőtípus: „:type”. Lehetséges: :known.',
    'no_sub_fields' => ':at: legalább egy almező kell.',
    'unexpected_sub_fields' => ':at: a(z) „:type” típusnak nem lehetnek almezői.',
    'not_indexable' => ':at: a(z) „:type” típus nem indexelhető.',
    'indexed_in_repeater' => ':at: ismétlődő mezőn belül nem lehet indexelt mező.',
    'mixed_repeater' => ':at: ismétlődő mezőn belül nem térhet el a jogosultság. Az ismétlődő mezőnél add meg.',
    'bad_options' => ':at: legalább egy választási lehetőség kell, "kulcs": "Felirat" formában.',
    'no_relation_target' => ':at: add meg a kapcsolható tartalomtípusok listáját, például ["page"].',
    'no_taxonomy' => ':at: add meg a taxonómia kulcsát.',
    'unknown_taxonomy' => 'taxonomies: nincs ilyen (vagy hibás) taxonómia: „:key”.',
    'unknown_relation_target' => ':at: nincs ilyen (vagy hibás) tartalomtípus: „:key”.',
    'unknown_terms_target' => ':at: nincs ilyen (vagy hibás) taxonómia: „:key”.',
    'taxonomy_twice' => ':at: a(z) „:key” taxonómia a típus taxonomies listájában is szerepel. Csak az egyik helyen legyen.',
];
