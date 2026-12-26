# Builder – részletes terv (M4)

**Állapot:** jóváhagyva; az M4.1 (mag) és az M4.2 (design rendszer) kész · **Dátum:** 2026-12-16
A specifikáció 8. fejezetét és a 14. fejezet 5. nyitott kérdését váltja ki. Döntések: D-046 – D-049.

---

> A Builder modul: a Rendszer → Modulok oldalon kikapcsolható (D-054). Kikapcsolva nincs útvonala és gombja, a mentett elemfák megmaradnak.

## 1. Egyszerű magyarázat

A builder úgy működik, mint a Bricks. Az oldal **elemekből** épül (szekció, konténer, címsor, kép, gomb…), ezek egymásba rakhatók. Minden elemnek két beállításcsoportja van:

- **Tartalom:** szöveg, kép, hivatkozás. Ezt az ügyfél is szerkesztheti.
- **Stílus:** elrendezés, méretek, térközök, betűk, háttér, keret, árnyék, egyéni CSS. Ezt csak a fejlesztő látja.

A stílus **töréspontonként** (asztali, tablet, mobil) és **állapotonként** (pl. hover) állítható, és **globális osztályokba** szervezhető, így ugyanaz a megjelenés több elemen is használható. A színek, betűméretek és térközök a **design rendszerből** választhatók, ebből CSS-változók lesznek.

A beállításokból a rendszer **CSS-t és HTML-t generál**. Ugyanaz a generátor fut a szerkesztőben (JavaScript, élő előnézet) és a szerveren (PHP, élő oldal). Ezért **paritástesztek** bizonyítják, hogy a kettő bájtra azonos eredményt ad.

---

## 2. Mi készül az M4-ben, és mi nem

| M4 | Később |
|---|---|
| Elemek, vászon, szerkezetfa, beállításpanel | Lekérdezés-ciklus, archívum (M5) |
| Stílusok töréspontokkal és állapotokkal, egyéni CSS | Nyilvános kiszolgálás, HTML-gyorsítótár (M5) |
| Design rendszer: színpaletta, változók, betűtípusok, globális osztályok | Interakciók és animációk (később) |
| Globális szekciók, szekciósablonok az ügyfélnek | Megjelenítési feltételek (később) |
| Fejléc és lábléc | Menü elem (M6, a menükkel) |
| Tartalomtípus-sablon dinamikus adattal (pl. Referencia oldal) | Űrlap elem (M6) |
| Ügyfél szerkesztési mód | Többnyelvű tartalom (M7) |
| Saját elemek kódban (Liquid), a specifikáció eredeti terve szerint | |

A nyilvános oldal továbbra is az M5 része. Az M4 végén minden a szerkesztőben látszik, és a szerver ugyanazt a HTML-t és CSS-t állítja elő, ezt tesztek bizonyítják.

---

## 3. Elemek

Minden elem egy **elemtípus**: egy leírás (milyen beállításai vannak) és egy Liquid-sablon (milyen HTML-t ad). A beépítettek az `app/Builder/Elements`, a saját elemek a `site/components/{kulcs}/` mappában vannak (`component.json`, `template.liquid`, `style.css`).

**Beépített elemek az M4-ben:**

| Csoport | Elemek |
|---|---|
| Elrendezés | Szekció, Konténer, Blokk (div). A Konténer és a Blokk flexbox vagy grid is lehet, külön rács elem nem kell |
| Szöveg | Címsor (h1–h6, választható), Szöveg (egy sor vagy bekezdés), Formázott szöveg (a meglévő szövegszerkesztő), Lista |
| Média | Kép (médiatárból, `srcset` a méretekből, alt a médiatárból), Videó (médiatár vagy YouTube/Vimeo, lusta betöltéssel), Ikon (SVG a médiatárból) |
| Művelet | Gomb, Hivatkozás-doboz (egy blokk, amely egészében link) |
| Egyéb | Elválasztó, Térköz, Kód (csak fejlesztő, csak HTML, szkript nélkül), Globális szekció, Sablon-tartalom (sablonban: a bejegyzés saját blokkjai) |

Minden elemnél állítható: HTML-tag (ahol értelmes, pl. `section`, `div`, `article`, `header`), CSS-azonosító és egyéni attribútumok (csak fejlesztő; `on…` eseménykezelő nem adható meg).

---

## 4. Stílusok

### 4.1 Beállításcsoportok

Elrendezés (display, flex, grid, igazítás, rés, pozíció, z-index, overflow), Méret (szélesség, magasság, min és max), Térköz (margó, belső margó), Tipográfia (betűcsalád, méret, vastagság, sormagasság, betűköz, szín, igazítás, díszítés, átalakítás), Háttér (szín, kép a médiatárból, színátmenet, pozíció, méret), Keret (vastagság, stílus, szín, lekerekítés), Árnyék, Átlátszóság, Transzformáció, Átmenet, és **egyéni CSS** (`%root%` helyettesítővel, mint a Bricksben).

### 4.2 Töréspontok és állapotok

- Asztali elsőként: az alapérték az asztali, a kisebbek felülírják. Az alapértelmezett töréspontok: tablet ≤ 991 px, mobil fekvő ≤ 767 px, mobil álló ≤ 478 px. A design rendszerben átírhatók.
- Állapotok: egér a szülő fölött (`:parent-hover`), `:hover`, `:focus-visible`, `:active`. A szülő a közvetlen szülőelem, vagy a hivatkozás-doboz, amelyben az elem bármilyen mélyen benne van (`StyleCompiler::withState()`, TS-ben `styles.ts`).
- Hatások (D-129): szűrő és háttér-szűrő csúszkákkal (elmosás, fényerő, kontraszt, telítettség, szürkeárnyalat; `builder/filters.ts`), „Üveghatás” gomb (elmosott háttér, a háttérszín félig átlátszóvá válik), keverési mód, kivágás kész formákkal vagy saját `clip-path` értékkel. Paritás: a `69-effects` minta.
- A panel jelzi, melyik érték honnan jön (öröklött vagy felülírt), mint a Bricksben.

### 4.3 Globális osztályok

Névvel ellátott stíluscsomagok, ugyanazokkal a beállításokkal, mint egy elem. Egy elemen több is lehet, a sorrend számít. Az osztályok egy közös táblában vannak, átnevezéskor és törléskor a rendszer jelzi, hány elem használja őket (mint a médiatár).

### 4.4 Generált CSS

- Elemenként egy rövid osztály (`.e-k3x9q`), globális osztályonként egy (`.c-gomb-elsodleges`). Inline stílus nincs.
- A CSS csak a ténylegesen használt elemekhez és osztályokhoz készül. Oldalanként egy fájl, plusz egy közös a design rendszernek és a globális osztályoknak. A szerver állítja elő mentéskor, Node.js nélkül.
- Minden érték ellenőrzésen megy át: tulajdonságonként engedélylista, `url()` csak a médiatárra, nincs `</style>`, `expression`, `@import`. Az egyéni CSS-t is ez a szűrő nézi át.

---

## 5. Design rendszer

Fejlesztői oldal az adminban: **Design**.

