# Többnyelvűség – részletes terv (M7)

**Állapot:** kész (0.9.0), 2026-12-18. A specifikáció 12. fejezetének M7-sorát bontja ki. Döntések (D-089 – D-091):
- a nyelvek címe **előtaggal** készül: az alapnyelv előtag nélkül (`pelda.hu/rolunk`), a többi előtaggal (`pelda.hu/en/about-us`);
- egy fordítás **külön bejegyzés**, a nyelvi változatok össze vannak kötve (mint a Polylangnál);
- **nincs automatikus átirányítás** a böngésző nyelve szerint, csak nyelvváltó és hreflang;
- gépi fordítás (DeepL) **később**, külön lépésben.

Az adatmodell az első naptól kész rá: a `entries` és a `terms` táblában `locale` és `translation_group` van (spec 6.), az útvonal nyelvenként egyedi.

---

## 1. Egyszerű magyarázat

Egy oldalnak lehet magyar, angol, német … változata. Mindegyik külön oldal a saját szövegével, képeivel, SEO-adataival és akár saját elrendezésével, de a rendszer tudja, hogy összetartoznak. Így a nyelvváltó a látogatót ugyanannak az oldalnak a másik nyelvére viszi, és a Google is tudja, melyik változat kinek szól.

A fejlécet, a láblécet, a menüt, a globális szekciókat és az űrlapokat elég egyszer lefordítani: egy angol oldal magától az angol fejlécet, menüt és űrlapot mutatja. Ha valaminek még nincs angol változata, a magyar jelenik meg, így semmi nem törik el fordítás közben.

## 2. Részek

| Rész | Tartalom | Kész, ha |
|---|---|---|
| **M7.1 Nyelvek és fordítások** | Többnyelvűség modul; Beállítások → Nyelvek (alapnyelv, további nyelvek, sorrend); a listákban nyelvszűrő és fordítási állapot; a szerkesztőben Fordítások panel, „Fordítás készítése”; kategóriák, címkék fordítása | Egy oldalnak és egy kategóriának angol fordítása készíthető, a kettő össze van kötve, a listában látszik, mi hiányzik |
| **M7.2 Nyilvános oldal** | Előtagos címek, nyelvenkénti kezdőlap, 404, archívum, kereső, `<html lang>`, hreflang, sitemap nyelvenként, Nyelvváltó elem, a nyilvános felület szövegei (Keresés, lapozás, űrlapüzenetek …) nyelvenként | A `/en/…` címek a fordítást mutatják, a nyelvváltó a fordításra visz, a Google-nek szóló jelölések helyesek |
| **M7.3 Közös elemek** | Fejléc, lábléc, globális szekció, sablon, menü és űrlap nyelvi változata; a menü- és űrlapfordítás; a visszaigazoló e-mail a beküldés nyelvén | Egy angol oldal magától az angol fejlécet, menüt és űrlapot mutatja; ahol nincs fordítás, ott a magyar jelenik meg |

## 3. Nyelvek és fordítások (M7.1)

- **Modul:** `app/Languages`, kikapcsolható (spec 5.5). Kikapcsolva a webhely egynyelvű (az alapnyelvű tartalom látszik, előtag nincs), a fordítások megmaradnak.
- **Beállítások → Nyelvek:** az alapnyelv (`site.locale`, telepítéskor megadva) és a további nyelvek a `locales.php` listájából, sorrenddel (ez a nyelvváltó sorrendje). Egy nyelv kivétele nem töröl semmit, csak elrejti.
- **Listák:** a bejegyzés- és kifejezéslisták fölött nyelvválasztó (alapból az alapnyelv), a sorokban nyelvenként egy jel: ✓ van fordítás (rákattintva megnyílik), + nincs (rákattintva elkészül).
- **Szerkesztő:** a fejlécben a nyelv jelvénye; oldalt **Fordítások** panel: a többi nyelv változata linkként, vagy „Fordítás készítése”.
- **Fordítás készítése:** másolat a célnyelvre, piszkozatként: cím, mezők, builder-tartalom, SEO, kiemelt kép. A kategóriák a célnyelvi fordításukra cserélődnek (ha van), a szülőoldal a szülő fordítására. A webcím a címből készül újra, a célnyelven egyedi. A fordítás saját revíziókkal, saját közzététellel él tovább.
- **Kategóriák, címkék:** ugyanígy fordíthatók, a webcímük nyelvenként egyedi.
- **Jogok:** aki szerkesztheti a típust, fordíthatja is; külön jog nem kell.
- **Médiatár:** az alt szöveg, cím és felirat már most nyelvenként tárolódik (spec 6.); a részletek panelen nyelvenként szerkeszthető lesz.

