# Analitika, social, GDPR, hozzászólások, API – részletes terv (M10)

**Állapot:** terv, 2026-12-18. Döntések (D-094 – D-097):
- a **WordPress-importáló (M8) nem kell**, a **frissítési ügynök és központi dashboard (M9) külön projekt**, ebből a tárolóból kimarad;
- az M10 kibővül: **mérőkódok saját sütikezelővel** (Google Consent Mode v2 kompatibilisen), **GA4-statisztika az admin kezdőlapján**, **közösségi profilok és megosztó gombok**; utána a specifikáció szerinti **GDPR-eszközök, hozzászólások, publikus API**;
- sorrend: előbb az analitika és a social.

---

## 1. Egyszerű magyarázat

Egy ügyféloldalnak kell egy sütisáv, amely csak hozzájárulás után engedi be a Google Analyticset, a Meta Pixelt és a Tag Managert, és ezt a Google által elvárt módon jelzi nekik (Consent Mode v2), különben a hirdetési mérés romlik. Az ügyfél az admin kezdőlapján szeretné látni, hányan jártak az oldalán: ezt a GA4-ből kérjük le. A közösségi profilok egyszer megadva mindenhol megjelenhetnek, és a bejegyzések megoszthatók.

## 2. Részek

| Rész | Tartalom | Kész, ha |
|---|---|---|
| **M10.1 Sütikezelő és mérőkódok** | Beállítások → Sütik és mérőkódok: GA4, Google Tag Manager, Meta Pixel azonosító, saját kód (fejléc/body); sütisáv és beállítóablak (szükséges, statisztika, marketing) nyelvenként; Consent Mode v2 | Elfogadás előtt egyetlen mérőkód sem fut, a Google „denied” alapállapotot kap; elfogadás után „granted”, a választás megmarad, a láblécből újra megnyitható |
| **M10.2 GA4 a kezdőlapon** | GA4 Data API saját kóddal (szolgáltatásfiók kulcsa titkosítva); látogatók, oldalmegtekintések, a legnépszerűbb oldalak, források, eszközök, 7/28/90 nap; gyorsítótárazva | A kezdőlapon a valódi GA4-adatok látszanak; hibás kulcsnál érthető magyar hibaüzenet |
| **M10.3 Social** | Beállítások → Közösségi profilok (Facebook, Instagram, LinkedIn, YouTube, TikTok, X, Pinterest …); **Közösségi ikonok** elem; **Megosztás** elem (Facebook, LinkedIn, X, WhatsApp, e-mail, link másolása, követőkód nélkül); a profilok a schema.org `sameAs` mezőjébe | A profilok egy helyen állíthatók, az elemek a builderben és a nyilvános oldalon azonosak |
| **M10.4 GDPR-eszközök** | Adatkezelési oldal kijelölése (a sütisáv és az űrlapok linkje), egy e-mail-cím adatainak keresése, exportja és törlése (beküldések, hozzászólások, feliratkozások jelzése), beküldések automatikus törlése választható idő után | Egy érintett kérésére az adatai egy helyről exportálhatók és törölhetők, naplózva |
| **M10.5 Hozzászólások** | Kikapcsolható modul: hozzászólás a kijelölt típusokhoz, válaszok, moderálás (jóváhagyás, spam, törlés), spamvédelem (az űrlapokéval azonos), értesítés, builder elem | Egy bejegyzéshez hozzászólás küldhető, jóváhagyás után megjelenik, a gyorsítótár ürül |
| **M10.6 Publikus API** | Csak olvasható JSON API a közzétett tartalomhoz (bejegyzések, kifejezések, menük, média), kulccsal, nyelvenként, lapozva, korlátozva | Egy kulccsal a közzétett tartalom lekérhető, kulcs nélkül vagy visszavont kulccsal nem |

## 3. Sütikezelő és mérőkódok (M10.1)