- **Színpaletta:** nevek és értékek, ezekből `--szin-…` változók lesznek. A választókban a paletta jön előbb.
- **Változók:** térköz- és betűméret-skála (pl. `--space-s`, `--text-xl`), opcionálisan folyékony (`clamp`) értékekkel.
- **Betűtípusok:** saját feltöltésű `woff2` (fejlesztő tölti fel), `@font-face` a rendszertől. Külső betűszolgáltató nincs (GDPR).
- **Alapstílusok:** body, címsorok, hivatkozások alapértéke.
- **Exportálás és importálás:** a teljes design rendszer egy JSON-fájl, így egy oldal alapjai átvihetők a következőre. Ugyanez az elemekre: elemfa másolása és beillesztése két oldal között (vágólapon, JSON-ként).

---

## 6. Újrahasznosítás

- **Globális szekció:** egyszer megépített rész, amely több oldalon ugyanaz (pl. ajánlatkérő sáv). Ha változik, mindenhol változik. Belső tartalomtípusként tárolódik, így van előzménye, automatikus mentése és zárolása.
- **Szekciósablon:** a fejlesztő által előkészített szekció, amelyet a beillesztés **lemásol**. Az ügyfél ezekből adhat hozzá az oldalhoz.
- **Fejléc és lábléc:** szintén belső tartalomtípus. Feltétel: mindenhol, vagy tartalomtípusonként más.
- **Saját elem kódban:** ha valami a felületen nehézkes (pl. egy speciális kártya), a fejlesztő Liquid-sablonnal és saját beállításokkal ír egy elemet. Ez a specifikáció eredeti iránya, most kiegészítésként.

---

## 7. Sablonok és dinamikus adat

- **Tartalomtípus-sablon:** egy tartalomtípus (pl. Referencia) összes bejegyzésének elrendezése. A szerkesztőben egy választható minta-bejegyzés adataival látszik.
- **Dinamikus adat:** bármely szöveg-, kép- vagy hivatkozásbeállítás köthető a bejegyzés egy adatához (cím, URL, közzététel dátuma, szerző, kiemelt kép, a tartalomtípus mezői, kategóriák). A választó a tartalomtípus definíciójából tudja, milyen mezők vannak, és milyen típusúak (képhez csak `media` mező köthető).
- A sablon tartalmazhat egy **Sablon-tartalom** elemet: oda kerül a bejegyzés saját builder-tartalma, ha van.
- Melyik sablon érvényes: a bejegyzés saját sablonválasztója (`template` oszlop), különben a típus alapsablonja.

---

## 8. A szerkesztő felülete

- **Felső sáv:** töréspont-váltó (a vászon szélessége is változik), visszavonás és újra (`Cmd+Z`, `Cmd+Shift+Z`), előnézet, mentés (`Cmd+S`), állapot.
- **Felső sáv:** középen az **Oldalak** menü (bármelyik oldal megnyitása a builderben; mentetlen változásnál figyelmeztet) és a töréspont-váltó.
- **Bal oldal:** felül a kijelölt elem **Tartalma** (fejléc a „+” és a „…” menüvel; kijelölés nélkül vagy a „+”-ra az elemek listája), alatta mindig a **szerkezetfa** (húzással rendezhető, duplikálható, törölhető).
- **Vászon:** a valódi oldal egy elszigetelt `iframe`-ben. Kattintásra kijelöl, dupla kattintással a szöveg helyben szerkeszthető.
- **Jobb oldal (csak fejlesztőnek):** a kijelölt elem **Stílusa**, alatta összecsukható **Haladó** rész (zárolás, név, HTML-tag, CSS-azonosító, tulajdonságok, egyéni CSS). Ügyfélmódban a jobb oldal nincs.
- **Stílus panel (Framer mintájára):** tulajdonságonként egy sor, balra a teljes magyar név (beállított értéknél kiemelve), jobbra a mező; a négy oldal (belső és külső térköz, eltolás) egy sorban, oldalanként ikonnal; széles oldalon (Design) két sor kerül egymás mellé. A hosszúság-mezők mellett mértékegység-választó van (px, rem, em, %, vw, vh, dvh, ch; a sormagasságnál szám is): a beírt szám a választott egységet kapja, a nem egyszerű érték (auto, var(), clamp()) szabad szövegként marad (`builder/units.ts`, `LengthField.vue`). Ugyanez a Design oldal változóinál. Ikonsor a gyakori értékekhez (megjelenítés, irány, szövegigazítás …), 3×3-as igazítórács a flexboxhoz, a flexbox- és rácsbeállítások csak a megfelelő megjelenítésnél. Ahol nincs érték, halványan az látszik, ami érvényes: egy szélesebb töréspont értéke vagy az elemtípus alapértéke. Az elrendezés leírása: `resources/js/builder/styleLayout.ts`; egy új tulajdonság magától az „Egyéb” csoportba kerül, amíg nem kap helyet.
- **Teljes képernyő:** a builder saját nézet, az admin menüje nélkül. A meglévő automatikus mentés, előzmények és zárolás itt is működik.
- **Akadálymentesség:** a szerkezetfa és a panelek billentyűzettel is kezelhetők. A vászon egérrel a leggyorsabb, de minden művelet elérhető a fából is.

---

## 9. Ügyfél szerkesztési mód

- A szövegek és képek a vásznon kattintva vagy az oldalpanelen szerkeszthetők, a stílusok rejtve vannak.
- Szekciót a fejlesztő által engedélyezett **szekciósablonokból** adhat hozzá, és szekciót törölhet vagy áthelyezhet. Elemeken belüli szerkezetet nem változtathat.
- A fejlesztő elemenként zárolhat (például a fejlécben semmi ne legyen módosítható).
- A szerver ugyanúgy védi, mint a fejlesztői mezőket: amit az ügyfél nem módosíthat, azt a mentésnél a tárolt érték írja felül, akármit küld a böngésző.

---

## 10. Tárolás

```json
{
  "id": "k3x9q",
  "type": "heading",
  "settings": { "text": "Rólunk", "tag": "h2" },
  "style": {
    "base": { "font-size": "var(--text-xl)", "color": "var(--szin-elsodleges)" },
    "@mobile": { "font-size": "var(--text-l)" },
    ":hover": {}
  },
  "classes": ["01JC…"],
  "locked": false,
  "children": []
}
```

- Az elemfa a bejegyzés `blocks` oszlopában van (a specifikációban már szerepel). A belső típusok (globális szekció, sablonszekció, fejléc, lábléc, tartalomtípus-sablon) is bejegyzések, így a meglévő előzmény, lomtár, zárolás és jogosultság rájuk is érvényes.
- Új táblák: `style_classes` (globális osztályok), `design_settings` vagy egy beállításkulcs a design rendszernek, `fonts` a betűtípusoknak.
- A dinamikus érték így néz ki: `{ "dynamic": "fields.ugyfel" }` a szöveg helyett.

---

## 11. Technika

- **Sablonmotor (D-134):** saját motor PHP-ban (`TemplateEngine`) és TS-ben (`builder/template.ts`), a Liquid egy részével; közös mintáik a `tests/fixtures/builder-templates`. *Korábban:* `keepsuit/liquid` (PHP) és `liquidjs` (JS), egy saját `TemplateRenderer` felület mögött. Automatikus escape bekapcsolva, csak engedélyezett tagek és szűrők (D-049).
- **CSS-generátor:** saját kód PHP-ben és TypeScriptben, közös tesztadatokkal. A paritástesztek közös mintákon futtatják mindkettőt, és bájtra azonos kimenetet várnak.
- **Húzd-és-ejtsd, szerkezetfa, színválasztó:** saját kód. A szín a palettából vagy natív színválasztóval adható meg. Az egyéni CSS mezője egyelőre sima szövegdoboz, kódszerkesztő csak külön jóváhagyással kerül be.
- **Jogok:** `builder.edit` (tartalom), `developer.builder` (stílus, osztályok, design, sablonok, kód elem).

