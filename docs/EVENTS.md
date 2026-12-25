# Események (M16.1, D-149)

Kikapcsolható modul (`app/Events`), új telepítésen kikapcsolva. Eseményt, programot és folyamatot **mutat**; jelentkezést és jegyet nem kezel, arra egy gomb vihet másik oldalra.

## 1. Mit tud

- **Esemény** (`event`, `/esemenyek`): kezdet, vég, egész napos, helyszín, cím, online link, gomb, kép, leírás, moderátor, szervező. Állapota jelezheti, hogy elmarad vagy más időpontra került.
- **Mi ez? = folyamat:** időpont nélküli lépések („hogyan dolgozunk”), a naptárban nem jelenik meg.
- **Előadók** (`speaker`) és **eseménykategóriák** (`event_category`).
- **Program:** pontonként nap, kezdés, vég, cím, szöveg, szín, címke, szekció (párhuzamos termek), előadók.
- **Ismétlődés:** naponta, hetente (kiválasztott napokon), havonta (adott napon vagy például az első hétfőn) vagy évente. Egy-egy alkalom külön lemondható; ilyenkor „Elmarad” jelzéssel látszik.
- **Naptárfájl:** egy esemény, a teljes program vagy egy programpont letölthető (.ics); az összes eseményre fel lehet iratkozni.
- **Program táblázatból:** az esemény szerkesztőjének oldalsávjában CSV-ben letölthető és visszaolvasható.

## 2. Elemek a builderben

| Elem | Mire való |
|---|---|
| Esemény adatai (`event-info`) | sablonba: időpont, helyszín, állapot |
| Program (`event-program`) | egymás alatt, rács szekciónként, váltakozó oldalon, lapozható sor, kártyák, lépések; szűrő, napok, élő jelzés |
| Eseménylista (`event-list`) | közelgő vagy elmúlt események listában, kártyákon vagy havi naptárban |
| Most zajlik (`event-live`) | az éppen futó programpont, a következő, és mennyi van hátra addig |

## 3. Felépítés

- **Alkalmak:** az `event_occurrences` tábla egy sora egy alkalom, UTC-ben. Csak az `Occurrences` írja, a bejegyzés mentésekor. A listák és a naptár ebből olvasnak; ismétlődést lekérdezéskor senki nem számol.
- **HTML:** az `EventMarkup` rajzolja, beágyazásként (`EventEmbed`), ezért a builder és a nyilvános oldal ugyanazt mutatja.
- **Élő jelzés:** a kész oldal gyorsítótárban van, ezért a „Most zajlik” és a „Véget ért” jelzést a `resources/builder/scripts/events.js` teszi ki a böngészőben. Szkript nélkül a program olvasható marad.
- **Közös:** a naptárfájl és a dátumok írása a `Core\Calendar`-ban van, a foglalás is ezt használja.

## 4. Ami nem jött át

Jelentkezés, létszámkorlát és jegy (szándékosan), shortcode, saját betű- és színbeállítások (a Design és a Stílus panel adja).
