# Tartalomtípusok és mezők

Új tartalomtípust kétféleképpen lehet felvenni, kódot egyikhez sem kell írni:

- **az adminból**, a Típusszerkesztő modullal (lásd lent);
- **JSON-fájllal**, ha a típus a webhely fájljaival együtt utazik. A fájl mentése után a típus azonnal megjelenik az adminban.

## Az adminból: a Típusszerkesztő (D-185)

Kikapcsolva érkező modul (Kezdőlap vagy Rendszer → Modulok). Bekapcsolva a **Tartalomtípusok** oldalon jelenik meg, a `developer.schema` joggal.

- **Új tartalomtípus, új taxonómia:** név, azonosító, webcím, ikon, működés, mezők. A csoport és az ismétlődő mező almezőket kap.
- **Meglévő típus** (a rendszeré, egy modulé vagy a `site/` mappáé): csak új mező és taxonómia adható hozzá, a többi beállítása nem írható át. A builder saját típusai (fejléc, sablonok) nem szerkeszthetők.
- **Mentés után kötött:** a típus és a mezők azonosítója, és a mező típusa. Kivétel: rövid és hosszabb szöveg között lehet váltani.
- **Webcím változása:** a bejegyzések új címet kapnak, a régiek átirányítanak. Nem lehet a rendszer, egy másik lista vagy egy oldal címe.
- **Törlés:** mezőnél megmondja, hány elemnél van kitöltve. Típus csak tartalom nélkül törölhető, és ha más mező nem hivatkozik rá.
- **Átvitel:** a Letöltés `straqe-types.json` fájlt ad (csak a típusok és a mezők, tartalom nélkül), a Beolvasás a kijelölteket veszi át: vagy mindet, vagy hiba esetén egyiket sem.

A definíciók a `storage/app/private/content-types` mappában vannak, ugyanabban a formában, mint a lenti fájlok. A mentésbe bekerülnek. A sorrend: rendszer, modulok, `site/`, végül ezek.

## Fájlból

```
site/schema/
├── content-types/    egy fájl = egy tartalomtípus, például referencia.json
└── taxonomies/       egy fájl = egy taxonómia, például iparag.json
```

Telepített oldalon ugyanez a `site/definitions/` mappában van (`site/definitions/schema/content-types/…`), mert ott a `site/` a webhely minden saját fájljáé.

Ha valami hibás, az **Admin → Rendszer → Tartalomtípusok** oldal megmondja, melyik fájlban és hol. A hibás típus kimarad, a többi működik tovább.

## Legegyszerűbb példa

`site/schema/content-types/munkatars.json`

```json
{
    "key": "munkatars",
    "label": { "singular": "Munkatárs", "plural": "Munkatársak" },
    "icon": "users",
    "url": { "prefix": "/csapat" },
    "fields": [
        { "key": "beosztas", "type": "text", "label": "Beosztás", "required": true },
        { "key": "bemutatkozas", "type": "richtext", "label": "Bemutatkozás" }
    ]
}
```

A `key` egyezzen meg a fájl nevével.

## A típus beállításai

| Beállítás | Jelentés | Ha kimarad |
|---|---|---|
| `key` | egyedi kulcs, később ne változtasd meg | kötelező |
| `label.singular`, `label.plural` | felirat egyes és többes számban | kötelező |
| `icon` | menüikon, lásd lent | `file-text` |
| `hierarchical` | lehet-e szülője, és rendezhető-e fában | `false` |
| `public` | van-e webcíme | `true` |
| `url.prefix` | a webcím eleje | `/` |
| `supports` | `revisions`, `scheduling`, `author`, `password`, `builder` (a fejlesztő builderrel rakhatja össze) | `["revisions"]` |
| `taxonomies` | az oldalsávban választható taxonómiák | nincs |
| `fields` | a mezők | nincs |
| `access` | egyetlen jog minden művelethez (pl. `developer.builder`); ilyenkor a típus nem jelenik meg a szerepkörök jogai között | nincs |
| `menu` | egy modul menüszekciójának kulcsa (pl. `templates`), ahová a típus listája kerül | saját almenü |

**Kétnyelvű feliratok.** Az admin magyarul és angolul is használható, ezért minden felirat (`label.singular`, `label.plural`, a mezők, csoportok, lehetőségek felirata és a `help`) lehet egyetlen szöveg vagy nyelvenként egy: `"label": { "hu": "Beosztás", "en": "Position" }`. Az egyetlen szöveget mindenki látja; ha egy nyelv hiányzik, az angol, annak híján az első jelenik meg. Minta: `site.example/schema`.

Ikonok: `file-text`, `newspaper`, `briefcase`, `wrench`, `users`, `star`, `heart`, `house`, `building`, `map-pin`, `calendar`, `image`, `video`, `book-open`, `folder`, `graduation`, `handshake`, `megaphone`, `quote`, `package`, `shopping-bag`, `utensils`, `circle-help`, `tag`, `mail`.

## Minden mező közös beállításai

| Beállítás | Jelentés | Ha kimarad |
|---|---|---|
| `key`, `type`, `label` | kulcs, típus, felirat | kötelező |
| `help` | segítő szöveg a mező alatt | nincs |
| `required` | közzétételhez kötelező (piszkozat nélküle is menthető) | `false` |
| `default` | új bejegyzés kezdőértéke | üres |
| `editable_by` | `client`: az ügyfél is szerkeszti; `developer`: csak a fejlesztő látja | `client` |
| `indexed` | oszlopként megjeleníthető és rendezhető a listában | `false` |
| `width` | `full`, `half` vagy `third` | `full` |