---

## 12. Ütemezés

Az M4 a teljes szabadság miatt nagyobb (becslés: 8–12 hét), ezért öt, egymás után használható részre bontom:

| Rész | Tartalom | Kész, ha |
|---|---|---|
| **M4.1 Mag** | Elemfa, vászon, szerkezetfa, panel, beépített elemek, stílusok töréspontokkal és állapotokkal, egyéni CSS, CSS- és Liquid-paritás, mentés | Egy oldal felépíthető és visszatölthető, a PHP és a JS ugyanazt adja |
| **M4.2 Design rendszer** | Paletta, változók, betűtípusok, alapstílusok, globális osztályok, export és import, elemmásolás oldalak között | Egy design rendszer átvihető egy másik oldalra |
| **M4.3 Újrahasznosítás** | Globális szekciók, szekciósablonok, fejléc, lábléc, saját elemek kódban | Egy változtatás minden oldalon megjelenik |
| **M4.4 Sablonok** | Tartalomtípus-sablon, dinamikus adat, minta-bejegyzés | A Referencia oldal sablonból, a mezőkből épül |
| **M4.5 Ügyfél mód** | Helyben szerkesztés, engedélyezett szekciók, zárolás, szerveroldali védelem | Ügyfélként csak a tartalom módosítható, a teszt is ezt bizonyítja |

Minden rész végén teszt, dokumentáció és rövid összefoglaló, mint eddig. A kiadási csomag (0.6.0) az M4 végén készül.

## 12a. Hogyan épül fel a kód (M4.1)

| Hol | Mi |
|---|---|
| `resources/builder/config.json` | töréspontok, állapotok, a stílustulajdonságok listája és fajtája |
| `resources/builder/elements/{típus}/` | `element.json` (beállítások, tagek), `template.liquid`, `style.css` (az elemtípus alap-CSS-e) |
| `app/Builder` | PHP: elemnyilvántartás, `BlockRenderer`, `StyleCompiler`, `StyleValue`, `BlockValidator` (mentéskor), `BuilderController` |
| `resources/js/builder` | ugyanez TypeScriptben (`render.ts`, `styles.ts`, `styleValue.ts`, `html.ts`), plusz a fa műveletei és a visszavonás |
| `tests/fixtures/builder` | paritásminták: `{név}.json` a bemenet, `{név}.html` és `{név}.css` a várt kimenet |

**Szabályok:**
- A sablon kész, escape-elt adatot kap (`s.` a beállítások, `attrs`, `children`). Az escape-elés a renderelőben történik, mindkét nyelven ugyanúgy, mert a PHP-s Liquid nem escape-el magától.
- A `resources/builder` és a `tests/fixtures` fájljai bájtra pontosak, ezért a formázó nem nyúlhat hozzájuk (`vite.config.ts`).
- Ha egy elem vagy a CSS-generátor szándékosan változik: `UPDATE_BUILDER_FIXTURES=1 php artisan test tests/Unit/Builder` újraírja a várt kimeneteket, a diffet át kell nézni, és `npm run check` után a JS-oldalnak is egyeznie kell.
- A vászon egy `sandbox="allow-same-origin"` iframe: benne szkript nem fut, a kattintást a szülő oldal kezeli.

## 12b. Design rendszer (M4.2)

- **Hol:** Webhely → Design (fejlesztőnek), fülekre bontva: Színek, Betűtípusok, Tipográfiai stílusok, Térközök, Egyéb változók, Elemstílusok, Osztályok (a cím `#szinek`, `#betutipusok`, `#tipografiai-stilusok`, `#terkozok`, `#valtozok`, `#elemstilusok`, `#osztalyok` része megtartja a nyitott fület; a régi `#tipografia` és `#alapstilusok` is működik). Színek (`--color-kulcs`), változók (`--kulcs`, `clamp()` is), betűtípusok (`--font-kulcs`, saját `woff2` a médiatárból), alapstílusok (`body`, `h1`–`h6`, `p`, `a`, `blockquote`, `ul`, `ol`).
- **Változócsoportok (D-120):** minden változónak csoportja van: `spacing` (Térközök), `size` (Betűméretek), `other` (Egyéb). A builder választója a margónál, belső margónál és hézagnál a térközöket, a betűméretnél a betűméreteket, máshol az egyebeket kínálja. A csoport nélkül mentett régi változó a nevéből kapja (`space-…` → térköz, `heading-…`/`text-…` → betűméret). A CSS-t a csoport nem érinti.
- **Folyékony méret:** a PD-rendszer képlete (`lib/fluidScale.ts`): asztali és telefonos px-ből `space-80-40` → `clamp(2.5rem, 1.4641rem + 4.4199vw, 5rem)`, 375 → 1280 px képernyő, 16 px gyökméret, 4 tizedes. Az „Alapkészlet” a PD-tokeneket teszi be (a meglévőket nem írja felül).
- **Elemstílusok (D-120):** elemtípusonként (`design.elements.button` …) stílus töréspontokkal és állapotokkal, `.b-{típus}` választóval. Sorrend a design CSS-ben: alapstílusok, elemstílusok (típusnév szerint), globális osztályok; így az elem beépített stílusát felülírja, egy osztály vagy az elem saját beállítása viszont mindig erősebb.
- **Kezdőérték:** a site `site/design/design.json` fájlja, az első mentésig. A mentett változat a beállítások között van (`builder.design`).
- **Globális osztályok** (`style_classes` tábla): a builderben az elem Stílus fülén jönnek létre. Egy osztálycímkére kattintva a panel az osztályt szerkeszti; az oldal mentése a módosított osztályokat is elmenti. A Design oldalon átnevezhetők és törölhetők, ott látszik, hány oldal használja őket.
- **CSS-sorrend egy oldalon (fontos az M5-höz is):** 1. az elemtípusok alapstílusai (`StyleCompiler::compileDefaults`), 2. a design rendszer (`DesignCompiler`: `@font-face`, `:root`, alapstílusok, elemstílusok, osztályok), 3. az elemek saját stílusai (`compileElements`). Így egy osztály felülírja az alapértéket, az elem saját stílusa pedig mindkettőt.
- **Exportálás és importálás:** egy `design.json` a színekkel, változókkal, betűkkel, alapstílusokkal és osztályokkal. A betűtípusfájlok nincsenek benne, azokat az új site-on újra fel kell tölteni.
- **Másolás oldalak között:** `Cmd+C` a kijelölt elemeket a vágólapra teszi a használt osztályokkal együtt, `Cmd+V` beilleszti (az osztályokat név szerint párosítja, a hiányzókat létrehozza).
- **Stílus másolása:** `Cmd+Alt+C` / `Cmd+Alt+V`, vagy az ecset és a henger a Stílus panel fejlécében. A saját stílus, az egyéni CSS és az osztályok kerülnek át minden kijelölt elemre, a meglévő helyére; a tartalom marad.
- **Több elem kijelölése** (csak fejlesztőnek): `Cmd`+kattintás a fában vagy a vásznon, a fában `Shift`+kattintás egy egész sorra. Együtt mozgathatók, másolhatók, kettőzhetők, törölhetők; `Cmd+G` konténerbe csomagol, `Cmd+Shift+G` kibont. A Stílus panel az utoljára kijelölt értékeit mutatja, a módosítás mindegyikre érvényes. Ha egy elem és a szülője is ki van jelölve, a szülő számít (`topmost`). A `useBuilder` `selectedIds` a teljes kijelölés, a `selectedId` az utolsó elem.
- **Paritás:** `tests/fixtures/builder-design` (design CSS) és a `52-classes` minta (osztálynevek az elemeken).