- **Kategóriák:** szükséges (mindig), statisztika (GA4 → `analytics_storage`), marketing (Meta Pixel, Google Ads → `ad_storage`, `ad_user_data`, `ad_personalization`).
- **Consent Mode v2:** az oldal elején `gtag('consent', 'default', {… 'denied', wait_for_update: 500})`; a választás után `gtag('consent', 'update', …)`. Alapból a mérőkódok csak hozzájárulás után töltődnek be („basic” mód); beállítható a „speciális” mód is, amelyben a Google-kód hozzájárulás nélkül is betölt, de süti nélkül, modellezett adatokkal.
- **Meta Pixel:** `fbq('consent', 'revoke')` alapból, marketing-hozzájárulásnál `grant`. **GTM:** a konténer mindkét módban csak hozzájárulás után töltődik be (D-131); a címkék ezen felül a GTM saját hozzájárulás-beállításait követik.
- **Sütisáv:** „Elfogadom”, „Elutasítom”, „Beállítások” – egyenrangú gombokkal (GDPR); a beállítóablakban kategóriánként kapcsolók, rövid leírással és az adatkezelési oldal linkjével. A választás egy első féltől származó sütiben (`cms_consent`, 6 hónap, verzióval) tárolódik, a szöveg vagy a kódok változásakor újra kérdez.
- **Gyorsítótár:** a sáv a kész HTML része, a megjelenítéséről egy kis szkript dönt a böngészőben, így az oldal továbbra is fájlból jön.
- **Szövegek:** nyelvenként (magyar, angol, német alapból), a beállításokban átírhatók.
- **Builder:** a „Süti-beállítások” link bármely gombra/linkre tehető (`#suti-beallitasok`), és van egy kész Lábléc-linkelem is.

**Elkészült (2026-12-18):**
- Beállítások → Sütik és mérőkódok (`settings.general`): GA4, GTM, Meta Pixel azonosító (formátum-ellenőrzéssel), alap vagy speciális Google-mód, „a sáv mérőkód nélkül is jelenjen meg”, adatkezelési oldal, a sáv címe és szövege nyelvenként; saját kód csak fejlesztőnek (`developer.code`). Minden változás új verziót ad (`consent.version`), a látogatók újra választanak.
- `App\Rendering\Consent\Tracking` és a `rendering/partials/tracking-head|body` nézetek: a Consent Mode alapállapota `denied`, a sütiből (`cms_consent`, `{v,s,m}`, 6 hónap) azonnal `update`. A várakozó kódok `type="text/plain" data-cms-consent="statistics|marketing|any"` szkriptek, a hozzájárulás után a sáv szkriptje élesíti őket; visszavonáskor az oldal újratölt. A saját kód szkriptjeit a `CustomCode::gated()` alakítja így.
- Speciális módban a GA4 azonnal betölt (`ads_data_redaction`, `url_passthrough`), a GTM és a Meta Pixel ekkor is hozzájáruláshoz kötött (GTM alapmódban „bármely” hozzájárulásra).
- A sáv a nyilvános oldalon, a 404-en és a jelszóoldalon van, az előnézetben nincs; egyenrangú „Elutasítom / Beállítások / Elfogadom” gombok, kategóriák csak arra, amire van kód; újranyitás bármely `#suti-beallitasok` linkkel vagy `data-cms-consent-open` elemmel. Szövegek magyarul, angolul, németül.

**Consent Mode v2 kiegészítés (2026-12-18):** az alapállapot a `personalization_storage`-et is tiltja; a frissítés mind az öt jelzést küldi (Statisztika → `analytics_storage`; Marketing → `ad_storage`, `ad_user_data`, `ad_personalization`, `personalization_storage`), és a választáskor (és a visszatérő látogatónál) `dataLayer`-eseményt is: `cms_consent_update` (`cms_consent_statistics`, `cms_consent_marketing`), amire a Tag Managerben trigger indítható. A beállítások oldala összefoglalja a leképezést.

## 4. GA4 a kezdőlapon (M10.2)

