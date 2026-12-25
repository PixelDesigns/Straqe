# Menük, űrlapok, e-mailek – részletes terv (M6)

**Állapot:** kész (0.8.0), 2026-12-18. A specifikáció 12. fejezetének M6-sorát bontja ki. Döntések (D-080 – D-083):
- külön űrlapkezelő (mint a Fluent Forms), a builderben csak kiválasztod, melyik jelenjen meg;
- spamvédelem: beépített láthatatlan védelem, mellé választható külső captcha (Turnstile, hCaptcha, reCAPTCHA);
- a beküldések örökre megmaradnak, csak kézzel törlődnek;
- fájlfeltöltés már most.

---

## 1. Egyszerű magyarázat

Egy ügyféloldalhoz három dolog hiányzik még: **menü** a fejlécbe és a láblécbe, **kapcsolati és ajánlatkérő űrlap**, és **szép, egységes e-mailek** (értesítés a beküldésről, visszaigazolás a látogatónak, meghívó, jelszó-visszaállítás). Ezek a WordPressben a menükezelő, a Fluent Forms/Gravity Forms és egy SMTP-bővítmény dolgai voltak.

## 2. Részek

| Rész | Tartalom | Kész, ha |
|---|---|---|
| **M6.1 Menük** | Menükezelő (több menü, húzással rendezhető fa), Menü elem a builderben, mobilmenü JavaScript nélkül | A fejléc menüje a builderből kerül a helyére, mobilon lenyílik, az aktuális oldal kiemelve |
| **M6.2 Űrlapkezelő** | Űrlapok modul: szerkesztő az adminban, mezőtípusok, ellenőrzés, Űrlap elem a builderben, beküldés, beépített spamvédelem | Egy kapcsolati űrlap kitölthető, a hibás mezőket magyarul jelzi, a robotot kiszűri |
| **M6.3 Beküldések és értesítések** | Beküldések listája és részletei, CSV-export, értesítő és visszaigazoló e-mail mezőhelyettesítéssel, fájlfeltöltés | A beküldés az adminban megjelenik, a megadott címekre e-mail megy, a csatolt fájl biztonságosan letölthető |
| **M6.4 Captcha és e-mail sablonok** | Turnstile, hCaptcha, reCAPTCHA v2/v3 választható; egységes, márkázott e-mail-keret minden levélhez, előnézet és próbaküldés | A választott captcha nélkül a beküldés nem megy át; minden kimenő levél az oldal logójával és színével megy |

## 3. Menük (M6.1)

- **Hol:** Webhely → Menük. Több menü (pl. Fő menü, Lábléc, Jogi linkek), mindegyik húzással rendezhető fa, legfeljebb 3 szint.
- **Menüpont fajtái:** bejegyzés (oldal, referencia …; a címe változásakor a menü magától követi, törléskor jelez), archívum vagy kategória, saját cím (külső link is), felirat link nélkül (almenü csoportosításhoz). Beállítás: felirat, új lapon nyíljon, CSS-osztály.
- **Megjelenítés:** új **Menü** elem a builderben: melyik menü, vízszintes vagy függőleges, mobilon hamburgerrel (`details`/`summary`, JavaScript nélkül). Az aktuális oldal és a szülője kiemelve (`aria-current`). A kinézet a Stílus panellel és a globális osztályokkal állítható, mint bármely elemé.
- **Paritás:** a menü fáját a szerver adja a kirajzolóknak kész adatként (mint a listákét), így a builder és a nyilvános oldal ugyanazt a HTML-t adja.
- **Tárolás:** `menus` (név) és `menu_items` (szülő, sorrend, fajta, cél, felirat …); a tartalomréteg része (`app/Content/Menus`), nem kikapcsolható (szinte minden oldalnak kell). Menüt csak a `MenuService` módosít: az egész fát egyszerre menti és ellenőrzi (legfeljebb 3 szint és 300 pont, a link csak `/`, `#`, `http(s)://`, `mailto:` vagy `tel:` lehet). Bármely változás üríti a gyorsítótárat. Jog: `menus.manage` (alapból az adminisztrátoré).