## 12c. Újrahasznosítás (M4.3)

- **Belső tartalomtípusok** a Builder modul `app/Builder/Definitions` mappájában: `global_section` (Globális szekciók), `section_template` (Szekciósablonok), `header` (Fejlécek), `footer` (Láblécek). Menü: Webhely → Sablonok. Nincs webcímük, és bármely jogukhoz a `developer.builder` kell (a típus `access` kulcsa), ezért egy mindent szerkesztő szerkesztő sem éri el őket. A Builder kikapcsolásával eltűnnek, az adatuk megmarad.
- **Globális szekció:** a builderben egy elem menüjéből (…) → „Mentés globális szekcióként”. Az elem helyére egy `global-section` elem kerül, amely a bejegyzésre hivatkozik (`settings.section`). A vásznon és a szerveren a hivatkozott fa rajzolódik ki, a burkoló `display:contents`, a belső elemek nem jelölhetők ki külön. Egymásba ágyazható (legfeljebb 5 szint), a körbehivatkozás megáll. A „Leválasztás” saját másolatot tesz a hivatkozás helyére. Az elem CSS-e a hivatkozott fák elemeivel együtt készül, a helyükön.
- **Szekciósablon:** „Mentés szekciósablonként”; az elemkönyvtár alján kattintással másolatként illeszthető be (új azonosítókkal). A `client` kapcsoló jelöli, melyik sablont láthatja az ügyfél (M4.5).
- **Fejléc és lábléc:** a „Hol jelenjen meg” mező (`content_types`) üresen mindenhol, kitöltve csak a megadott típusoknál; a típusra szóló az erősebb, azon belül a legutóbb módosított (`BuilderSections::frameFor`). A builder vásznán az oldal fölött és alatt látszik (a piszkozat is), kattintásra felajánlja a megnyitását. A nyilvános oldalon csak a közzétett számít (M5).
- **Saját elemek** a `site/components/{kulcs}/` mappából: `component.json` (`label`, opcionálisan `tags`, `nestable`, `developerOnly`, `settings` saját `label`-lel; a feliratok nyelvenként is megadhatók: `{ "hu": "…", "en": "…" }`), `template.liquid`, `style.css` (osztály: `.b-{kulcs}`). A szerver tölti be (`ElementRegistry`), a böngésző a builder oldallal kapja meg (`registerSiteElements`), így a kiadott buildet nem kell újrafordítani. A hibásat kihagyja, és a builder megmondja, mi a baj vele. Minta: `site.example/components/service-card`.
- **Liquid-tipp:** az üres szöveg Liquidben igaz, ezért szöveges beállításnál `{% if s.text != "" %}` kell, nem `{% if s.text %}`.
- **Mit tud a sablonnyelv (D-134):** kiírás (`{{ s.title }}`, `{{ s.title | default: "…" }}`), `if` / `elsif` / `else`, `unless`, `for item in s.items` (`forloop.index`, `first`, `last`, `length`), `assign`, `comment`; feltételben `==`, `!=`, számoknál `<`, `>`, `<=`, `>=`, `and`, `or`; listánál `.size`, `.first`, `.last`. Más szűrő vagy tag (`include`, `render`, `contains`, `upcase` …) hibát ad: az elem kimarad, és a builder megnevezi.
- **Paritás:** az `53-global-sections` és az `54-site-element` minta.

## 12d. Tartalomtípus-sablonok (M4.4)

- **Hol:** Webhely → Sablonok → Tartalomtípus-sablonok (`type_template`, csak fejlesztőnek). A „Melyik tartalomtípusé” mező (`for_type`) köti egy típushoz.
- **Melyik érvényes egy bejegyzésre** (`BuilderSections::templateFor`): a bejegyzés saját választása (`template` oszlop), különben a típus legutóbb módosított sablonja, kivéve a „Csak ahol kiválasztják” jelölésűeket (`only_chosen`). A nyilvános oldalon csak a közzétett számít (M5).
- **Választás bejegyzésenként (D-129):** a szerkesztő oldalsávján a „Sablon” doboz (`TemplateChoice`, `components/builder/TemplatePanel.vue`), ha a típusnak van miből választania. Csak az adott típus nem lista-sablonja választható; a bejegyzés szerkesztési joga és a `builder.content` kell hozzá. A választást az `EntryService::setTemplate()` menti, revízióval; ha a választott sablon nincs közzétéve, az automatikus érvényes.
- **Dinamikus adat:** a szöveg-, formázottszöveg-, kép- és hivatkozásbeállítás címkéje mellett az adatbázis-ikon köti a bejegyzés egy adatához: cím, webcím, közzététel dátuma, szerző, taxonómiák, a típus mezői. Tárolva: `{"dynamic": "fields.ugyfel"}`. Csak az illő fajta választható (`DynamicData`): `text` (szöveg, dátum, szám, választás …), `html` (formázott szöveg), `media` (az első fájl), `url` (webcím, hivatkozás). Szöveg formázott szövegbe `<p>`-be csomagolva, escape-elve kerül.
- **Minta-bejegyzés:** a builder fejlécében választható; a vászon annak az adataival rajzol, a fejléccel és lábléccel együtt.
- **Sablon-tartalom elem** (`template-content`, csak fejlesztő): ide kerül a bejegyzés saját builder-tartalma (`sections["@content"]`). Ha a típus nem builderes, üres marad.
- **Paritás:** az `55-dynamic-data` minta (kötött szöveg, HTML, kép, hivatkozás, hiányzó adat, rossz fajta, sablon-tartalom).

## 12d2. Modul-oldalak (D-121)

- **Hol:** Webhely → Sablonok → Modul-oldalak (`module_template`, csak fejlesztőnek); a Webshop → Bolti oldalak gombja (`/admin/module-pages/{kind}/{id}`) megnyitja, az első alkalommal létrehozza.
- **Melyik érvényes:** a modul-oldal (`ModulePage::$embed`, pl. `shop-page:cart`) azt a legutóbb módosított, közzétett sablont kapja, amelynek fájában egy elem beágyazza (`BuilderSections::moduleTemplateFor`). Nincs ilyen: a modul saját megjelenése marad, a megszokott fejléc–lábléc keretben.
- **Az elem:** egy `embed` beállítás (`source`: a modul beágyazás-forrása), a modul a megjelenítéskor adja a tartalmat (`ModulePages::show`), máshol üres. A vásznon a `PreviewableEmbed::preview()` mintaadata látszik.
- **Átírható szövegek:** a modul a HTML-ben jelöli (`ModuleText::mark('message', …)`), a renderer (`BlockRenderer::texts`, `render.ts` `moduleTexts`) az elem azonos nevű beállításával cseréli, escape-elve. Paritás: a `66-shop-page` minta.
- **Elemstílus-részek:** a `config.json` `styleParts` kulcsa (`form-input`, `form-label`): a Design → Elemstílusok ezeket is felkínálja, a választójuk `.b-{rész}`.