- **Beállítás:** a GA4 tulajdon (property) azonosítója és egy Google Cloud szolgáltatásfiók JSON-kulcsa (titkosítva, a böngészőbe soha nem kerül vissza). A felület lépésenként leírja, hogyan kell a szolgáltatásfióknak „Megtekintő” jogot adni a GA4-ben.
- **Lekérés:** saját kód: JWT (RS256, `openssl_sign`) → OAuth-token → `runReport` (Laravel HTTP-kliens), új csomag nélkül. Az eredmény 1 órára gyorsítótárazva, a kezdőlap nem várakozik a Google-re (ha nincs friss adat, a sorból tölti).
- **A kezdőlapon:** látogatók, munkamenetek, oldalmegtekintések az időszakban és az előzőhöz képest, napi grafikon, a 10 legnépszerűbb oldal, források (keresés, közvetlen, social, hivatkozás), eszközök. Választható 7 / 28 / 90 nap. Jog: `analytics.view` (adminisztrátor és szerkesztő).

**Elkészült (2026-12-18):**
- Beállítások → Statisztika (`settings.general`): GA4 tulajdonazonosító (csak számok) és a szolgáltatásfiók JSON-kulcsa (titkosított beállítás, `autoload: false`; a felület csak a fiók e-mail-címét mutatja), „Kapcsolat ellenőrzése” gomb, lépésenkénti útmutató.
- `App\Core\Analytics\GoogleAnalytics`: saját JWT-aláírás (`openssl_sign`, RS256, `analytics.readonly`), a token 50 percig, a jelentés egy órán át a gyorsítótárban; egyetlen `batchRunReports` kérés (összesítő az előző időszakkal, napi bontás, 10 legnézettebb oldal, források, eszközök). Hibánál magyar üzenet (pl. 403: a fiók e-mail-címével, hogy hol kell hozzáadni).
- A kezdőlap kártyája az oldal után, külön kérésben tölt (`dashboard/analytics`, jog: `analytics.view`, alapból adminisztrátor és szerkesztő), így a Google lassúsága nem lassítja az admint. 7/28/90 nap, frissítés gomb, SVG-grafikon könyvtár nélkül.

## 5. Social (M10.3)

- **Profilok:** Beállítások → Közösségi profilok, sorrendezhető lista (szolgáltatás + cím).
- **Közösségi ikonok elem:** a megadott profilok ikonjai (beépített SVG-k, külső betöltés nélkül), méret, szín, csak ikon vagy felirattal; a szerver rajzolja, mint a menüt.
- **Megosztás elem:** az aktuális oldal címével megosztó linkek, `rel="noopener"`, követőkód és külső szkript nélkül; a „Link másolása” egy kis szkripttel.
- **schema.org:** a cég adataiban `sameAs` a profilokkal.

**Elkészült (2026-12-18):**
- Beállítások → Közösségi profilok (`settings.general`, `social.profiles`): Facebook, Instagram, LinkedIn, YouTube, TikTok, X, Pinterest, Threads; csak `https://` cím, sorrendezhető. A cég schema.org adataiba `sameAs`-ként kerülnek.
- `App\Core\Social\SocialNetworks`: a hálózatok neve és ikonja (Simple Icons, CC0, egyetlen 24×24-es útvonal, beágyazva, `fill="currentColor"`, így a szövegszínt követi).
- **Közösségi ikonok** elem (`social`): a listát a szerver rajzolja (`SocialMarkup`, `RenderContext::$social`); csak ikon (a név felolvasóknak megmarad), ikon és név, vagy csak név. A vásznon üres listánál a beállítás helyét mutatja.
- **Megosztás** elem (`share`): Facebook, LinkedIn, X, e-mail és „Link másolása”, egyenként kapcsolható; a megosztott cím és cím-szöveg URL-kódolva érkezik (`ShareTarget`, `RenderContext::$share`). A másolás kis szkriptje csak azon az oldalon kerül ki, ahol az elem szerepel, és a kanonikus címet másolja. Követőkód és külső betöltés nincs.
- Paritásminta: `59-social`.

## 6. GDPR-eszközök (M10.4)