**Elkészült (2026-12-18):**
- Webhely → Menük: menük listája, fa húzással és billentyűzettel (Fel, Le, Beljebb, Kijjebb), pontok hozzáadása (oldal keresővel, lista, kategória, saját link, felirat). Egy törölt cél pontja figyelmeztetést kap, a látogató nem látja.
- `MenuTree` (Content): a látogatói fa, a nem látható célok (piszkozat, kikapcsolt típus) nélkül; a kezdőlap címe `/`.
- `MenuMarkup` (Builder): a menü `<ul>` listáját a szerver rajzolja ki, a két kirajzoló csak beteszi (`RenderContext::$menus`), mint a listáknál (D-084). Az aktuális oldal `aria-current="page"`, a szülője `is-current-parent` osztályt kap.
- **Menü** elem: menü, irány (vízszintes, függőleges), hamburgermenü (mobilon 767 px alatt, tableten 991 px alatt, soha), a gomb felirata a felolvasóknak. A mobilmenü egy rejtett jelölőnégyzettel nyílik, JavaScript nélkül; az almenü egérrel és fókusszal is lenyílik, a link nélküli szülőpont ezért gombként jelenik meg.
- Osztályok a stílushoz: `.b-menu-list`, `.b-menu-item`, `.b-menu-link`, `.b-menu-sub`, `.has-children`, `.is-current-parent`, `.b-menu-button`.

## 4. Űrlapkezelő (M6.2)

- **Modul:** `app/Forms`, kikapcsolható (spec 5.5). Menü: Tartalom → Űrlapok (űrlapok és beküldések).
- **Szerkesztő:** bal oldalt a mezőtípusok, középen az űrlap (húzással rendezhető), jobb oldalt a kijelölt mező beállításai. Élő előnézet.
- **Mezőtípusok:** rövid szöveg, e-mail, telefon, hosszú szöveg, szám, legördülő lista, választógombok, jelölőnégyzetek, egy jelölőnégyzet (pl. „Elfogadom az adatkezelést”, linkkel), dátum, fájl, rejtett mező (pl. az oldal címe), szöveg/elválasztó (nem mező, csak tagolás).
- **Mezőbeállítások:** felirat, helykitöltő, súgó, kötelező, szélesség (teljes, fél, harmad), alapérték, típusfüggő szabályok (min/max hossz, szám tartomány, engedélyezett fájltípusok és méret, lehetőségek listája).
- **Űrlapbeállítások:** gomb felirata, siker esetén szöveg vagy átirányítás egy oldalra, a beküldések tárolása, értesítések (M6.3), spamvédelem (M6.4).
- **A builderben:** **Űrlap** elem, kiválasztod, melyik űrlap jelenjen meg. A mezők HTML-je szabványos osztályokat kap (`.f-field`, `.f-label`, `.f-input` …), a design rendszer alapstílusai és a globális osztályok formázzák; az elem Stílus panelje a dobozát állítja. Egy beépített, visszafogott űrlapstílus is van, ami a design rendszer színeit használja.
- **Beküldés:** JavaScript nélkül is működik (sima POST, hibánál az oldal újra megjelenik a kitöltött értékekkel és a magyar hibaüzenetekkel); ha a böngésző tudja, egy kis szkript oldalújratöltés nélkül küldi. A nyilvános oldal továbbra is munkamenet nélkül fut: CSRF helyett aláírt, időbélyeges űrlapazonosító védi.
- **Beépített spamvédelem:** rejtett csapdamező, túl gyors kitöltés kiszűrése (az aláírt időbélyegből), IP-nkénti korlát, linkek számának korlátja a szöveges mezőkben. A kiszűrt beküldés nem jelez hibát a robotnak, csak nem tárolódik.

