# Nyilvános frontend – részletes terv (M5)

**Állapot:** kész (0.7.0), 2026-12-17. A specifikáció 12. fejezetének M5-sorát bontja ki. Döntések: beépített alapkinézet a sablon nélküli tartalomhoz, a gyorsítótár bármilyen változáskor teljesen ürül, SEO panel minden bejegyzésnél (az ügyfél is szerkeszti), automatikus és kézi átirányítás 404-naplóval (D-069 – D-072).

---

## 1. Egyszerű magyarázat

Eddig minden az adminban készült: tartalom, kép, builder. Az M5-ben ezt **a látogató is látja**. A rendszer a webcímből megkeresi a bejegyzést, összerakja az oldalt (fejléc, a bejegyzés sablonja vagy builderes tartalma, lábléc), és elküldi. Az elkészült oldalt **kész HTML-fájlként elteszi**, így a következő látogató már PHP és adatbázis nélkül kapja meg, a tárhely `.htaccess`-e szolgálja ki. Ez a WordPressnél a gyorsítótár-plugin dolga volt, itt a rendszer része.

Mellé jön minden, ami egy oldalhoz a keresők és a megosztás miatt kell: SEO-mezők, Open Graph, schema.org, sitemap, robots.txt, RSS, átirányítások, 404 és kereső.

## 2. Részek

| Rész | Tartalom | Kész, ha |
|---|---|---|
| **M5.1 Megjelenítés** | Útvonalak, oldal-összeállítás, alapkinézet, kezdőlap, 404-oldal, jelszavas és privát tartalom, előnézet bejelentkezve | Egy builderes oldal és egy sablonos Referencia a látogatónak ugyanúgy néz ki, mint a builderben |
| **M5.2 Gyorsítótár** | Kész HTML-fájlok, `.htaccess`-kiszolgálás, ürítés minden változáskor, közös CSS-fájl | A második látogatás PHP nélkül jön, egy módosítás után azonnal az új látszik |
| **M5.3 Listák** | Lekérdezés-ciklus elem, archívum- és kifejezésoldalak, lapozás, keresés | A Referenciák listája szűrhető, lapozható oldal, a kereső csak közzétett tartalmat talál |
| **M5.4 SEO** | SEO panel, alapértékek, Open Graph, schema.org, kanonikus cím, sitemap.xml, robots.txt, RSS | Egy oldal minden keresőnek és megosztásnak szükséges adata helyes, a sitemap érvényes |
| **M5.5 Átirányítások** | Automatikus átirányítás a régi címekről, kézi szabályok, 404-napló | A megváltozott címek 301-gyel átirányítanak, a 404-ek egy kattintással átirányíthatók |

## 3. Megjelenítés (M5.1)

- **Réteg:** `app/Rendering` (spec 5.1: a legfelső réteg, mindent használhat). Modul nem hivatkozik rá, ő a modulokra bővítési ponton át.
- **Útvonal:** minden, ami nem admin, nem fájl és nem rendszercím, a `PageController`-hez megy. A `path` alapján (`(locale, path)` egyedi) keres bejegyzést; a kikapcsolt típusok bejegyzései 404-et adnak.
- **Összeállítás:** fejléc (`frameFor`) → tartalom → lábléc. A tartalom:
  1. ha a típusnak van sablonja (`templateFor`, csak közzétett), a sablon a bejegyzés adataival, a bejegyzés saját fája a Sablon-tartalom elem helyén,
  2. különben, ha a bejegyzésnek van builder-fája, az,
  3. különben az **alapkinézet**: cím, dátum, szerző (ha van), a szöveges és képmezők egyszerű sorrendben, a design rendszer betűivel és színeivel.
