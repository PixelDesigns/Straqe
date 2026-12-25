# Foglalás (M16.2, D-150)

Kikapcsolható modul (`app/Booking`), új telepítésen kikapcsolva. Beállítás: Foglalás → Szolgáltatások és Foglalás → Beállítások.

## 1. Szolgáltatásfajták

| Fajta | Példa | Mit választ a látogató |
|---|---|---|
| Időpont (`time`) | hajvágás, tárgyaló órára | napot és kezdést; ha engeded, a hosszát, vagy ugyanazt több egymás utáni héten |
| Napok (`days`) | kölcsönzés, szállás | első napot és a napok számát |
| Csoportos óra (`group`) | jóga, tanfolyam | egy meghirdetett alkalmat, létszámmal |
| Sorszám (`queue`) | ügyfélfogadás | napot; a napon belül sorszámot kap |
| Ajánlatkérés (`request`) | felújítás | kívánt napot és napszakot; nem foglal helyet |

Szolgáltatásonként: hossz, lépésköz, szünet előtte és utána, ár, legkorábbi és legtávolabbi foglalás, saját nyitvatartás, munkatársak, helyszínek, jóváhagyás.

## 2. A látogató útja

- **Foglalási űrlap** a builderben (négy elrendezés) vagy a `/foglalas` címen. JavaScript nélkül is végigvihető.
- **Saját oldal:** a levélben kapott titkos linken megnézhető, naptárba tehető, áthelyezhető és lemondható, a beállított határidőig.
- **Foglalásaim:** e-mail-címre kért, ideiglenes linkkel a közelgő foglalások. Az oldal nem árulja el, van-e foglalás egy címen.
- **Várólista** (bekapcsolható): betelt napnál; ha felszabadul hely, sorban kapnak levelet, két-két órás előnnyel.
- **Fizetés:** nincs, teljes ár, vagy előleg (százalék vagy összeg), az Online fizetés oldalon beállított szolgáltatónál. A ki nem fizetett foglalás helye a beállított idő után felszabadul.

## 3. Az admin

- **Foglalások:** közelgő, válaszra váró, korábbi, lemondott; elfogadás, elutasítás, áthelyezés, kézi felvétel, visszatérítés, CSV.
- **Beállítások:** nyitvatartás, szabadnapok, helyszínek, munkatársak saját idővel, levelek (kikapcsolhatók, átírhatók), szabályok.
- **Naptár feliratkozáshoz:** titkos cím, amelyet a Google Naptár vagy a telefon követ. Aki ismeri, látja a foglalásokat; új cím kérhető.
- **Elfogadás levélből:** az értesítő levél linkje egy oldalt nyit, a döntés ott egy gomb. Egy levelező előnézete így nem fogadhat el semmit.

## 4. Felépítés

- **Foglalást csak a `Bookings` ír:** egy zár alatt ellenőrzi, hogy szabad-e, így ugyanazt az időpontot ketten nem kaphatják meg.
- **Szabad idő:** a `Slots` (kezdések) és az `Availability` (napok, alkalmak, sorszámok) számolja. Az időpontok UTC-ben vannak, a nyitvatartás a webhely időzónájában, ezért óraátállításkor is helyes.
- **Percenkénti feladat** (`MinutePassed`): lejárt fizetés, emlékeztető, várólista, befejezett foglalás.
- **Elemek:** `booking-form`, `booking-calendar`, `booking-hours`, `booking-next`; a HTML a `BookingEmbed`-en át jön. Az űrlap lépéseit a `resources/builder/scripts/booking.js` cseréli oldaltöltés nélkül.
- **Személyes adat:** a `BookingData` jelenti be (megőrzés alapból 24 hónap). A foglalás oldala nem kerül gyorsítótárba és keresőbe.

## 5. Számla

A foglalás fizetéséről a rendszer nem készít számlát, és a számlázónak sem küld semmit (D-148). A webshop számlázása ettől független.

## 6. Ami nem jött át

CRM- és Zapier-kapcsolat, e-mail-aláírásba tehető jelvény, WooCommerce- és PayPal-fizetés, shortcode.