**Elkészült (2026-12-18):**
- Űrlapok modul (`app/Forms`, `config/modules.php`): `forms` és `form_submissions` tábla, `FormService` (csak ez módosít űrlapot), `FormDefinition` (mezők és beállítások ellenőrzése, a beküldés szabályai). Jogok: `forms.manage` (adminisztrátor), `forms.submissions` (adminisztrátor és szerkesztő).
- Tartalom → Űrlapok: lista a beküldések számával; szerkesztő mezőtípus-gombokkal, mezőnként lenyitható beállításokkal, Fel/Le/Másolat/Törlés. Egy új űrlap a szokásos három mezővel indul (név, e-mail, üzenet); az Elfogadás mező kész adatkezelési linkkel jön.
- Mezőtípusok: rövid szöveg, e-mail, telefon, hosszú szöveg, szám, legördülő lista, választógombok, jelölőnégyzetek, elfogadás (egy jelölőnégyzet linkkel), dátum, rejtett mező, szöveg (nem mező). A fájl az M6.3-ban jön.
- A builder és az űrlapok nem ismerik egymást: a tartalomréteg `Embeds` bővítési pontján találkoznak (D-085). Az Űrlap elem csak bekapcsolt modul mellett jelenik meg az elemek között; a beállítástípusa általános (`embed`, `source: "form"`), a HTML-t a modul rajzolja (`RenderContext::$embeds`).
- Beküldés: az űrlap az oldal saját nyilvános címére küld (az előnézetből is). JavaScripttel a válasz JSON, a hibák és a köszönet a helyén jelennek meg; nélküle hibánál ugyanaz az oldal jön vissza a hibákkal és a kitöltött értékekkel, siker után 303-mal `?kuldve=form:…` címre (frissítés nem küld újra).
- Spamvédelem (mindig, láthatatlanul): rejtett csapdamező, 3 másodpercnél gyorsabb kitöltés (a kis szkript méri; JavaScript nélkül nem mér), legfeljebb 3 link, címenként percenként 5 beküldés. A robot ugyanazt a köszönetet kapja, de semmi nem tárolódik. Az űrlapos oldal továbbra is gyorsítótárazható, mert nincs szerveroldali időbélyeg.
- A beküldés a mezők akkori feliratával együtt tárolódik, IP-cím nélkül.

## 5. Beküldések, értesítések, fájlok (M6.3)

- **Beküldések:** űrlaponként lista (dátum, a fő mezők, olvasott/olvasatlan, csillag), keresés, részletek oldal, törlés, CSV-export (Excel-barát, UTF-8 BOM-mal). **Örökre megmaradnak**, csak kézzel törlődnek (D-082). A beküldés tárolja az oldal címét, ahonnan jött, és az időpontot; az IP-címet nem (adatminimalizálás).
- **Értesítő e-mail:** címzettek (több cím), tárgy és szöveg mezőhelyettesítéssel (`{nev}`, `{email}`, `{minden_mezo}`), a „válasz” a beküldő e-mail-címére megy.
- **Visszaigazoló e-mail** a beküldőnek (bekapcsolható), saját tárggyal és szöveggel.
- **A levelek a sorba kerülnek** (cron küldi), így a beküldés gyors marad; hibánál a sor újrapróbálja.
- **Fájlfeltöltés (D-083):** mezőnként engedélyezett típusok (alapból PDF, DOC/DOCX, JPG, PNG) és méret (alapból 10 MB, legfeljebb a tárhely korlátja), tartalomalapú MIME-ellenőrzés (mint a médiatárnál), véletlen fájlnév, tárolás a nyilvános mappán **kívül** (`storage/app/private/form-uploads`), letöltés csak bejelentkezve, jogosultsággal. A beküldés törlésével a fájl is törlődik. Az értesítőben link a letöltésre (csatolmányként csak kis fájl, választható). Vírusellenőrzés nincs (a tárhelyen nem futtatható), ezt a felületen jelezzük.
- **Jogok:** `forms.manage` (űrlapok szerkesztése), `forms.submissions` (beküldések olvasása, exportja); alapból az adminisztrátoré, a beküldések a szerkesztőé is.