- **CSS-sorrend (D-060):** elemtípus-alapértékek → design rendszer → az oldal elemeinek stílusa. A design rendszer közös fájlban (`/assets/site-{hash}.css`), az oldal saját CSS-e a `<head>`-ben.
- **Állapotok:** a látogató csak közzétettet lát, és csak a közzététel időpontjától. A privát, a piszkozat és az időzített tartalom **előnézetben** látszik: a szerkesztő „Előnézet” gombja az adminban (`/admin/preview/{típus}/{id}`, a típus megtekintési jogával) nyitja meg, felül egy kék sávval, a keresők elől rejtve. Így a látogatói címek munkamenet nélkül futnak, és gyorsítótárazhatók. Közzétett bejegyzésnél a „Megtekintés” gomb a nyilvános címet nyitja.
- **Jelszavas tartalom:** jelszókérő lap; a helyes jelszó után egy aláírt süti nyitja (a bejegyzés azonosítója és a jelszó hash-e, az alkalmazás kulcsával aláírva), így munkamenet sem kell, és új jelszó mindenkit kizár. Percenként 10 próbálkozás. Ilyen oldal nem kerül gyorsítótárba.
- **404:** a Tartalom beállításainál kiválasztható egy közzétett oldal („Nem található” oldal), ez jelenik meg 404-es kóddal; ha nincs, egyszerű beépített lap. A 404 a naplóba kerül (M5.5).
- **Kezdőlap:** szintén a Tartalom beállításainál. Ha nincs kiválasztva (vagy még nincs telepítve a rendszer), a régi „Hamarosan” lap. A kezdőlap saját címe 301-gyel a `/`-re visz.
- **Builder kikapcsolva:** minden az alapkinézettel jelenik meg, fejléc és lábléc nélkül.
- **Közös alap-CSS:** a `resources/builder/base.css` a nyilvános oldal és a builder vászna közös alapja, így a kettő ugyanúgy néz ki.
- **Nincs JavaScript** a látogatói oldalon, amíg egy elem nem kér (pl. későbbi csúszka).

## 4. Gyorsítótár (M5.2)

- **Hol:** `public/cache/pages/{cím}/index.html` (a kezdőlap: `public/cache/pages/index.html`), a design rendszer közös CSS-e: `public/cache/assets/site-{hash}.css`. A mappa saját `.htaccess`-e tiltja benne a PHP-t, a HTML-re `Cache-Control: no-cache` (a böngésző mindig rákérdez) és `X-CMS-Cache: hit` fejlécet tesz, a CSS-re egy évet. A frissítés nem érinti (nincs a csomagban), a git sem követi.
- **Mi kerül bele:** a sikeres (200-as) nyilvános oldal GET kérésre, lekérdezési rész (`?…`) nélkül, ha a címe egyszerű (kisbetű, szám, kötőjel, `/`). Nem kerül bele: a jelszavas oldal, a 404, az előnézet, és bármi `?`-lel (pl. `?utm_source=…`).
- **Kiszolgálás:** a `public/.htaccess` CMS-blokkja a front controller előtt nézi meg, létezik-e a fájl (`%{DOCUMENT_ROOT}/cache/pages/…` vagy `%{DOCUMENT_ROOT}/public/cache/pages/…`, így az „A” és a „B” elrendezésben is működik), és ha igen, azt adja ki. Helyi Apache + PHP-FPM alatt mindkét elrendezésben kipróbálva; csak `mod_rewrite` kell, ezért LiteSpeed alatt is megy.
- **Ürítés (D-070, D-075):** egy bejegyzés, kifejezés, médiafájl vagy globális osztály mentése és törlése, egy beállítás mentése (a design rendszer is beállítás), a modulok kapcsolása és a migrációk lefutása (frissítéskor is) az egészet üríti. Kivétel: a bejegyzés zárolása (a szerkesztő megnyitása) és a rendszer saját nyilvántartása (`system.*` beállítások, pl. a cron futása percenként). Az ürítés a mappát azonnal félreteszi, a törlés a válasz elküldése után fut.
- **Admin:** Rendszer → Gyorsítótár: a tárolt oldalak száma és kézi ürítés (a Rendszerállapot jogával).
- **Sebesség:** a tárolt oldal statikus fájl; tároló nélkül egy 200 elemes builderes oldal kb. 15 ms alatt készül el helyben.

## 5. Listák (M5.3)