**Elkészült (2026-12-18):**
- `App\Content\Locales` a tartalomrétegben: az alapnyelv (`site.locale`) és a Nyelvek modul által adott további nyelvek; modul nélkül egy nyelv van.
- Nyelvek modul (`app/Languages`, `config/modules.php`): Beállítások → Nyelvek (`settings.general`): további nyelvek a `locales.php` listájából, sorrenddel (`languages.others`).
- `EntryService::translate()` és `TermService::translate()`: piszkozat-másolat a célnyelvre ugyanabban a `translation_group`-ban (mezők, builder-tartalom, SEO, sablon; a szülő és a kategóriák a célnyelvi fordításukra cserélődnek, ha van); meglévő fordításnál azt adja vissza; naplózva.
- A bejegyzés- és kifejezéslisták nyelvenként (`?locale=en`), fejlécben nyelvváltó, a sorokban a többi nyelv jele (✓ megnyitja, + elkészíti). Új bejegyzés és kifejezés a lista nyelvén jön létre. A szerkesztőben Fordítások panel, a szülőválasztó és a kategóriák a bejegyzés nyelvén.
- A webcím nyelvenként egyedi, a szó a nyelv szabályai szerint készül; a nyelvkódok (`/en`, `/de` …) foglaltak az alapnyelvű címek elején.
- Amíg az M7.2 nincs kész, a nyilvános oldal csak az alapnyelvű tartalmat mutatja (teszt őrzi).

## 4. Nyilvános oldal (M7.2)

- **Címek:** az alapnyelv előtag nélkül, a többi `/{nyelv}/…`. A tárolt `path` előtag nélküli; az előtagot a címkészítés teszi hozzá mindenhol (menü, lista, sitemap, kanonikus cím, átirányítás, gyorsítótár). A régi címek átirányítása nyelvenként működik (`entry_path_history.locale`).
- **Kezdőlap és 404 nyelvenként:** a beállított kezdőlap (és 404-oldal) fordítása; `/en` az angol kezdőlap.
- **Archívum, kategória, kereső:** az adott nyelv bejegyzéseit mutatja (`/en/blog`, `/en/kereses?q=…`). A típusok és taxonómiák címelőtagja egyelőre minden nyelven ugyanaz (nyelvenkénti előtag később).
- **Jelölések:** `<html lang="en">`, a fejlécben `hreflang` minden meglévő fordításra és `x-default` az alapnyelvre; a sitemap nyelvenkénti címekkel és `xhtml:link` alternatívákkal; az `llms.txt` és az RSS nyelvenként.
- **Nyelvváltó elem** a builderben: a nyelvek listája (név, kód vagy zászló nélküli rövidítés), mindegyik az aktuális oldal fordítására mutat, ha nincs, az adott nyelv kezdőlapjára; lenyíló vagy sor. A szerver rajzolja ki (mint a menüt), így a builder és a nyilvános oldal ugyanazt mutatja.
- **Nincs automatikus átirányítás** (D-091): a gyorsítótár változatlanul működik.
- **A nyilvános felület szövegei** (Keresés, lapozás, „Nem található”, jelszókérő, űrlapüzenetek, Vezetéknév/Keresztnév …) nyelvenként nyelvi fájlból: magyar, angol, német készül; a többi nyelv angolra esik vissza.

**Elkészült (2026-12-18):**
- `App\Content\PublicUrls`: minden nyilvános cím innen jön (`to()`, `entry()`, `split()`, `alternates()`); a kezdőlap és a 404 bármely fordítása a nyelve gyökerén van (`/en`). A `Locales::use()/current()` a kérés nyelve: a nyilvános oldal a cím elejéből állítja, az előnézet és a builder a bejegyzés nyelvére.
- A nyilvános oldal nyelvenként: oldal, kezdőlap, 404, archívum (`/en/blog`), kategória, lapozás, kereső (`/en/kereses`), jelszavas oldal, régi címek átirányítása a nyelven belül, a gyorsítótár nyelvenként külön fájl. Kikapcsolt nyelv címei 404-et adnak.
- `<html lang>`, `og:locale` (`en_US`, `de_DE` …), hreflang minden közzétett fordításra és `x-default` az alapnyelvre; a kanonikus cím, a morzsamenü és a schema.org a nyelvi címet használja. A sitemap minden nyelvet tartalmaz `xhtml:link` alternatívákkal. RSS nyelvenként (`/en/blog/feed`).
- A menü pontjai a rajzolás nyelvén lévő fordításra mutatnak (ha van), a lista- és kategóriapontok előtaggal.
- Builder: a sablonok `prefix` változót kapnak (a Kereső elem így küld `/en/kereses`-re), és új **Nyelvváltó** elem (kód, név vagy mindkettő; egymás mellett vagy lenyíló, CSS-sel). A listáját a szerver rajzolja (`LanguageMarkup`, `RenderContext::$languages`), paritásminta: `58-languages`.
- A látogatói szövegek angolul és németül (`resources/lang/en|de/public.php`, `forms.php`); a többi nyelv angolra esik vissza. A nyelvkódok listája a `Locales::NATIVE`-ból jön (nem a nyelvi fájlból, ami angol oldalon nem a magyar).