**Elkészült (2026-12-18):**
- Tartalom → Űrlapok → (űrlap neve): a beküldések listája (Összes, Olvasatlan, Csillagos), keresés a válaszokban (a `form_submissions.search` szövegoszlopban, nem a JSON-ban), lapozás, csoportos törlés; részletek oldal (megnyitáskor olvasottá válik), csillag, olvasatlannak jelölés. A lista az űrlapok között jelzi az új beküldések számát.
- CSV-export Excelhez: UTF-8 BOM, pontosvessző, a `=`, `+`, `-`, `@` kezdetű értékek elé `'` kerül (képlet-befecskendezés ellen).
- Értesítés: címzettek (legfeljebb 10; ha üres, a Beállítások → E-mail feladó címe), tárgy és szöveg `{mezo}`, `{minden_mezo}`, `{urlap}`, `{oldal}` helyettesítéssel; a válasz a beküldő e-mail-címére megy; benne link az adminra és a fájlokra. Visszaigazolás a beküldőnek (bekapcsolható, a kiválasztott e-mail-mező címére). Mindkettő a sorba kerül (`ShouldQueue`), a cron küldi; a tárgy egy sorra van vágva (fejléc-befecskendezés ellen). A közös, márkázott levélkeret az M6.4-ben jön.
- Fájlmező: elfogadott típusok (PDF, DOC, DOCX, ODT, XLS, XLSX, ODS, TXT, JPG, PNG, WEBP; alapból PDF, DOC, DOCX, JPG, PNG), legnagyobb méret (1–50 MB, a tárhely korlátjáig; a felület kiírja). A tartalmat a médiatár típuslistája alapján `finfo` ellenőrzi, a PHP-kódot tartalmazó fájlt elutasítja. Tárolás: `storage/app/private/form-uploads/{beküldés}/{véletlen}.{kiterjesztés}`, a `form_submission_files` táblában az eredeti névvel. Letöltés csak bejelentkezve, `forms.submissions` joggal, `nosniff` és `sandbox` fejléccel. A beküldés (vagy az egész űrlap) törlésekor a fájlok is törlődnek; a beküldések törlése a tevékenységnaplóba kerül.

### Név mező és hírlevél (2026-12-18, D-086)
- **Név** mezőtípus: alapból két doboz (Vezetéknév, Keresztnév, `autocomplete` jelöléssel), beállítható egy dobozra is (ilyenkor az első szó a vezetéknév). A válasz „Kiss Anna” formában tárolódik, a két rész külön is (`parts`). Az új űrlapok ezzel indulnak.
- **Hírlevél-feliratkozás** mezőtípus: jelölőnégyzet, soha nem kötelező (GDPR).
- **Beállítások → Integrációk** (`settings.general`): Mailchimp, MailerLite, Brevo és Sender API-kulcsa, titkosítva, a böngészőbe soha nem kerül vissza; „Kapcsolat ellenőrzése” a listák lekérésével.
- Űrlaponként: szolgáltató, lista/csoport (a szolgáltatótól lekért lenyílóból), dupla megerősítés (Mailchimp: `pending`; Brevo: DOI-sablon azonosítóval; MailerLite és Sender: a fiók beállítása dönt), Mailchimp-címkék.
- Feliratkozás a sorból (`SubscribeToNewsletter`, 3 próbálkozás hálózati hibánál); ha van Hírlevél mező, csak bejelölve, ha nincs, minden beküldő (feliratkozó űrlap). Az eredmény a beküldésnél látszik (folyamatban, feliratkoztatva, a szolgáltató hibaüzenete). Saját HTTP-kód, új csomag nincs.

## 6. Captcha és e-mail sablonok (M6.4)

- **Captcha (D-081):** Beállítások → Űrlapok: Cloudflare Turnstile, hCaptcha, Google reCAPTCHA v2 vagy v3, a kulcsokkal; űrlaponként bekapcsolható. A szerver ellenőrzi a választ a szolgáltatónál (kimenő HTTP). A reCAPTCHA-nál a felület jelzi, hogy adatot küld a Google-nek (adatkezelési tájékoztató). A beépített védelem mindig fut mellette.
- **E-mail sablonok:** egy közös, márkázott levélkeret minden kimenő levélnek (meghívó, jelszó, új eszköz, űrlap-értesítés, visszaigazolás): logó, fő szín, lábléc (az oldal neve, címe). Beállítások → E-mail: előnézet és próbaküldés. A rendszerlevelek szövege fix (nyelvi fájlból), az űrlapleveleké szerkeszthető.