## Mezőtípusok

| Típus | Saját beállításai | Indexelhető |
|---|---|---|
| `text` | `max` | igen |
| `textarea` | `max` | nem |
| `richtext` | – | nem |
| `number` | `min`, `max`, `step` | igen |
| `toggle` | – | igen |
| `select` | `options` (`{ "kulcs": "Felirat" }`), `multiple` | igen |
| `date`, `datetime` | – | igen |
| `time` | – (óra és perc dátum nélkül) | nem |
| `email`, `url` | – | igen |
| `link` | – (belső bejegyzés vagy webcím, felirat, új lap) | nem |
| `color` | – | nem |
| `media` | `multiple`, `accept` (`image`, `video`, `audio`, `document`) | nem |
| `relation` | `to` (típusok listája), `also` (más modul típusai: csak akkor számítanak, ha a modul be van kapcsolva), `multiple` | nem |
| `terms` | `taxonomy`, `multiple` | nem |
| `content_types` | `multiple` (a site nyilvános tartalomtípusai közül választ, pl. hol jelenjen meg egy fejléc) | igen |
| `group` | `fields` | az almezői igen |
| `repeater` | `fields`, `min_items`, `max_items` | nem |

A `media` mező a médiatárból választ, és feltölteni is lehet belőle. Az `accept` szűkíti, milyen fájl választható (például `["image"]`); üresen bármilyen. A mező az azonosítókat tárolja, így egy kicserélt fájl mindenhol frissül, egy törölt pedig a következő mentéskor kiesik.

## Képméretek (`site/config/media.json`)

A feltöltött képekből a rendszer a háttérben elkészíti az itt megadott méreteket, az eredeti formátumban és WebP-ben, AVIF-ben is, ha a szerver tudja. Ha a fájl hiányzik, az alábbi értékek érvényesek:

```json
{
    "max_dimension": 2560,
    "formats": ["webp", "avif"],
    "quality": { "jpg": 82, "png": 90, "webp": 80, "avif": 60 },
    "sizes": {
        "thumbnail": { "width": 400, "height": 400, "crop": true },
        "small": { "width": 640 },
        "medium": { "width": 1024 },
        "large": { "width": 1600 },
        "xlarge": { "width": 2400 }
    }
}
```

- `max_dimension`: ennél nagyobb eredeti képet a rendszer lekicsinyít.
- `crop: true`: pontosan ekkora lesz, a fókuszpont körül kivágva. Enélkül a kép arányos marad, és legfeljebb ekkora.
- A `thumbnail` méret mindig létezik, mert az admin rácsnézete ezt használja. A méretei átírhatók.
- A kép saját méreténél nagyobb arányos méret nem készül.
- Módosítás után a Rendszer → Rendszerállapot oldal jelzi, ha a fájl hibás. A már feltöltött képek a régi méretekkel maradnak.

## Beépített típus bővítése

A `page` (Oldal) és a `post` (Bejegyzés) a magban van. Ha a `site/` mappában is van `page.json`, akkor annak beállításai felülírják a beépítettet, az új mezői pedig a végére kerülnek. Elég azt megadni, ami eltér:

```json
{
    "fields": [
        { "key": "alcim", "type": "text", "label": "Alcím" }
    ]
}
```

## Kész típusok: Referenciák és Szolgáltatások

Két modul, amely alapból ki van kapcsolva (Kezdőlap vagy Rendszer → Modulok): a `project` (`/referenciak`, `industry` iparágakkal) és a `service` (`/szolgaltatasok`, hierarchikus). A `site/` mappából ugyanúgy bővíthetők, mint a `page`. Ha a webhelynek már van saját, bekapcsolt típusa ugyanazon a címen, az marad, a modulé nem jelenik meg.

Az **Események** modul két típusa: `event` (`/esemenyek`, `event_category` kategóriákkal) és `speaker` (előadók).

A **Dokumentumtár** modul típusa: `document` (`/dokumentumok`, `document_category` kategóriákkal és `document_type` típusokkal); a fájljai nem mezők, hanem verziók (`docs/DOCUMENTS.md`).

## Kikapcsolás

Egy típus a Rendszer → Modulok oldalon kikapcsolható, a fájl törlése nélkül. Kikapcsolva eltűnik a menüből, a címei 404-et adnak, de a bejegyzései megmaradnak. A Bejegyzés a Blog modulhoz tartozik, az Oldal a rendszeré, ezek ott nem szerepelnek típusként.

## Későbbi módosítás

- **Új mező:** bármikor felvehető, a régi bejegyzésekben üres lesz.
- **Mező törlése:** az értéke az adott bejegyzés következő mentésekor törlődik. Az előzményekben megmarad.
- **`indexed` bekapcsolása vagy új `url.prefix`:** utána indítsd el az **Újraépítést** a Tartalomtípusok oldalon.
- **A `key` átnevezése:** a régi tartalom nem vándorol át magától. Előtte készíts mentést, és a régi adatokat migrációval vidd át.
- **A fájl törlése:** a tartalom megmarad az adatbázisban, de nem látszik, amíg a fájl vissza nem kerül.