- **Bejegyzéslista elem** (`query-loop`): mit listázzon (egy tartalomtípus, vagy „ennek az oldalnak a listája”: az archívum, a kategória vagy a keresés bejegyzései), sorrend (legújabb, legrégebbi, cím szerint A–Z, Z–A), darabszám (legfeljebb 50), lapozás (csak az oldal saját listájánál). A belseje a minta: bejegyzésenként ismétlődik, a benne lévő szövegek, képek, hivatkozások a bejegyzés adataihoz köthetők (cím, webcím, dátum, kivonat, mezők). Ha nincs találat, a megadott szöveg jelenik meg.
- **Paritás:** a lekérdezést mindig a szerver futtatja (`QueryRunner`), és kész adatként adja a kirajzolóknak (`RenderContext::$queries`); a builder a lista beállításainak változásakor újra lekéri (`builder-queries`). Minta: `56-query-loop`.
- **Archívum:** a típus előtagja (pl. `/referenciak`) a típus listája, `/{taxonómia előtag}/{kifejezés}` (pl. `/kategoria/hirek`) a kifejezés bejegyzései; a következő oldalak `…/oldal/2`, az `…/oldal/1` 301-gyel a listára visz, a nem létező oldalszám 404. A bejegyzés címe előbb jön: ha egy oldal címe egybeesik egy előtaggal, az oldal nyer.
- **Listasablon:** a Tartalomtípus-sablonoknál „Mire: a lista (archívum) oldala”, és a típus vagy a taxonómia („Kategóriák” = minden kategória oldala). A sablon a lista címét, webcímét és leírását mutathatja, a lista elem „ennek az oldalnak a listája” beállítással a bejegyzéseit. Sablon nélkül beépített lista: cím, leírás, bejegyzésenként cím, dátum, kivonat, tízesével lapozva.
- **Kereső:** a `/kereses?q=…` cím (FULLTEXT a címben és a szövegben, csak közzétett, jelszó nélküli, nyilvános típus). Ha van közzétett oldal a `/kereses` címen, az jelenik meg, és rajta a lista elem „ennek az oldalnak a listája” a találatokat mutatja; különben beépített találati lap keresőmezővel. Sosem kerül gyorsítótárba, és a keresők elől rejtett. Új **Kereső** elem: keresőmező és gomb, amely ide küld.

## 6. SEO (M5.4)

- **SEO panel** (D-071) minden nyilvános típus szerkesztőjében, a mezők alatt: SEO-cím, leírás (számlálóval), megosztási kép, „ne jelenjen meg a keresőkben”, kanonikus cím (csak fejlesztő; az ügyfél mentése a tároltat megtartja). Élő Google-előnézet. Tárolás: `entries.seo` (JSON), az előzményekkel és az automatikus mentéssel együtt; csak az `EntryService` írja.
- **Beállítások → SEO** (`settings.general` jog): a webhely leírása, alap megosztási kép, logó, „rejtve a keresők elől”.
- **Kimenet** (`SeoHead`): `<title>` (a SEO-cím, különben „cím – webhely neve”), leírás (SEO-leírás → a szöveg eleje, 160 karakter → a webhely leírása), `robots noindex` (a bejegyzésé, a rejtett webhely vagy az előnézet), kanonikus cím (az `APP_URL`-ből), Open Graph (típus, cím, leírás, cím, kép méretekkel és alt szöveggel, webhely neve, `hu_HU`), Twitter-kártya, schema.org JSON-LD: WebSite (keresési művelettel), Organization (logóval), WebPage vagy Article (a nem fa szerkezetű, szerzős típusok, pl. a blog; szerzővel, dátumokkal), BreadcrumbList; a listaoldalak CollectionPage-ek. A kép: a SEO-kép → a bejegyzés első képmezője → az alapkép.
- **sitemap.xml** (`/sitemap.xml`): a közzétett, jelszó és „noindex” nélküli bejegyzések (a kezdőlap a `/` címen, a 404-oldal nélkül), a típusok archívumai és a bejegyzéssel bíró kifejezések oldalai, `lastmod`-dal. Rejtett webhelynél 404.
- **robots.txt:** a rendszer írja a `public/robots.txt`-be (a sitemap címével, rejtett webhelynél mindent tilt), a beállítás változásakor és minden migráció (frissítés) végén. A git nem követi, a csomagban nincs.
- **AI-robotok:** Beállítások → SEO → „Az AI-modellek tanulhatnak az oldalból”. Kikapcsolva a robots.txt kitiltja a tanító robotokat (GPTBot, ClaudeBot, Google-Extended, Applebot-Extended, CCBot, Meta-ExternalAgent, `RobotsFile::TRAINING`); az AI-keresők (OAI-SearchBot, Claude-SearchBot, PerplexityBot) és a felhasználó kérésére olvasók (ChatGPT-User, Claude-User) mindig olvashatják. Alapból engedélyezve (D-079).
- **llms.txt** (`/llms.txt`, alapból kikapcsolva): a webhely neve, leírása, és típusonként legfeljebb 200 oldal egy-egy sorban (cím, cím-hivatkozás, SEO-leírás vagy a szöveg eleje), ugyanazzal a szűréssel, mint a sitemap (`IndexableEntries`). Rejtett webhelynél 404.
- **RSS** (`/blog/feed`, a Blog modul adja): a legutóbbi 20 közzétett bejegyzés; a nyilvános oldalak fejében link mutat rá, ha a Blog be van kapcsolva.