**Elkészült (2026-12-18):**
- **Captcha** (Beállítások → Integrációk, `Captcha` osztály): Cloudflare Turnstile, hCaptcha, Google reCAPTCHA v2 és v3, webhelykulccsal és titkos kulccsal (titkosítva, más szolgáltatóra váltáskor törlődik); v3-nál állítható legkisebb pontszám. Űrlaponként kapcsolható. A widget és a szolgáltató szkriptje csak azon az űrlapon töltődik be; a küldő szkript v3-nál előbb tokent kér, hiba után a widgetet újraindítja. A szerver a szolgáltatónál ellenőriz; ha a szolgáltató nem érhető el, a beküldés átmegy (a beépített védelem ekkor is fut). A reCAPTCHA-nál a felület figyelmeztet a Google-nek küldött adatokra.
- **Közös levélkeret** (`resources/views/vendor/mail`, `App\Core\Mail\MailBrand`): minden rendszerlevél és az űrlap-levelek is ezt kapják: fejlécben a logó (vagy az oldal neve), a gomb a beállított színnel (a felirat színe a kontraszthoz igazodik), lábléc a megadott szöveggel (vagy © év és oldalnév). Beállítások → E-mail → „A levelek megjelenése”: logó (médiatárból vagy címmel), gombszín, lábléc, élő előnézet; a próbalevél ugyanebben a keretben megy. Az űrlap-levelek a látogató szövegét escape-elve, Markdown nélkül teszik be.

## 7. Első éles próba

Az M6 után: telepítés a választott tárhelyre, valódi domainnel (`APP_URL`), éles e-mail-küldéssel, a gyorsítótár és a SEO ellenőrzésével (Google Search Console, megosztás-előnézet), egy-két hét figyeléssel.

## 7a. Fizetés az űrlapban (D-148)

- **Beállítás:** az űrlap szerkesztőjének Fizetés részében: fix összeg vagy egy számított mező értéke, pénznem, és hogy melyik szolgáltatóval lehet fizetni. A kulcsok az Integrációk → Online fizetés oldalon vannak. Kötelező e-mail mező kell hozzá.
- **Menete:** a beküldés előbb mentődik, utána a látogató a szolgáltató oldalára kerül. Az összeget a szerver számolja ki. Kifizetettnek csak a szolgáltató lekérdezett állapota jelöli.
- **Levelek:** az értesítő, a visszaigazoló és a hírlevél-feliratkozás csak a fizetés után megy.
- **Sikertelen fizetés:** a beküldés „nincs kifizetve” állapotban marad, a látogató a saját oldaláról újra próbálhatja.
- **Visszatérítés:** a beküldés oldalán, részben vagy egészben.
- **Számla nem készül**, és a számlázó sem kap adatot.

## 8. Ami kimarad (később)

Feltételes mezők (egy mező csak akkor látszik, ha …), több lépéses űrlap, számított mezők, beküldések automatikus törlése (az M10 GDPR-eszközeinél), vírusellenőrzés, mega menü.

## 9. Elfogadási feltételek (M6)

- [x] Egy több szintű menü a builder Menü elemével megjelenik, mobilon JavaScript nélkül lenyílik, az aktuális oldal kiemelve; a menü HTML-je a builderben és a nyilvános oldalon bájtra azonos.
- [x] Egy kapcsolati űrlap JavaScript nélkül és JavaScripttel is beküldhető; hibánál a kitöltött értékek megmaradnak, magyar hibaüzenettel.
- [x] Egy robot (csapdamező, túl gyors kitöltés, sok link) beküldése nem tárolódik és nem küld e-mailt; bekapcsolt captchánál captcha nélkül sem megy át.
- [x] A beküldés megjelenik az adminban, CSV-be exportálható, az értesítő és a visszaigazoló e-mail a sorból kimegy.
- [x] Egy feltöltött PDF csak bejelentkezve tölthető le, egy átnevezett PHP-fájl nem tölthető fel, a nyilvános címen a fájl nem érhető el.
- [x] Minden kimenő levél a közös, márkázott keretben megy.