## 5. Közös elemek (M7.3)

- **Feloldás nyelv szerint (D-092):** a fejléc, a lábléc, a globális szekció és a tartalomtípus-sablon rajzolásakor a rendszer az aktuális nyelvű fordítást veszi, ha van; ha nincs, az eredetit. Így elég egyszer lefordítani őket.
- **Menük:** a `menus` tábla `locale` és `translation_group` oszlopot kap; a Menü elem az aktuális nyelvű fordítást mutatja. Menüfordítás: másolat, a bejegyzés-pontok a célnyelvi fordításukra cserélődnek. Fordítás nélküli menünél a pontok akkor is a fordításra mutatnak, ha az létezik.
- **Űrlapok:** a `forms` tábla is `locale`-t és `translation_group`-ot kap; az Űrlap elem a fordítást mutatja. A beküldések nyelvenként tárolódnak, de a lista a csoport összes nyelvét mutatja (szűrhetően). A visszaigazoló e-mail a beküldés nyelvén megy.
- **Rendszerlevelek** (meghívó, jelszó) maradnak magyarul: az admin felülete magyar.

**Elkészült (2026-12-18):**
- `BuilderSections`: a fejléc, a lábléc és a sablon szabályait (melyik típushoz való) az eredeti (alapnyelvű) változat adja, a rajzolás a fordítását veszi, ha van (`translated()`); a globális szekció ugyanazon a hivatkozáson a fordítás tartalmát mutatja.
- Menük és űrlapok: `locale` és `translation_group` oszlop (migráció `2026_12_21_100004`). `MenuService::translate()` (a pontok a fordításra mutatnak, ha van), `FormService::translate()`; a Menü és az Űrlap elem a rajzolás nyelvén lévő fordítást mutatja. A Menük oldalon és az Űrlapoknál nyelvi jelek (✓ megnyitja, + elkészíti).
- A beküldés eltárolja a nyelvét; egy űrlap beküldéseinek listája és exportja a fordításai beküldéseit is mutatja (nyelv oszloppal); az űrlaplista egy sort mutat a fordításokkal együtt. A visszaigazoló e-mail a beküldés nyelvén megy (a Laravel levélnyelve); az értesítő a webhely gazdáinak magyar marad.

## 6. Ami kimarad (később)

Gépi fordítás (DeepL), nyelvenként külön domain, nyelvenkénti típus-/taxonómia-előtag (`/en/news`), fordítási munkafolyamat (fordító szerepkör, „fordításra vár” állapot), az admin felületének más nyelvei.

## 7. Elfogadási feltételek (M7)

- [x] Egy magyar oldal angol fordítása a „Fordítás készítése” gombbal elkészül a builder-tartalommal és a SEO-adatokkal együtt; a két változat össze van kötve, a listában látszik a fordítási állapot.
- [x] A `/en/...` cím az angol változatot mutatja `<html lang="en">`-nel, hreflang-jelölésekkel; a sitemap mindkét nyelvet tartalmazza az alternatívákkal.
- [x] A Nyelvváltó elem az aktuális oldal fordítására visz, fordítás hiányában a nyelv kezdőlapjára; builderben és nyilvános oldalon bájtra azonos.
- [x] Egy angol oldal magától az angol fejlécet, menüt és űrlapot mutatja; ahol nincs fordítás, ott a magyart.
- [x] Az angol archívum és kereső csak angol bejegyzéseket mutat; a gyorsítótár nyelvenként külön fájlt tárol.
- [x] A modul kikapcsolásával a webhely egynyelvű lesz, a fordítások megmaradnak, és visszakapcsolva újra látszanak.