## 12e. Ügyfél szerkesztési mód (M4.5)

- **Jog:** `builder.content` („Builderrel készült oldalak tartalmának szerkesztése”), alapból az adminisztrátoré és a szerkesztőé. Aki a `developer.builder` jogot nem birtokolja, ügyfélmódban látja a buildert.
- **Mit lát az ügyfél:** csak a Tartalom fület, abban csak a tartalmi beállításokat (szöveg, formázott szöveg, lista, kép, hivatkozás; egy beállítás `"client": false`-szal kizárható, pl. a kép `sizes`-a). Nincs stílus, osztály, Haladó fül, „…” menü, globális szekció, design.
- **Mit tehet:** szöveget, képet, hivatkozást szerkeszt (a panelen vagy dupla kattintással a vásznon); az ügyfélnek engedélyezett szekciósablonokból (`client` kapcsoló) a kijelölt szekció után új szekciót ad; felső szintű szekciót áthelyez vagy töröl.
- **Zárolás:** a fejlesztő a Haladó fülön zárolhat egy elemet („Zárolva az ügyfél elől”, `locked: true`): sem az elem, sem ami benne van, nem módosítható, és szekcióként nem törölhető. A fában lakat jelzi.
- **Szerveroldali védelem** (`ClientTree::merge`): ügyfél mentésénél (és automatikus mentésénél) a tárolt fából indul a szerver: a stílus, az osztályok, a címkék, a tulajdonságok és a szekciókon belüli szerkezet a tárolt marad; csak a tartalmi beállítások jönnek a böngészőből (zárolt részen, és adatkötésnél azok sem). Új felső szintű szekciót csak akkor fogad el, ha alakja (azonosítók és tartalom nélkül) pontosan egy ügyfélnek engedélyezett sablon szekciójáé. Az ügyfél osztálymódosításait a szerver meg sem nézi.
- **Helyben szerkesztés** (mindkét módban): dupla kattintás egy címsoron, szövegen vagy gombon; Enter vagy kattintás máshova megtartja, Escape elveti, szövegnél Shift+Enter új sort kezd. Adathoz kötött vagy zárolt szövegnél nem indul.
- **Sebesség:** egy 200 elemes oldal teljes újrarajzolása (HTML és CSS) kb. 0,5 ms (`performance.test.ts`, határ: 25 ms).

## 12f. Listák (M5.3)

- **Bejegyzéslista** (`query-loop`, nestable, `loop: true`) és **Kereső** (`search-form`) elem; részletek: FRONTEND.md 5.
- A lekérdezés beállítása új beállítástípus (`query`): `{source, order, limit, paginate, terms?}`, a mentés ellenőrzi (`BlockValidator::query`).
- A lista belsejében az adatkötés a listázott típus adatait kínálja (`sourcesInside`), a típusok forrásait a builder induláskor kapja (`typeSources`).

## 12g. Felugró ablakok, menü, diavetítő, mozgás (M17.2, D-130)

- **Felugró ablakok külön** (Sablonok → Felugró ablakok, `popup` típus, csak fejlesztőnek): a tartalom a builderben készül, a szabályok a bejegyzés mezői. Hol (tartalomtípusok, üresen mindenhol), mikor nyílik (késleltetve, görgetésre, kilépési szándékra, csak hivatkozásról), milyen gyakran (mindig, látogatásonként, naponta, hetente, egyszer; a böngésző `localStorage`-a jegyzi meg, süti nélkül), hol van a képernyőn (közép, alsó sáv, sarok), melyik eszközön, és mettől meddig. Nyelvenként a fordítása jelenik meg.
- **Hogyan rajzolódik:** a `BuilderSections::popupsFor()` minden érvényes ablakot egy `popup` elemként ad vissza a tartalma körül (az azonosítója a bejegyzés azonosítójából készül), a lábléc után. Így az elem sablonja, stílusa és szkriptje mindkettőt kiszolgálja. Az időszak dátumfeltétel az elemen, ezért a gyorsítótár a váltáskor magától ürül (M12.3).
- **Megnyitás bárhonnan:** bármely hivatkozás, amelynek a címe `#popup-` és az ablak címrésze (az elemnél a „Név a megnyitáshoz”). Jogosultság szerinti szűrés nincs: a nyilvános oldalon nincs belépett felhasználó, és a kész oldal mindenkinek ugyanaz.
- **Felugró ablak elem:** ugyanezek az indítási módok egy oldalon belül (`scroll`, `frequency`, `position`, `device`, `handle`). A közép modális (`showModal`), a sáv és a sarok nem az. Kilépési szándék csak egérrel van; érintőképernyőn az ilyen ablak magától nem nyílik.
- **Menü:** „Almenü: megamenü” (992 px fölött a legfelső almenü teljes szélességű panel, a második szint az oszlopok címe; a legközelebbi szekcióhoz vagy konténerhez igazodik, `:where()`-ben, hogy az elem saját pozíciója erősebb maradjon). „Mobilmenü”: lenyíló, balról vagy jobbról beúszó panel, teljes képernyő. Szkript nélkül a jelölőnégyzetből működik; a szkript a panelt a legfelső rétegbe emeli (`popover`, így szűrős vagy ragadós fejléc sem vágja le), bezáró gombot ad, és Esc-re, kívülre kattintásra, hivatkozásra bezár. Tartalommal (kép, gomb) épített megamenü nincs.
- **Görgetésre változó fejléc:** a fejléc „Görgetéskor” mezője (`sticky`: elgördül, mindig fent, lefelé elbújik) egy `.cms-header` burkolót ad. Új stílusállapot: „Görgetés után” (`:scrolled` → `:where(.cms-scrolled) .e-…`); a `cms-scrolled` osztályt egy kis szkript teszi a `<html>`-re 40 px után, és csak akkor kerül az oldalra, ha a CSS-ben van ilyen állapot vagy a fejléc ragadós. A vásznon ez az állapot nem látszik.
- **Diavetítő:** „Váltás: áttűnés” (a diák egymáson, a szkript váltja), „Végtelenített lapozás” (a szkript másolatot tesz mindkét végre, és a görgetés megállásakor visszaugrik a valódi diára; a másolat `inert`), „Bélyegképek” (a dia első képéből, kép nélkül sorszám). Ha a dián saját videó van, csak az aktív dián megy, és az automatikus lapozás megvárja a végét.
- **Animáció** (a teljes lista a 12q pontban)**:** „Gyermekei egymás után” (`stagger`), „Szöveg soronként” (`lines`: a szkript szavakra bontja, a sorokat a megjelenéskor számolja), és görgetéshez kötött mozgás (`scroll-parallax`, `scroll-fade`, `scroll-zoom`, erősséggel): tiszta CSS (`animation-timeline: view()`), szkript nélkül; ahol a böngésző nem ismeri, az elem mozdulatlan.
- **Paritás:** a `70-motion` minta. Tesztek: `PopupsTest`.

## 12h. Galéria, képek, háttér, adat a szövegben (M17.3 első fele, D-131)