**Elkészült (2026-12-18, D-098):**
- Beállítások → Adatvédelem (`privacy.manage`, alapból csak adminisztrátor): e-mail-cím szerinti keresés (pontos egyezés, kis- és nagybetű mindegy), a találatok forrásonként, mezőnként.
- **Kiadás:** ZIP (`adatok.html` olvasható összesítő, `adatok.json` géppel olvasható, `fajlok/…` a feltöltött fájlok). **Törlés:** megerősítés után minden találat a fájlokkal együtt.
- Az e-mail-cím POST-törzsben megy, a tevékenységnaplóba csak a darabszám kerül (`privacy.exported`, `privacy.erased`).
- **Automatikus törlés:** forrásonként 6/12/24/36 hónap vagy soha (alap); az éjszakai karbantartás futtatja (`PersonalData::purge()`).
- **Tevékenységnapló:** alapból 730 nap (a régi, változatlan 180 napos beállítás is 730 lett), az IP-cím 90 nap után törlődik.
- Bővítési pont: `Core\Privacy\PersonalData::register(kulcs, fn () => PersonalDataSource)`; az Űrlapok modul a `Forms\SubmissionData`-val jelentkezik.
- Az adatkezelési oldal a Sütik és mérőkódok oldalon jelölhető ki (M10.1).

## 6b. Hozzászólások (M10.5)

**Elkészült (2026-12-18, D-099):**
- Kikapcsolható **Hozzászólások** modul (`app/Comments`, a Blog modulra épül); tábla: `comments` (bejegyzés, szülő, név, e-mail, szöveg, állapot, értesítés, leiratkozó token, nyelv).
- A nyilvános oldalon minden blogbejegyzés alá kerül (alapkinézet és builder-sablon alá is): jóváhagyott hozzászólások szálanként, „Válasz” link (`?valasz=…`, ilyenkor az oldal nem kerül gyorsítótárba), űrlap név, e-mail (nem jelenik meg), szöveg és „kérek e-mailt a válaszokról” mezővel; hibánál a kitöltött értékekkel jön vissza. Szövegek magyarul, angolul, németül.
- Bejegyzések → **Hozzászólások** (`comments.moderate`, alapból adminisztrátor és szerkesztő): Jóváhagyásra vár / Jóváhagyott / Spam fülek; jóváhagyás, visszavonás, spam, törlés, válasz (azonnal megjelenik a válaszoló nevével, és jóváhagyja a megválaszolt hozzászólást).
- E-mailek: új hozzászólás a webhely címére (`mail.from_address`); válaszról a hozzászólónak, ha kérte, leiratkozó linkkel (`/hozzaszolas/leiratkozas/{token}`).
- GDPR: az Adatvédelem oldal megtalálja, kiadja és törli (bővítési pont: `CommentData`).

## 6c. Publikus API (M10.6)

**Elkészült (2026-12-18, D-100):**
- Beállítások → API (`api.manage`): kulcs létrehozása névvel (egyszer látszik), lista az utolsó használattal, visszavonás.
- Végpontok (csak GET, kulccsal, munkamenet nélkül, CORS-szal): `/api/v1/types`, `/api/v1/entries` (`type`, `lang`, `taxonomy` + `term`, `q`, `order` = newest/oldest/title, `per_page` ≤ 100, `page`), `/api/v1/entries/{id}`, `/api/v1/path?path=/en/about-us`, `/api/v1/terms?taxonomy=…&lang=…`.
- Egy bejegyzés: azonosító, típus, nyelv, cím, URL, kivonat, dátumok, mezők (a médiamezők fájlként: cím, méret, alt szöveg), kifejezések, SEO, fordítások, és `content.html` + `content.css` (a builderes vagy az alapkinézetű tartalom, fejléc, lábléc és hozzászólások nélkül).
- Csak a közzétett, nem jelszavas, nyilvános típusú (`access` nélküli) bejegyzések; a piszkozat, az időzített és a jelszavas 404.

## 6d. Lead-források (D-123)