## 7. Átirányítások (M5.5)

- **Sorrend egy nyilvános kérésnél:** kézi szabály → az oldal maga → a bejegyzés régi címe → lista (archívum, kifejezés) → 404. A kézi szabály így egy még létező oldal címét is elviheti; új szabály üríti a gyorsítótárat, hogy a tárolt fájl ne takarja el.
- **Automatikus:** az `entry_path_history` régi címei 301-gyel a bejegyzés mostani címére visznek (a kezdőlapé a `/`-re), ha a bejegyzés közzétett.
- **Kézi szabályok** (Webhely → Átirányítások, `redirects.manage` jog, alapból az adminisztrátoré): régi cím (a `/regi-blog/*` előtag mindent visz, ami alatta van, a leghosszabb előtag nyer), új cím (útvonal vagy teljes `http(s)` cím), 301 vagy 302, találatszám és utolsó találat. A látogató lekérdezése (pl. `utm_…`) megy tovább. Ellenőrzés: nem a kezdőlap, nem önmaga, egyedi, nincs `javascript:`.
- **404-napló** (D-072): cím, darabszám, első és utolsó előfordulás, honnan jött. Egy kattintással átirányítás készül belőle (és lekerül a naplóról). A hiányzó képek, stílusok, szkriptek (pl. a böngésző `favicon.ico` kérése) nem kerülnek bele. 90 napig őrizzük (a napi karbantartás takarít), legfeljebb 10 000 címet.

## 8. Sebesség (D-125)

- **Képek:** `PageMedia` a kész oldalon: hiányzó `srcset`, szélesség és magasság, `sizes="auto"`, az első nagy kép `fetchpriority="high"`, a többi `loading="lazy"`. Háttérkép három méretben, CSS-változón át. Új elemnél csak a sima `<img src="/media/…">` kell.
- **Modern formátum:** a `kep.jpg` címére a szerver `kep.avif` vagy `kep.webp` fájlt ad, ha van mellette, és a böngésző kéri (`Vary: Accept`). Az eredeti méretű modern változat csak az új feltöltéseknél készül el magától.
- **CSS:** 30 KB alatt az oldalban, fölötte közös fájlban (`PageRenderer::INLINE_CSS`).
- **Fejlécek:** a buildelt fájlok egy évig, a média 30 napig él a böngészőben. Ezért egy törölt kép neve 31 napig foglalt, így új kép nem jelenhet meg a régi helyén.
- **Előtöltés:** `prefetchRules()`; egy modul saját oldalai kimaradnak.
- **Oldalikon:** Kereső és mérés → SEO.
- **Mérés:** Eszközök → Teljesítmény, vagy Lighthouse. Mérni Apache vagy LiteSpeed alatt kell: a `composer dev` szervere nem tömörít.

## 9. Elfogadási feltételek (M5)

- [x] Egy builderes oldal és egy sablonos Referencia a látogatónak bájtra ugyanazt a HTML-t adja, mint a szerver előnézete, fejléccel és lábléccel. (`PageTest`; az előnézet ugyanazt a kirajzolót használja.)
- [x] A második látogatás PHP nélkül, a gyorsítótárból jön (Apache-on ellenőrizve), egy módosítás után az első látogatás már az újat mutatja.
- [x] Piszkozat, privát, időzített és jelszavas tartalom a látogatónak nem látszik, bejelentkezve előnézetként igen.
- [x] A sitemap érvényes, a robots.txt helyes, egy oldal Open Graph- és schema.org-adatai hibátlanok (ellenőrzővel). (`SeoTest`: XML-ként betölthető sitemap és RSS, JSON-LD gráf; külső ellenőrzővel a tárhelyen érdemes még megnézni.)
- [x] Egy átnevezett oldal régi címe 301-gyel az újra visz, egy ismeretlen cím 404-et ad és a naplóba kerül.
- [x] Egy gyorsítótárazott oldal 50 ms alatt, egy gyorsítótár nélküli builderes oldal 300 ms alatt jön helyben. (Tárolt: statikus fájl; tároló nélkül 200 elem kb. 15 ms.)