- **Galéria** (`gallery`): új beállítástípus (`gallery`: médiaazonosítók listája, legfeljebb 100; a hiányzó fájl mentéskor kiesik). Rács vagy mozaik, 2–6 oszlop (telefonon 2), képarány, képaláírás a kép leírásából. Sablonban egy több képes mezőhöz köthető (az adat fajtája `gallery`, vesszővel elválasztott azonosítók); egy Kép elem ugyanebből az első képet mutatja.
- **Nagyítás:** `data-cms-lightbox="{csoport}"` egy képre mutató hivatkozáson. Szkript nélkül a fájl nyílik meg; a szkript párbeszédablakot ad (nyilak, billentyűk, a fókusz visszakerül a képre), a legnagyobb `srcset`-változattal. A gombok neve a `public.php` nyelvi fájlból jön.
- **Kép:** képaláírás (`figure`/`figcaption`), hivatkozás, nagyítás. A stílus továbbra is az `<img>`-re vonatkozik.
- **Gomb:** ikon a szöveg előtt vagy után; csak ikonos gombnál a „Felirat (felolvasóknak)” adja a nevét.
- **Háttér:** „Átfedés a képen” (`background-overlay`): nem önálló CSS-tulajdonság, a fordító a háttérképpel egy `background-image`-be írja. Ahol egy töréspont vagy állapot csak az egyiket írja át, a másik az alapértékből jön.
- **Videóháttér:** a Szekció „Videó” beállítása; némítva, ismételve megy, szüneteltethető, „kevesebb mozgás” mellett nem jelenik meg (a háttérszín vagy -kép látszik).
- **Adat a szövegben:** egy szöveg, hosszabb szöveg vagy formázott szöveg saját szavai között `{title}`, `{fields.ar}` (a `DynamicData` kulcsai; csak szöveg és cím fajta). Ismeretlen név betű szerint marad; ami a bejegyzésből jön, abban nem cserélünk. A panelen az adatbázis-ikon „Beszúrás a szövegbe” része teszi be; az ilyen szöveg a vásznon nem szerkeszthető helyben.
- **Paritás:** `71-gallery`, `72-tokens`.
- **Hátravan az M17.3-ból:** látható morzsamenü; bejegyzéslista (aktuális kihagyása, kapcsolódók, kézi válogatás, mező szerinti szűrés és rendezés, lapozás és „Több betöltése”); ismétlődő mező sorai a sablonban.


## 12i. Morzsamenü, bejegyzéslista, ismétlődő mező (M17.3 második fele, D-135)

- **Morzsamenü** (`breadcrumbs`): `nav` + `ol`, az utolsó tétel `aria-current="page"`. Beállítások: a kezdőlap mutatása és neve, elválasztó (`data-separator`, CSS-ből, a felolvasó nem olvassa fel), felirat. Az út: kezdőlap → a típus archívuma (ha van) → a közzétett szülőoldalak → az oldal; listánál a lista neve, modul-oldalnál (kosár) a modul címe. A vásznon a szerkesztett oldal útja látszik, ahol nincs oldal (fejléc), ott minta.
- **Bejegyzéslista**, új beállítások (`QueryExtras.vue`, `QueryRunner`, `BlockValidator::query`; mentéskor csak az kerül a fába, ami mond valamit):
  - `exclude_current`, `related`: a megnyitott bejegyzéshez képest; a vásznon a szerkesztett oldal vagy a sablon mintája az.
  - `pick` (legfeljebb 50) és az `order: picked`.
  - `filters` (legfeljebb 5): `{field, op, value}`, `op`: `is`, `not`, `gt`, `gte`, `lt`, `lte`; csak indexelt mező. Szám és dátum hasonlítható, szöveg és választó csak egyezik vagy nem. Dátum: `ÉÉÉÉ-HH-NN` vagy `today`.
  - `order: field | field_desc` + `order_field` (indexelt mező).
  - `paginate` bármely forrásnál, `more` a „Több betöltése” gombhoz.
- **Lapozás:** `/{oldal címe}/oldal/{n}` (`PageController::numberedPage`, `ListPages::NUMBER`); a kezdőlapon `/oldal/2`. Jelszavas oldalnak nincs számozott oldala.
- **Ismétlődő mező** (`repeater`): a `rows` beállítása csak köthető (`{"dynamic": "fields.eredmenyek"}`); a gyerekei soronként ismétlődnek, a sor adatai `row.{almező}` kulcson érhetők el, szövegben is (`{row.szam}`). Üres mezőnél az „üres” szöveg látszik.
- **Paritás:** `73-breadcrumbs`, `74-breadcrumbs-home`, `75-list-more`, `76-repeater`.


## 12j. Új elemek (M17.4, D-136)

| Elem | Kulcs | Megjegyzés |
|---|---|---|
| Értékelés | `rating` | 1–5 csillag, felesekkel; `role="img"`, a neve „4.5 / 5” vagy a megadott felirat |
| Vélemények | `testimonials`, `testimonial` | több tétel, hét elrendezés (D-137) |
| Árazó kártya | `price-table` | név, ár, időszak, tételek, gomb, kiemelés címkével |
| Idővonal | `timeline`, `timeline-item` | a tétel csak az idővonalban használható (rejtett a listában) |
| Számláló | `counter` | `data-cms-count`; egész számot számol fel (ezres tagolással) |
| Folyamatjelző | `progress` | natív `<progress>`; az érték `number` típus |
| Visszaszámláló | `countdown` | `ÉÉÉÉ-HH-NN ÓÓ:PP`, a webhely idejében |
| Futószalag / logófal | `marquee` | gyerekei futnak; „Mozogjon” kikapcsolva álló fal |
| Térkép | `map` | Google, csak gombra tölt; cím alapján, kulcs nélkül |
| Tartalomjegyzék | `toc` | szkript tölti a címsorokból |
| Előző / következő bejegyzés | `entry-nav` | csak bejegyzéssablonban kínálja fel a builder |
| Szerző doboza | `author-box` | név + a Profilban megadott bemutatkozás |

- **`initial`** az `element.json`-ban: a beállítások, amelyekkel egy új elem indul (szöveg nyelvenként is). A `tree.ts` `create()` írja be; a szerver nem használja. Mintatartalmat ide, működéshez kellő nevet `default`-ba.
- **`number`** beállítás: `min`, `max`, `default`; `BlockValidator::number()`.
- **Szkriptek:** mind az `element-scripts.blade.php`-ban, csak ha az elem az oldalon van. A vásznon nem futnak.
- **Gomb más elemben:** a `.b-button` szabály másolata az elem `style.css`-ében (lásd D-136).


## 12k. Összevonások és bővítések (D-137)

- **Kép:** `compare` kapcsoló → előtte–utána csúszka (`after`, `tags`, `before_label`, `after_label`, `start`, `compare_label`).
- **Lista** (`list`, `list-item`): `items` (gyors sorok) + formázott tételek gyerekként; `marker` (`bullet`, `icon`, `none`), `icon_side`, `icon_size`, `icon_gap`, `icon_color`, `spacing`, `layout`, `divider`.
- **Vélemények** (`testimonials`): `layout`: `cards`, `rows`, `columns`, `photo-row`, `bento`, `avatars`, `photo`; `columns`, `track_rows`, `reverse`, `alternate`, `speed`, `fade`, `show_stars`, `quote_mark`.
- **Galéria:** `source`: `picked` vagy `folder` (`folder`, `order`: `az`, `za`, `newest`, `oldest`; `limit`); `layout`: `grid`, `masonry`, `justified`, `bento`, `showcase`, `carousel`; `row`, `gap`, `radius`, `caption_style`, `hover`.
- **Videó:** `source` + `tiktok`; `ratio`, `start_at`, `mute`, `playback` (`inline`, `popup`), `close_label`. **Videógaléria** (`video-gallery`): `layout`: `grid`, `carousel`, `stack`.
- **Ikon:** `source` (`set`, `upload`), `image`, `tint`, `size`, `stroke`, `color`, `shape`, `background`, `rotate`, `link`.
- **Az `element.json` új kulcsai:** `item` (a tételek típusa: a panel „Új tétel” gombot ad), `only` (mely tartalomtípusok szerkesztésekor kínálkozik fel), a beállításoknál `when` (`"kapcsoló"` vagy `{"key": …, "is": […]}`): csak a panelt érinti, a kimenetet nem.
- **Új beállítástípusok:** `color` (mint a Stílus panel színei), `folder` (a médiatár mappája).
- **Egy mappa képei:** `BuilderMedia::setKey()` / `gallerySetKey()` adja a kulcsot (`mappa:sorrend:darab`), a képeket a `RenderContext::$sets`; a vászon a listákkal együtt kéri újra (`builder-queries`).
- **Paritás:** `77-new-elements`, `80-gallery-folder`, `81-video-icon`.