- **Hol:** Webhely → Kereső és mérés → Lead-források (jog: `settings.general`). Itt kapcsolható be a rögzítés, itt adható meg a Google Ads konverzió neve, és itt van a jelentés (7, 30, 90, 365 nap: csatornák, források és kampányok, érkezési oldalak).
- **Rögzítés:** bekapcsolva a „marketing” kategóriához kötött kis szkript (`rendering/partials/lead-source`) a böngészőben (sessionStorage) megjegyzi az UTM-paramétereket, a hirdetési kattintásazonosítót, a hivatkozó oldal nevét és az érkezési oldalt; a Google Ads `gclid`-jét 90 napig (localStorage). Hozzájárulás nélkül semmit nem ír; a rögzítés bekapcsolása maga is megjeleníti a sütikezelő sávját. Az utolsó kampány nyer.
- **Elküldés:** a `data-cms-lead` jelölésű űrlapokkal (minden Űrlap elem és a pénztár összegzése) egy `cms_lead` rejtett mező megy; a szerver (`Core\Leads\LeadSources`) ellenőrzi, csatornába sorolja (fizetett, organikus, közösségi, AI-asszisztens, e-mail, hivatkozó, egyéb kampány, közvetlen) és a `lead_sources` táblába teszi, a beküldéshez vagy a rendeléshez kötve (rendelésnél az értékkel). A beküldés és a rendelés admin-oldala mutatja.
- **Törlés:** a beküldéssel együtt, illetve a rendelés anonimizálásakor vagy törlésekor (GDPR) törlődik.
- **Google Ads offline konverziók:** CSV a Google formátumában (`Parameters:TimeZone=…`, kattintásazonosító, konverzió neve, ideje a webhely időzónájában, értéke és pénzneme), a Google Ads → Konverziók → Feltöltés menübe.

## 6d2. Vásárlás és lead mérése (D-146)

- **Mit jelent:** `purchase` (rendelésszám, érték, ÁFA, szállítás, kupon, tételek) és `generate_lead` / `Lead` (az űrlap neve, foglalásnál a szolgáltatásé). Név, e-mail-cím és más vevői adat nem megy ki.
- **Hozzájárulás:** a GA4 a statisztika, a Meta a marketing, a Tag Manager a nála beállított kategória után kapja meg.
- **Hogyan:** az oldal egy `data-cms-measure` jelölésű JSON-t tartalmaz, ezt a `tracking-events` szkript adja tovább. A rendelés oldalán idegen kód nem fut: egy üres, saját oldal (`/cms-meres`, `MeasureController`) jelent, személyes adat és titkos cím nélkül.
- **Érték:** a termékek nettó ára, szállítás nélkül.

## 6e. Az átvilágítás után (D-131, D-132)

- **Tag Manager:** mindkét módban hozzájárulásra tölt be; a `tracking.gtm_category` mondja meg, melyikre (alapból marketing; lehet statisztika vagy bármelyik).
- **A választás** időbélyeget kap a sütiben; ha az oldalon nincs „Sütibeállítások” link, a rendszer kis gombot tesz ki.
- **Megőrzés:** forrásonkénti alapérték (beküldések 24 hónap); a spam 30 nap után, a 8 évnél régebbi rendelés mindig törlődik.
- **Átláthatóság:** az Adatvédelem oldal két táblázata (sütik és tároló; külső szolgáltatások) a mostani beállításokból (`Core\Privacy\Disclosures`; a modulok maguk jelentik be). A tárhely, a levelező és a külső mentési hely nincs benne.
- **Biztonsági áttekintés:** jelez, ha az űrlapok, a hozzászólások vagy a bolt be van kapcsolva, és nincs adatkezelési oldal kiválasztva.
- **Napló:** a hibás belépésnél maszkolt cím; a `cache` tábla lejárt sorai és a 30 napnál régebbi sikertelen feladatok éjszaka törlődnek.

## 7. Elfogadási feltételek (M10.1–M10.3)

- [x] Sütielfogadás előtt a GA4, a GTM és a Meta Pixel nem tölt be (basic mód), a Consent Mode alapállapota „denied”; elfogadás után „granted”, elutasítás után nem tölt be; a választás megmarad és újra megnyitható.
- [x] A sütisáv a gyorsítótárazott oldalon is helyesen működik, nyelvenként a saját szövegével.
- [x] Az admin kezdőlapján egy beállított GA4 tulajdon adatai látszanak (látogatók, megtekintések, népszerű oldalak, források), hibás beállításnál érthető üzenettel.
- [x] A közösségi ikonok és a megosztó gombok a builderben és a nyilvános oldalon azonosak, külső szkript nélkül.
