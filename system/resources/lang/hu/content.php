<?php

declare(strict_types=1);

return [
    'filters' => [
        'too_many' => 'Listánként legfeljebb :max szűrő menthető. Törölj egyet, amelyik már nem kell.',
    ],
    'yes' => 'igen',
    'no' => 'nem',
    'deleted' => '(törölt)',
    'title' => 'Cím',
    'slug' => 'URL-részlet',
    'parent' => 'Szülő',
    'published_at' => 'Közzététel ideje',
    'expires_at' => 'Lejárat',
    'expiry_redirect' => 'Lejárat utáni cím',
    'access_otherwise' => '„Ha nem teljesül” cím',
    // Accounts of modules, in the display conditions.
    'accounts' => [
        'customer' => 'Bolt vevője',
    ],
    'expires_in_past' => 'A lejárat ideje a jövőben legyen.',
    'copy_title' => ':title (másolat)',
    'replace_search' => 'keresett szöveg',
    'replace_with' => 'csere',
    'replaced' => ':count bejegyzésben megtörtént a csere.',
    'replace_locked' => 'Kimaradt, mert éppen szerkesztik: :titles.',
    'duplicated' => 'A másolat elkészült, piszkozatként.',

    'all_content' => 'Minden tartalom',
    'all_entries' => 'Minden jog az összes tartalomtípushoz (a később hozzáadottakhoz is)',
    'all_terms' => 'Az összes kategória és címke kezelése (a később hozzáadottaké is)',
    'taxonomies' => 'Kategóriák és címkék',
    'manage_terms' => ':name kezelése',
    'actions' => [
        'view' => 'Megtekintés',
        'create' => 'Létrehozás',
        'edit' => 'Saját szerkesztése',
        'edit_others' => 'Mások tartalmának szerkesztése',
        'publish' => 'Közzététel',
        'delete' => 'Törlés',
    ],

    'saved' => 'Elmentettük.',
    'saved_draft' => 'A piszkozatot elmentettük.',
    'saved_scheduled' => 'Elmentettük, a megadott időpontban jelenik meg.',
    'bulk_publish' => 'Közzétettük.',
    'bulk_draft' => 'Piszkozatba tettük.',
    'pinned' => 'Kitűzve a kezdőlapra.',
    'unpinned' => 'Levéve a kezdőlapról.',
    'bulk_noindex' => 'Elrejtettük a keresők elől.',
    'bulk_index' => 'Újra megjelenhet a keresőkben.',
    'bulk_trash' => 'A lomtárba tettük.',
    'bulk_restore' => 'Visszaállítottuk, piszkozatként.',
    'bulk_delete' => 'Véglegesen töröltük.',
    'revision_restored' => 'A korábbi változatot visszaállítottuk.',
    'term_saved' => 'Elmentettük.',
    'term_deleted' => 'Töröltük.',
    'reindex_started' => 'Az újraépítés elindult a háttérben. Néhány perc múlva lesz kész.',

    'errors' => [
        'has_children' => 'A(z) „:title” alatt más oldalak is vannak. Előbb helyezd át vagy töröld azokat.',
        'bad_parent' => 'Ez a szülő nem választható.',
        'own_child' => 'Egy oldal nem kerülhet saját maga alá.',
        'long_path' => 'A teljes webcím túl hosszú. Rövidítsd az URL-részletet.',
        'unknown_type' => 'A(z) „:type” tartalomtípus definíciója hiányzik vagy hibás.',
        'locked' => ':name éppen szerkeszti ezt a bejegyzést, ezért nem mentettük el. Átveheted tőle a szerkesztést.',
        'incomplete' => 'A(z) „:title” nem tehető közzé, mert hiányzik egy kötelező mezője. Nyisd meg, és töltsd ki.',
    ],
    'menus' => [
        'added' => 'Hozzáadtuk a(z) „:menu” menühöz.',
        'too_many' => 'Egy menüben legfeljebb :max pont lehet.',
        'too_deep' => 'A menü legfeljebb :max szint mély lehet.',
        'invalid_item' => 'A(z) „:label” menüpont hibás: hiányzik a célja vagy a felirata.',
        'saved' => 'A menüt elmentettük.',
    ],
];