## 12l. Akadálymentességi beállítások (D-138)

- Az `element.json` `a11y` kulcsa sorolja fel, mit kínál az elem: `label`, `labelledby`, `describedby`, `role`, `hidden`. A csomóponton `a11y` objektumként tárolódik; mentéskor csak az marad meg, amit a típus kínál (`Accessibility::clean`).
- A kimenet az elem saját tagjére kerül, az egyéni tulajdonságok után: `role`, `aria-label`, `aria-labelledby`, `aria-describedby`, `aria-hidden`.
- Névvel ellátott `div` / `span` szerep nélkül `role="group"`-ot kap (csak ott, ahol a típus szerepet is kínál).
- Új elemnél: ha a sablon már ír `aria-label`-t vagy `role`-t a gyökérre, azt az opciót ne kínáld fel; `hidden` csak olyan elemnek jár, amelyben nem lehet fókuszálható tartalom.
- **Kép:** `decorative` kapcsoló → `alt=""`.
- **Betűcsalád a Stílus panelen:** legördülő lista a design betűtípusaival, a nevükkel (az érték `var(--font-{kulcs})`); az „Egyéni érték beírása…” szövegmezőre vált. Ugyanez a Design oldal stílusszerkesztőiben.

## 12m. Az elemhez igazodó panelek (D-139)

- **Stílusprofil:** az `element.json` `styles` kulcsa a `styleProfiles` egyik neve (`box`, `text`, `button`, `media`, `icon`, `line`; kulcs nélkül `widget`). A profil megadja a csoportok sorrendjét és a kihagyott tulajdonságokat (`without`, például a `object-fit` csak képnél). Minden profilban benne kell lennie a `layout`, `spacing`, `child`, `position` csoportnak (elrejtés töréspontonként, hely a szülőben). Új elemnél válaszd a hozzá illő profilt; új profil csak akkor kell, ha a sorrend más.
- **Vizuális választó:** `select` beállítás `"visual": true`-val; a rajzok a `builder/mockups.ts`-ben vannak `elem.beállítás.érték` kulccsal, 48 × 36-os vásznon. A teszt elbukik, ha egy választásnak nincs rajza, vagy egy rajz gazdátlan.
- **Tétellista:** az `item` kulcsú elemek paneljén a közvetlen gyerekek listája; egy tétel a saját tartalmi beállításait kapja helyben (`ContentSettings` `nested`). A tétel címe az első szövege (ha nincs, a benne lévő első elemé), különben a típusa és a sorszáma.
- **`legacy` beállítás:** csak akkor látszik a panelen, ha van benne érték (a lista régi gyors tételei).
- **Szekció hozzáadása:** a listából mindig a legfelső szintre kerül (`rootOf`).

## 12n. A rendszer betűtípusai (D-140)

- Jegyzék: `resources/builder/fonts.json` (család, tartalék, súlytartomány, részek fájlnévvel és `unicode-range`-dzsel); a fájlok a `public/assets/fonts` mappában vannak, a nevükben a verzióval.
- A designban: `{"key": "sans", "family": "Straqe Sans", "builtin": "straqe-sans", "files": []}`. A család neve a jegyzékből jön, fájlja nincs.
- Új verzió: `scripts/build-fonts.py <források> public/assets/fonts resources/builder/fonts.json public/assets/fonts/straqe.css`, a `FAMILIES` verziószámát emelve; utána `UPDATE_BUILDER_FIXTURES=1 php artisan test tests/Unit/Builder`.

## 12o. Tartalomdiák (D-143)

- **Elemek:** `content-slides` (a `slides: true` jelöli) és a rejtett `content-slide` tétel. A tétel sablonja a `slide.layout` és `slide.level` változóból tudja, milyen elrendezésben van (`RenderContext::$slide`).
- **Források** (`source`): `picked`, `query` (`QueryRunner`, lapozás nélkül), `rows` (ismétlődő mező), `folder` (`BuilderMedia::sets`). A kitöltés beállításai `slot` típusúak (`image_from`, `heading_from` …): üresen a `SlideData::fitting()` választ, `none` = semmi.
- **Új elrendezés:** egy érték a `layout` listában, stílus a `content-slides/style.css`-ben (`[data-cs=…]`), rajz a `mockups.ts`-ben, felirat a `builder.own.content-slides.layout`-ban, és ha mozog, egy mód a `resources/builder/scripts/content-slides.js`-ben. A minta: `tests/fixtures/builder/83` és `84`.
- **Szkript:** a hosszabb szkriptek a `resources/builder/scripts` mappában vannak, az `ElementScripts::inline()` teszi a lapra, a megjegyzések nélkül.
- **Feltételes mező:** a `when` a szülő beállítását is nézheti (`parent: true`), és `is` nélkül azt, hogy a másik mező ki van-e töltve.
- **Saját név:** egy elem a közös beállítás- és választásneveket felülírhatja: `builder.own.{elem}.{beállítás}` (`name` vagy a választás).

## 12p. Fejléc-elemek, háttér, változóválasztó (D-144)

- **Logó** (`logo`): SVG, PNG vagy WebP, külön kép görgetés utánra; alapból a főoldalra visz, a hivatkozás átírható. Kép nélkül a webhely neve látszik. „Más logó bizonyos oldalakon”: soronként más kép, név és hivatkozás; az oldal pontos egyezése az első, utána a legközelebbi szülőoldal („az alattuk lévő oldalakon is”), végül a tartalomtípus (`Logos::pick()`, `logos.ts`). Beállítástípus: `logos`.
- **Olvasási idő** (`reading-time`) és **Olvasási folyamatjelző** (`reading-progress`): az idő az oldal tartalmának szavaiból készül (`ShownPage::words()`, a fejléc és a lábléc nélkül); a vásznon minta látszik.
- **Melyik oldal látszik:** a `ShownPage` (azonosítók, szülők, típus, szavak, a webhely neve) a `RenderContext::$page`, a TS párja a `context.page`. Egy fejlécbe való elem ebből tudhatja, hol jelenik meg.
- **Háttér** egy helyen, a Stílus panelen: szín, kép, videó vagy színátmenet (irány, tetszőleges számú szín fedéssel és hellyel), kép és videó fölött külön színátmenet. A videó beállítás marad (`video`), de a panelje a `BackgroundEditor`.
- **Változók:** minden stílusmező végén a hatszög gomb (`VariableIcon`; kitöltött, ha a mezőben most változó van) kereshető listát ad a design változóiból, értékkel, a mezőhöz illő csoporttal az elején; a Design oldalon is. Az állapotok rajzokból választhatók.
- **Paritás:** a `85-backgrounds` és a `86-logo-reading` minta. Teszt: `HeaderElementsTest`.

## 12q. Mozgás (D-145)

- **Hol:** a jobb panel „Mozgás” része, rajzokból; csak az kínálkozik fel, aminek az elemnél értelme van (szövegnél a soronként, szavanként, betűnként és a kivilágosodás; képnél az ablak; doboznál a kitágulás, az üveghatás és a színváltás).
- **Megjelenés görgetésre** (`data-cms-animate`): halványan, négy irányból, nagyítás, elmosásból, formából kinyílva (hét forma), szöveg soronként, szavanként, betűnként; gyermekek egymás után.
- **Görgetéshez kötve:** parallax, elhalványulás, nagyítás (tiszta CSS), és a szkriptes `data-cms-motion`: `frame` (kép a keretében), `expand` (teljes szélességre táguló kártya), `lit` (kivilágosodó szöveg), `window` (háttérkép ablakként), `frost` (befagyó üveg), `color` (az oldal színe a képernyő közepéhez legközelebbi szekcióé).
- **Egérre:** `pointer`, `tilt`, `light`; csak ahol valódi egér van.
- **Az egész webhelyen** (Design → Mozgás): gyorsulás, tempó, beúszás távolsága, oldalváltás (View Transitions), elmosódó szél. A választások a `config.json` `motion` kulcsában vannak, a CSS-t a `DesignCompiler::motion()` / `motionOf()` írja.
- **Szkriptek:** `split-text.js`, `animations.js`, `motion.js`; mindegyik csak akkor kerül az oldalra, ha kell. Szkript nélkül és `prefers-reduced-motion` mellett minden a helyén, olvashatóan áll.
- **A vásznon** a megjelenés a „Lejátszás” gombbal nézhető meg; ami görgetéshez vagy egérhez kötött, az csak a kész oldalon.
- **Paritás:** a `87-motion-effects` és a `builder-design/08-motion` minta. Teszt: `MotionTest`.

## 12r. Események és foglalás elemei (D-149, D-150)

- **Események:** `event-info`, `event-program`, `event-list`, `event-live`; részletek: [EVENTS.md](EVENTS.md).
- **Foglalás:** `booking-form`, `booking-calendar`, `booking-hours`, `booking-next`; részletek: [BOOKING.md](BOOKING.md).
- Mindkettő beágyazásként jut a builderbe (`Embeds`): a HTML-t a modul rajzolja, a sablon csak a keretet és az elrendezés jelölőit. Kikapcsolt modulnál az elemek nem kínálkoznak fel.
- **Paritás:** a `88-events` és a `89-booking` minta.

## 12s. Diagram (D-151)

- **Elem:** `chart`, tíz fajtával (`kind`): `bars` (sáv, oszlop, tól–ig érték), `compare` (két adatsor), `mirror` (tükrözött, például korfa), `ring`, `radial`, `meter` (cellás mérő), `timeline` (ütemterv, mérföldkővel), `bullet` (cél és tény, zónákkal), `stacked` (részek egy egészből), `rating` (értékelések megoszlása). Külső könyvtár nincs: HTML és SVG, szkript nélkül is teljes.
- **Adat:** `source`: `picked` (a `points` beállítás sorai), `query` (bejegyzések) vagy `rows` (ismétlődő mező). Az elem `feeds: true` kulcsa miatt fut a lekérdezése. A mezők közül a `ChartData::points()` / `chartData.ts` választ, a `label_from`, `value_from`, `to_from`, `color_from` felülírja.
- **Számok:** a tárolt alak tizedespontos szöveg, legfeljebb három tizedessel. Az emberi alakot („1 250 Ft”, „12,5%”) a `ChartData::read()` / `readNumber()` olvassa a tartalom nyelve szerint. Az „1.250” magyarul és németül ezerkétszázötven, angolul 1,25: emiatt egy szám mező pontosan három tizedesre írt értéke (1.125) nem angol oldalon ezresnek számít.
- **`points` beállítástípus:** `label`, `value`, `to`, `text`, `color`, `color2`, `ink`, `image`, legfeljebb 100 sor. A `BlockValidator` tisztítja, a képeit a `BlockTree` gyűjti, a szövegeit a keresés és csere is eléri, az ügyfél szerkesztheti. A panelje a `ChartPoints.vue`: táblázatból beillesztés és CSV a `chartTable.ts`-ben.
- **Minták:** a `resources/builder/chart-samples.json` fajtánként ad mintát; fajtaváltáskor csak az érintetlen minta cserélődik (`swapSample`). Az `element.json` mintája a `bars` mintája (teszt figyeli).
- **Megjelenés:** a szövegek és a vonalak a szöveg színéből (`currentColor`) számolódnak, ezért sötét háttéren nem kell külön beállítás. A sávok színei `--ch-1` … `--ch-8`; a készlet világos és sötét háttéren, színtévesztőknek is ellenőrzött. A mintázat (`patterns`) szín nélkül is elkülöníti a sorozatokat.
- **Akadálymentesség:** a számok mindig ott vannak egy táblázatban (láthatóvá tehető: `table`), a rajz a felolvasónak listaként szól, a tengely rejtett. A buborék billentyűzettel is megnyílik, Esc bezárja.
- **Szkript:** `resources/builder/scripts/chart.js`, csak ha az oldalon van diagram: belépő mozgás (`prefers-reduced-motion` mellett nincs), számláló, buborék igazítása, mentés PNG-be és SVG-be. Az SVG HTML-t tartalmaz (`foreignObject`): böngészőben nyílik meg, vektoros szerkesztőben nem.
- **Új fajta:** egy érték a `kind` listában, egy ág a `ChartMarkup`-ban és a `chart.ts`-ben, rajz a `mockups.ts`-ben, minta a `chart-samples.json`-ban, feliratok a `builder.own.chart`-ban, és egy példa a `tests/fixtures/builder/90`–`92` mintákban.

## 13. Elfogadási feltételek (M4)

- [ ] Egy több szekciós oldal (fejléc, hero, kártyarács, ajánlatkérő sáv, lábléc) kód nélkül felépíthető, töréspontonként eltérő elrendezéssel.
- [x] Ugyanarra az elemfára a PHP és a JS bájtra azonos HTML-t és CSS-t ad (paritástesztek, legalább 50 minta). (55 elemfa- és 6 design-minta.)
- [x] Egy globális osztály vagy egy palettaszín módosítása minden oldalon megjelenik. (A közös design CSS-ből; a nyilvános oldalon az M5-ben.)
- [x] A Referencia típus sablonja a bejegyzés mezőiből töltődik. (A builderben a minta-bejegyzéssel; a nyilvános oldalon az M5-ben.)
- [x] Az ügyfél szerepkör a stílusokat nem látja, és a szerver akkor sem fogad el tőle stílusváltozást, ha a böngészőből mégis elküldi. (`ClientModeTest`)
- [x] Egy 200 elemes oldal a szerkesztőben akadás nélkül kezelhető (kijelölés és gépelés 50 ms alatt). (Újrarajzolás kb. 0,5 ms, `performance.test.ts`.)
