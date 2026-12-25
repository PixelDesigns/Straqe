# M15 – Webshop

Döntések (2026-12-19, D-109). A Webshop kikapcsolható **modul** (`app/Shop`, spec 5.5): ahol nincs bolt, ott nyoma sincs. Új Composer- vagy npm-csomag nem kell hozzá; a külső szolgáltatásokat a Laravel HTTP-kliense hívja.

## 1. Mit tud

| Terület | Döntés |
|---|---|
| Fizetés | utánvét, átutalás, Barion, SimplePay, Stripe |
| Számlázás | Számlázz.hu vagy Billingo, boltonként választható |
| Szállítás | saját elnevezésű módok fix díjjal és ingyenes határral, személyes átvétel, Foxpost, GLS, Packeta csomagpont |
| Termékek | fizikai (változatokkal), letölthető, szolgáltatás, vevő által megadott adatokkal |
| Ár és ÁFA | **nettó ár** adható meg, beállítható ÁFA-kulccsal; magyar, EU-s és nemzetközi ÁFA |
| Pénznem | boltonként egy: HUF, EUR, CZK, DKK, PLN, RON, SEK, USD, CNY, RUB (D-110) |
| Vevő | vásárolhat vendégként, vagy regisztrálhat (választható fiók) |
| Kiegészítők | akciós ár, kupon, termékszűrő, CSV-import és -export, elhagyott kosár levél |

## 2. Felépítés

### Termék
- A `product` **tartalomtípus**, saját kategóriákkal: így a szerkesztő, a builder-sablon, a SEO, a fordítás, a keresés és az előzmények készen járnak hozzá.
- Az ár, a készlet és a változatok **külön táblákban** vannak, nem a bejegyzés JSON-jában és nem a revíziókban: egy régi változat visszaállítása ne írja vissza a régi árat vagy készletet.
- A fordítások egy termékhez tartoznak: az ár, a cikkszám és a készlet közös, a szöveg nyelvenként más.
- Változat: legfeljebb 3 tulajdonság (pl. méret, szín), minden kombinációnak saját cikkszáma, ára, készlete és képe lehet.

### Ár és ÁFA
- A tárolt ár **nettó**, 4 tizedesig. A szerkesztő mellette mutatja a bruttót; a bruttó mezőbe írva visszaszámolja a nettót, így kijön a kerek 9990 Ft is. Pénzzel soha nem számolunk lebegőpontosan.
- A látogató alapból **bruttó** árat lát (magánszemélynek ezt kell mutatni); beállítható, hogy a nettó is látsszon mellette.
- ÁFA-mód boltonként:
  1. **Magyar:** 27, 18, 5, 0%, vagy alanyi adómentes bolt.
  2. **EU-s:** más tagállami magánszemély a saját országa kulcsával (OSS), EU-s cég érvényes közösségi adószámmal ÁFA nélkül. Az adószámot a szerver a VIES-ben ellenőrzi; ha az nem válaszol, ÁFA-val számol.
  3. **Nemzetközi:** EU-n kívülre szállítva ÁFA nélkül.
- Az országonkénti kulcsok szerkeszthető táblázatban vannak, mert változnak. A bolt módját és a kulcsokat az ügyfél könyvelőjének kell jóváhagynia.
- A rendelés minden árat, kulcsot és terméknevet **lemásol**: egy későbbi árváltozás a régi rendelést nem érinti.

### Kosár és gyorsítótár
- A nyilvános oldalak továbbra is kész fájlként, munkamenet nélkül mennek ki. A kosár a szerveren van, a böngésző csak egy véletlen azonosítót tárol sütiben (működéshez szükséges, hozzájárulás nem kell hozzá).
- A kosár, a pénztár, a rendelés és a fiók oldala soha nem tárolódik. A fejléc kosárszámát egy apró szkript tölti be; a vásárlás szkript nélkül is végigvihető.
- Az árat, a készletet, a kupont és a szállítási díjat mindig a szerver számolja, a böngészőből jövő összeget nem fogadja el.

### Készlet
- A rendelés lefoglalja a készletet, zárolással: az utolsó darabot ketten nem vehetik meg. A be nem fejezett online fizetés foglalása lejár, és a készlet visszakerül.
- Törléskor az kerül vissza, amit a rendelés tényleg levett (`stock_taken`), akkor is, ha a termék készletkezelését közben ki- vagy bekapcsolták.

### Fizetés
- Mindhárom szolgáltató a **saját oldalán** kéri be a kártyaadatot; hozzánk kártyaadat nem kerül.
- A rendelés soha nem attól lesz fizetett, hogy a vevő visszatért az oldalra: a szerver a szolgáltatótól kérdezi meg, illetve az aláírt értesítését ellenőrzi. Egyeznie kell a rendelésszámnak, az összegnek és a pénznemnek, és az ismételt értesítés nem csinál semmit kétszer.
- Ha egy kupon miatt a végösszeg 0 Ft, a rendelés azonnal fizetett, a szolgáltatóhoz nem megy kérés.
- Törölt rendelésre utólag érkező pénznél nem készül magától számla: a bolt levelet kap, és ő dönt.
- A kulcsok titkosított beállítások. Minden szolgáltatónak van teszt üzemmódja.
- A kulcsok helye az **Integrációk → Online fizetés** (D-147), mert az űrlap és a foglalás is ezeket használja; a Szállítás és fizetés oldalon csak az választható ki, mivel lehet a boltban fizetni.

### Vevői fiók
- A vevő **nem** admin-felhasználó: külön tábla, külön belépés, külön süti; az adminba semmilyen módon nem léphet át. Ugyanazok a belépési korlátok védik, mint az admint (D-108).
- A megerősítő link önmagában nem élesíti a fiókot: a regisztrációkor adott jelszó is kell hozzá (D-125).
- A vendég a rendelését e-mailben kapott titkos linken éri el.

## 3. Fogyasztóvédelem és adatvédelem

- **Elállási funkció:** 2026. június 19. óta a webshopban jól látható, folyamatosan elérhető online elállási funkciót kell adni, automatikus visszaigazolással ((EU) 2023/2673 irányelv). Benne lesz, a fiók nélküli vevőnek is. A kivételek (pl. egyedi termék) termékenként jelölhetők.
- **Akciós árnál** kiírjuk az előző 30 nap legalacsonyabb árát; az árak története ezért az első résztől kezdve gyűlik.
- A megrendelés gombján a fizetési kötelezettség szerepel; az ÁSZF és az adatkezelési tájékoztató elfogadása kötelező. Letölthető terméknél külön nyilatkozat kell az azonnali teljesítésről.
- Az ÁSZF és a tájékoztató szövegét az ügyfél (vagy jogásza) adja; a rendszer csak a helyét biztosítja.
- A vevők adatai bekerülnek a GDPR-eszközökbe (`PersonalDataSource`). A számlához szükséges adatokat a törlés nem viszi el a megőrzési idő alatt, a többit igen.
- Az elhagyott kosár levele csak külön hozzájárulással megy ki, és minden levélben van leiratkozás.
- A csomagpontok térképe külső szkript: csak akkor töltődik be, ha a vevő azt a szállítási módot választja. A választott pontot a szerver ellenőrzi.

## 4. Részek

| Rész | Tartalom |
|---|---|
| **M15.1** | Termékek: modul, tartalomtípus, kategóriák, nettó ár és ÁFA-kulcs, változatok, készlet, ártörténet, bolt beállításai. |
| **M15.2** | Bolt a nyilvános oldalon: ár-, kosárba- és változatválasztó elem a builderben, alap megjelenés builder nélkül, terméklista szűrőkkel, termékadatok a Google-nek. |
| **M15.3** | Kosár, pénztár, rendelések: vendégvásárlás, utánvét és átutalás, saját szállítási módok, levelek, rendeléskezelés az adminban. |
| **M15.4** | EU-s és nemzetközi ÁFA, adószám-ellenőrzés, elállási funkció, GDPR-bekötés. |
| **M15.5** | Online fizetés: Barion, SimplePay, Stripe; visszatérítés. |
| **M15.6** | Számlázás: Számlázz.hu és Billingo; sztornó, a számla elküldése. |
| **M15.7** | Csomagpontok: Foxpost, GLS, Packeta; a csomagadatok exportja. |
| **M15.8** | Vevői fiók: regisztráció, belépés, korábbi rendelések, mentett címek. |
| **M15.9** | Letölthető termék védett, lejáró linkkel; a vevő által megadott szöveg vagy fájl. |
| **M15.10** | Akciós ár és kupon, CSV-import és -export (WooCommerce-fájl is), elhagyott kosár levél. |

### Elkészült

**M15.1 (2026-12-19):**
- **Modul:** `app/Shop`, a Modulok oldalon kapcsolható be; alapból **kikapcsolva** (`'optional' => true` a `config/modules.php`-ban), hogy egy frissítés ne tegye fel olyan oldalra, amely nem kérte.
- **Termék** tartalomtípus (`/termekek`) képekkel, rövid leírással, leírással és **Termékkategóriákkal** (`/termekkategoria`). A site egy saját `product.json`-nal bővítheti, mint bármely más típust.
- **Ár és készlet** panel a szerkesztőben, a szövegekkel együtt mentődik: típus (fizikai, szolgáltatás), ÁFA-kulcs, nettó és bruttó ár (bármelyik beírható), cikkszám, súly, készletkövetés.
- **Változatok:** legfeljebb 3 tulajdonság, 100 változat; az összes kombináció magától elkészül, és új érték felvételekor a meglévők megtartják az árukat és a készletüket. Változatonként ár, készlet, cikkszám, súly, kép, be/ki. A tulajdonságok neve nyelvenként más lehet.
- **Készlet:** mentéskor a különbség számít, nem a beírt szám: ami a szerkesztés közben elfogyott, az elfogyott marad.
- **Terméklista:** bruttó ár, készlet („kevés”, „elfogyott”) és cikkszám oszlop.
- **Bolt beállításai** (Termékek alatt): pénznem (Ft vagy €), ÁFA-kulcsok, alanyi adómentesség, mikor számít kevésnek a készlet.
- **Jogok:** `shop.products` (ár, készlet; alapból szerkesztő és adminisztrátor), `shop.settings` (adminisztrátor).
- **Ártörténet** (`shop_price_history`) minden árváltozásról, a nettó árral és a vevő által fizetett bruttóval.
- **A kódban:** pénz csak a `Shop\Pricing\Price`-on át, egész tízezredekben (TS párja: `lib/price.ts`, közös minta: `tests/fixtures/shop/prices.json`). Terméket csak a `ProductService` módosít. Egyszerű terméknek is van egy változata: kosárba mindig változat kerül.

**M15.2 (2026-12-19):**
- **Pénznemek** (D-110): az EU összes pénzneme, dollár, jüan, rubel. Az ár a lap nyelve szerint íródik ki (`12,50 €`, angolul `€12.50`).
- **Termékoldal** sablon nélkül is: képek (kicsikkel, kattintásra nagyban), ár, rövid leírás, változat és készlet („Raktáron”, „Már csak 2 db”, „Elfogyott”), leírás. Beállítható, hogy a nettó ár is látsszon.
- **Változatválasztó:** szkript nélkül egy lista az összes változattal; a kis szkript tulajdonságonként külön listát készít belőle, és az ár, a készlet és a kép követi a választást.
- **Terméklista** kártyákkal (`/termekek` és a kategóriák oldalai), **szűrővel:** alkategóriák, tulajdonságok, ár, raktáron; rendezés név és ár szerint. Sima űrlap, minden szűrésnek saját címe van (`?t[meret][]=s&ar_ig=6000&rendezes=olcso`). Egy változatnak egyszerre kell megfelelnie mindennek. A szűrt lista nem kerül a gyorsítótárba, és `noindex`.
- **Builder:** Webshop csoport négy elemmel: **Termék ára** (listában is), **Termékképek**, **Változat és készlet** (a termék sablonjában), **Termékszűrő** (a listasablonban). Az ár, a cikkszám és a készlet szövegként is köthető.
- **Google:** `Product` adat árral és készlettel. **API:** `product` kulcs (ár, változatok, van-e készleten; a darabszám nem).
- **A kódban:** egy modul egy tartalomtípus nyilvános nézetét a `Content\Views\TypeView` felületen adja (`TypeViews::add()`); a modul saját HTML-je `module` fajtájú adat, amelyet a `module` beállítástípusú elem tesz ki. A szűrő a `shop_variants.gross_price` és a `shop_variant_choices` táblából dolgozik, ezeket a `ProductService` tartja karban.

**M15.3 (2026-12-19):**
- **Kosár** (`/kosar`), **pénztár** (`/penztar`), **összegzés** (`/penztar/osszegzes`), **rendelés oldala** (`/rendeles/{titkos kód}`), minden nyelven. Sima űrlapok, szkript nélkül is végigvihető. A fizetendő végösszeg az összegző oldalon látszik, a megrendelés gombja előtt.
- **Kosár a szerveren** (`shop_carts`), a böngészőben csak egy véletlen kód; a tárolt oldalak fejlécében a szám egy másik sütiből jön (`cms_cart_count`). Új builder-elem: **Kosár** (ikon, felirat, darabszám). 30 nap után törlődik, a pénztárnál beírt adatok addig titkosítva állnak benne.
- **Rendelés:** egy tranzakcióban, zárolt készlettel: az utolsó darabot csak egy vevő kapja meg, a kétszer elküldött kosárból egy rendelés lesz. A vevő által látott végösszeget a szerver újraszámolja; ha közben változott, újra megmutatja. A rendelés mindent lemásol (név, ár, ÁFA).
- **Szállítás és fizetés** oldal: szállítási módok (címre vagy személyes átvétel, díj, ingyenes határ, nyelvenkénti név), utánvét és átutalás díjjal és tudnivalóval, értesítési cím, ÁSZF és adatkezelési oldal.
- **Rendelések** oldal: keresés, állapotok, fizetés, csomagszám, belső megjegyzés, előzmények; állapotváltásnál választható levél a vevőnek a saját nyelvén. Törléskor a készlet visszakerül. Jog: `shop.orders`.
- **Védelem:** más oldalról küldött űrlap nem fut le (`SameOrigin`), óránként címenként 15, e-mail-címenként 5 rendelés. A rendelés oldala nem indexelhető, nem tárolódik, és mérőkód sem kerül rá.
- **A kódban:** egy modul saját nyilvános oldalait a `Content\Views\ModulePages` jelenti be (a címe foglalt, oldal nem kaphatja meg). A menüben saját **Webshop** szekció lett.

**M15.4 (2026-12-19):**
- **Országok:** a bolt országa és a további országok (Bolt beállításai); a pénztárnál csak akkor jelenik meg országválasztó, ha egynél több van. Egy szállítási mód leszűkíthető országokra. Az országnevek 14 nyelven: `resources/shop/countries` (`node scripts/build-countries.mjs`).
- **ÁFA** (`App\Shop\Tax`, D-112), a szállítás helye szerint: belföld → saját kulcs; EU-s magánszemély → a célország kulcsa (OSS, kapcsolható) vagy belföldi; EU-s cég ellenőrzött adószámmal → 0%; EU-n kívül → 0%; személyes átvétel → belföldi. Szolgáltatás magánszemélynek mindig belföldi kulccsal. A szállítási és a fizetési díj a termékekét követi. Az ok a rendelésen is rajta van (`tax`).
- **Kulcsok:** az EU normál kulcsai beépítve (2026. januári adatok), a kedvezményesek országonként megadhatók; amíg nincs megadva, a normál kulcs számít.
- **Közösségi adószám:** a VIES hivatalos felületén ellenőrizve, a válasz egy napig érvényes. Ha nem igazolja vagy nem válaszol, ÁFÁ-val számol, és ezt meg is írja a vevőnek. A rendelésen látszik a nyilvántartásban szereplő név: ha eltér a megadott cégnévtől, utána kell nézni.
- **Elállás** (`/elallas`, 45/2014. Korm. rendelet 22. §): „Elállás a szerződéstől” link a termékoldalon (sablon nélküli nézet), a kosárnál, az összegzésen, a rendelés oldalán és a levelekben; űrlap „Elállás megerősítése” gombbal; azonnali visszaigazoló levél a nyilatkozat tartalmával és időpontjával. Minden nyilatkozat megmarad, akkor is, ha a rendelésszám nem egyezik. **Elállások** oldal az adminban. Termékenként jelölhető, ha nincs elállási jog. Builder-elem a lábléchez: **Elállás link**.
- **GDPR:** a rendelések, elállások és kosarak a személyesadat-eszközökben. Törléskor a számlához szükséges adatok 8 évig megmaradnak (név, számlázási cím, tételek), az e-mail-cím, a telefonszám, a szállítási cím és a megjegyzések eltűnnek; 8 év után, illetve a törölt és ki nem fizetett rendelésnél minden.

**M15.5 (2026-12-19):**
- **Barion, SimplePay, Stripe** (`App\Shop\Payments`, D-114), boltonként bármelyik vagy több is bekapcsolható a Szállítás és fizetés oldalon. Saját csomag nem kell hozzájuk. A kártyaadatot mindig a szolgáltató oldala kéri be.
- **Menete:** megrendelés → a szolgáltató oldala → vissza a rendelés oldalára. A rendelés csak attól lesz kifizetett, hogy a szerver megkérdezte a szolgáltatót, és egyezik az azonosító, az összeg és a pénznem. A visszatérés és az értesítés csak jelzés, hogy kérdezni kell; ismételve sem csinál semmit kétszer. Ami értesítés nélkül marad, azt a cron nézi meg (10 perc után, majd félóránként).
- **Újrafizetés** a rendelés oldaláról („Fizetek most”), amíg nincs kifizetve. Amíg egy fizetőoldal nyitva van, ugyanarra visz vissza, így nem lehet véletlenül kétszer fizetni.
- **24 óra:** a ki nem fizetett online rendelés magától törlődik, a készlet visszakerül, a vevő levelet kap róla.
- **Levelek:** a vevő a rendeléskor és a fizetéskor is kap levelet; a bolt az online fizetett rendelésről csak a fizetés után. Külön levél megy a boltnak, ha döntenie kell: kétszer fizettek, törölt rendelésre érkezett pénz, vagy eltér az összeg.
- **Visszatérítés** a rendelés oldalán, részben vagy egészben, megerősítéssel; a vevő levelet kap. A szolgáltató felületén indított visszatérítést is felismeri. A készletet nem módosítja. Jog: `shop.orders`.
- **Beállítások:** teszt üzemmód (a pénztárnál is kiírja), titkosított kulcsok, amelyek soha nem jönnek vissza a böngészőbe, értesítési cím a szolgáltató felületére. Csak olyan szolgáltató kapcsolható be, amely elfogadja a bolt pénznemét: Barion HUF, EUR, USD, CZK, RON, PLN; SimplePay HUF, EUR, USD; Stripe mind.
- **Kötelező elemek:** a SimplePay logója és adattovábbítási nyilatkozata, a négy visszatérési üzenet a SimplePay saját szövege szerint, a Barion tájékoztatója.
- **Kipróbálva** a SimplePay nyilvános tesztfiókjával: megszakítás, elutasított kártya, sikeres fizetés, részleges visszatérítés. Értesítést (IPN) a helyi gépre nem tud küldeni, azt éles címen kell. A Barionnál és a Stripe-nál az ág a hivatalos leírás szerint készült és tesztelt, de valódi tesztfiókkal még nem próbáltuk.

**M15.6 (2026-12-21):**
- **Számlázz.hu vagy Billingo** (`App\Shop\Invoicing`, D-115), a Webshop → Számlázás oldalon. Csomag nem kell hozzájuk. A kulcsok titkosítva, a böngészőbe nem jönnek vissza.
- **Mikor:** fizetéskor magától (online fizetés, vagy átutalásnál, amikor a rendelés „Kifizetve” lesz); utánvétnél, amikor „Átadva a futárnak” lesz. A háttérben készül, háromszor próbálja; ha nem sikerül, a bolt levelet kap, és a rendelés oldalán a „Számla kiállítása” gombbal kézzel is elkészíthető.
- **Küldés:** a számlázó küldi el a vevőnek. A vevő a rendelése oldaláról is letöltheti; a PDF-et mindig a számlázótól kérjük, nálunk csak a szám marad.
- **Sztornó:** csak kézzel, a rendelés oldalán. A rendelés törlése és a visszatérítés a számlához nem nyúl; részleges visszatérítésnél a helyesbítő számla a számlázóban készül.
- **Egy rendelés, egy számla:** ha a válasz elveszik, a következő próbálkozás előbb a saját azonosítónkkal megkérdezi, elkészült-e (Számlázz.hu: `szamlaKulsoAzon`, Billingo: `vendor_id`).
- **Összegek:** a vevő által kifizetett bruttóból, soronként kerekítve; a számla végösszege fillérre egyezik a rendelésével. A 0 Ft-os szállítás vagy díj nem kerül a számlára.
- **ÁFA-kódok** (a könyvelővel jóváhagyatandó): belföld és OSS a kulcs számával (OSS-nél Számlázz.hu `eusAfa`); EU-s cég: áru `KBAET` / Billingo `EU`, szolgáltatás `EUFAD37` / `FAD`; EU-n kívülre: áru `EAM` / `EUK`, szolgáltatás `HO` / `ÁTHK`; alanyi mentes `AAM`. A Billingo nem ismer minden uniós kulcsot (pl. 25,5%): ilyenkor a számla a Billingóban készítendő, a rendszer ezt meg is írja.
- **Devizás számla:** Számlázz.hu az MNB aznapi árfolyamával magától; Billingónál az árfolyamot a Billingótól kérdezzük.
- **Ellenőrizve:** a Számlázz.hu-nak küldött mind a négy kérés (számla, sztornó, PDF, lekérdezés) a hivatalos XSD-jükön. Valódi fiókkal még nincs kipróbálva.

**M15.7 (2026-12-21):**
- **Csomagpontok** (`App\Shop\Shipping`, D-116): a szállítási módoknál új fajták: Foxpost-, GLS- és Packeta-csomagpont. Díj, ingyenes határ, országok, mint a többinél; csak olyan országba, ahol a szolgáltatónak van pontja (Foxpost: Magyarország).
- **Térkép:** a szolgáltató saját térképe (Foxpost: beágyazott oldal, GLS: `gls-dpm-dialog`, Packeta: a hivatalos widget), csak akkor töltődik be, ha a vevő a módot választja és a gombra kattint. Szkript nélkül a csomagpontos mód nem választható, a többi igen.
- **Ellenőrzés a szerveren:** Foxpost és GLS a nyilvános, teljes pontlistájukból (egy napig tárolva, éjszaka frissül; a GLS „nem választható” automatái kimaradnak), Packeta a hivatalos ellenőrző címén; a pont nevét és címét is a szolgáltatótól vesszük. A rendelés lemásolja a pontot (`shop_orders.point`).
- **Export** a Rendelések oldalon, szolgáltatónként: a még fel nem adott, kifizetett vagy utánvétes rendelések. Foxpost: a tömeges feltöltő sablon mezői; Packeta: a CSV „version 8” formátuma (utánvét forintban ötösre kerekítve, súly a változatokból, alapból 1 kg); GLS: saját oszlopok, amelyeket a MyGLS-ben egyszer importsablonként be kell állítani.
- **Packeta:** API-kulcs (nem titok, a térkép is kéri) és feladójelölés a Szállítás és fizetés oldalon. Az API-jelszót a rendszer soha nem kéri.
- **Kipróbálva** a valódi Foxpost- és GLS-térképpel és -listával; Packetához kulcs kell.

**M15.8 (2026-12-21):**
- **Vevői fiók** a `/fiok` címen (`App\Shop\Customers`, D-117): regisztráció, belépés, kilépés, elfelejtett jelszó, rendeléseim, címeim, adataim, jelszócsere, fióktörlés. A linket a fejlécbe vagy a menübe kell tenni (builderben gomb vagy menüpont a `/fiok` címre).
- **Külön az admintól:** saját tábla (`shop_customers`), saját süti (`cms_customer`, HttpOnly, SameSite=Lax), nálunk csak a hash-e van meg. Az adminba ezzel semmilyen módon nem lehet belépni. A nyilvános oldalak továbbra is munkamenet nélkül, tárolható fájlként mennek ki; a fiók oldalai soha nem tárolódnak.
- **Regisztráció** e-mailes megerősítéssel (48 óra), csak utána lehet belépni; a nem megerősített fiók 7 nap múlva törlődik. Foglalt címnél az oldal ugyanazt mondja, a cím tulajdonosa levelet kap: így senki nem tudja meg, kinek van fiókja. Jelszó legalább 8 karakter, élesben kiszivárgott jelszó nem lehet.
- **Belépés** ugyanazokkal a korlátokkal, mint az admin (D-108): fiókonként és címenként, 5 hibás próbálkozás után 5 perc szünet. Elfelejtett jelszónál egyórás link; az új jelszó minden más belépést megszüntet.
- **Rendelések:** a megerősített e-mail-címmel korábban vendégként leadott rendelések magától a fiókhoz kerülnek (megerősítéskor és minden belépéskor). Belépve a pénztár kitölti az adatokat, a mentett címek közül egy kattintással választható (szkript nélkül is), a rendelés címe magától mentődik.
- **Admin:** Webshop → Vevők (keresés, rendelések száma, utolsó belépés; jog: `shop.orders`). A GDPR-eszközökben „Vevői fiókok” néven szerepel; a fiók törlésekor a rendelések a számlák miatt megmaradnak.

**M15.9 (2026-12-21):**
- **Letölthető termék** (D-118): új terméktípus. A fájl a Médiatár egy **védett mappájában** van (nyilvános mappából nem választható), így csak a megvásárolt linken érhető el. Fizetéskor fájlonként titkos link készül, a vevő levélben és a rendelés oldalán kapja; alapból 30 napig és 5 letöltésig él (Bolt beállításai, termékenként felülírható). A rendelésnél egy gombbal megújítható. A videólejátszó vagy letöltéskezelő darabos kérései nem számítanak külön letöltésnek.
- **Elállás:** letölthető termék esetén az összegzésen külön, kötelező nyilatkozat kéri az azonnali teljesítést és rögzíti az elállási jog elvesztését (45/2014. Korm. r. 29. § m); az időpontja a rendelésen látszik.
- **ÁFA:** a letöltés helye a vevő lakóhelye (Áfa tv. 46. §): uniós magánszemélynek bekapcsolt OSS mellett a számlázási ország kulcsa, uniós cégnek 0% (fordított adózás), EU-n kívülre 0%. A fizikai termékeket ez nem érinti.
- **A vevő adja meg:** termékenként mezők (rövid szöveg, hosszabb szöveg, fájl), kötelező vagy nem, nyelvenkénti névvel. A vevő a termékoldalon, a kosárba tételkor tölti ki; ugyanaz a változat más szöveggel külön kosársor. Felár nincs; drágább személyre szabás külön változat.
- **Feltöltött fájl:** JPG, PNG, WebP vagy PDF, legfeljebb 10 MB, a tartalma is ellenőrizve; véletlen néven a `storage/app/private/shop-uploads` alá kerül, soha nem a nyilvános mappába, és csak az adminból (`shop.orders` jog) nyitható meg. Bekerül a mentésbe. A meg nem rendelt kosarak fájljai 31 nap múlva, a rendelésé a vevő adatainak törlésekor törlődnek.
- **A kódban:** a `Content\Fields\MediaLibrary` új `privateFile()` metódusa adja a védett fájl helyét (a Shop nem ismeri a Media réteget). A kosár sorait a kosártétel azonosítója jelöli (`quantities[{id}]`), nem a változaté.

**Bolti oldalak sablonnal (2026-12-21, D-121):**
- **Hol:** Webshop → Bolti oldalak. A Kosár, a Pénztár, az Összegzés, a Rendelés oldala, a Vevői fiók és az Elállás címe, és a „Sablon szerkesztése” gomb (Builder modul és fejlesztői jog kell hozzá). Az első kattintás létrehozza a sablont (Sablonok → Modul-oldalak) egy szekcióval és benne a „Bolt oldala” elemmel; a vásznon mintaadat (két minta termék, kitöltött pénztár) látszik.
- **Mi érvényes:** a közzétett sablon; piszkozatként a nyilvános oldal még a régi. A vevői fiók minden oldala (belépés, regisztráció, fiókom …) ugyanazt a sablont kapja.
- **Átírható szövegek:** az elem „Fő üzenet” (kosár: üres kosár szövege; rendelés: köszönő szöveg; pénztár, összegzés, belépés: bevezető; elállás: a bevezető) és „Gomb felirata” (kosár: „Tovább a pénztárhoz”; pénztár: „Tovább”) beállítása, nyelvenként a sablon fordításában. A megrendelés gombja jogszabály miatt nem írható át.
- **Gombok és mezők:** a Design → Elemstílusok „Gomb”, „Űrlap – mező” és „Űrlap – címke” beállítását követik.

**M15.10 (2026-12-21):** ezzel az M15 teljes.
- **Akciós ár** (D-119): változatonként, a termékpanel „Akció” részében, kezdő és záró időponttal vagy anélkül. Percre pontosan indul és áll le (a cron `MinutePassed` eseményén, `ProductService::turnSales`); közben a lista szűrője, a rendezés és a gyorsítótár is az akciós árat mutatja. Az akció kezdetekor a rendszer eltárolja az **előző 30 nap legalacsonyabb árát** (Fgytv. 2/A. §, Omnibus-irányelv), és a termékoldalon áthúzva, „30 napos legalacsonyabb ár:” felirattal mutatja. Ha nincs korábbi ár (új termék), nincs mit áthúzni. Az árnapló (`shop_price_history`) mostantól a vevő által ténylegesen fizetendő árat jegyzi.
- **Kupon:** Webshop → Kuponok (jog: `shop.products`). Százalékos, fix összegű (bruttó) vagy ingyenes szállítás; legkisebb kosárérték, felhasználási korlát, e-mail-címenként egyszer, kezdet és vége, termékkategóriára szűkítés (az alkategóriák is). A vevő a kosárban váltja be (Enterrel is); hibás kódra óránként 20 próbálkozás. A kedvezmény **ÁFA-kulcsonként külön sorba** kerül (a termékek arányában), pozitív összeggel, `discount` fajtával: a végösszeg, az ÁFA-összesítő, a számla (negatív tétel) és a levél ebből számol. Barionnál kuponos rendelésnél egy tétel megy (a rendelés), mert a negatív tételt ott nem használjuk. Az ingyenes szállítás határánál a kedvezmény utáni összeg számít. A törölt rendelés visszaadja a felhasználást. Ha a kupon a pénztárban már nem használható (elfogyott, ezzel a címmel már beváltották), az összegzés leveszi és kiírja.
- **CSV-import és -export:** Webshop → Import és export. Az export a WooCommerce exportjának oszlopait adja (bruttó árakkal, kategóriaúttal, képcímekkel, változatokkal); az import ezt és a WooCommerce saját fájlját is olvassa, angol vagy magyar oszlopnevekkel (a magyar nevek a WooCommerce hivatalos fordításából), vesszővel, pontosvesszővel vagy tabbal, UTF-8 vagy Windows-1250 kódolással. A cikkszám (vagy a mi azonosítónk) alapján a meglévő termék frissül, a többi új lesz; a kategóriák hiányzó szintjei létrejönnek. A sorban fut, 25 másodperces darabokban; az oldal mutatja az állását és a kimaradt sorokat. A képeket termékenként külön feladat tölti le (`Core\Http\RemoteFile`: csak nyilvános címről, a szerver saját hálózata, átirányítással sem, legfeljebb 20 MB), a Médiatár feltöltési ellenőrzésein át (`MediaLibrary::import`); az azonos kép nem tárolódik kétszer. Nem jön át: fordítás, vevő, rendelés, csoportos és külső termék; a letölthető termék szolgáltatásként jön, a fájlját kézzel kell hozzáadni.
- **Elhagyott kosár:** Bolt beállításai → „Elhagyott kosár emlékeztető” (alapból ki). Ha be van kapcsolva, a pénztárban egy nem bejelölt jelölőnégyzettel kérheti a vevő; csak neki megy, egyszer, 24 órával a kosár utolsó módosítása után (7 napnál régebbi kosárnak nem). A levélben a kosár tartalma, egy link, amely bármely böngészőben visszahozza a kosarat, és leiratkozás (`List-Unsubscribe` fejléccel is). A cím a titkosított pénztáradatok között van; a kosár 30 nap után törlődik, a GDPR-törlés is viszi.

**Kiegészítések (2026-12-25, D-146):**
- **Csomagkövetés:** a szállítási módnál kiválasztott futárszolgálat oldalára visz a rendelés oldalán és a levélben is; „egyéb” futárnál saját cím adható meg `{code}` helyőrzővel. Több csomagszám is beírható. A címeket a futárok bármikor megváltoztathatják (`Shipping\Tracking::CARRIERS`).
- **Változatok kinézete:** lista, gombok vagy színminta (szín vagy kép), tulajdonságonként. A termékoldalon látszik; szkript nélkül a lista marad.
- **Súlyhatár:** szállítási módonként legkisebb és legnagyobb súly. A súly nélküli termék 0 gramm.
- **Kupon:** „Akciós termékre nem érvényes” jelölő.
- **Számla kifizetése:** az utólag fizetett rendelés (utánvét, átutalás) számláját a rendszer a számlázóban is fizetettre állítja; ha nem sikerül, a rendelésnél látszik és megismételhető.

Az M15.3 végén már működő bolt van (utánvéttel és átutalással, belföldre). Az elállási funkció miatt **éles bolt leghamarabb az M15.4 után** indulhat.

### Amit minden éles boltnál meg kell tenni

1. ÁSZF és adatkezelési tájékoztató (az ügyfél vagy a jogásza írja), kiválasztva a Szállítás és fizetés oldalon. Az ÁSZF-ben szerepeljen az online elállás címe is.
2. Az „Elállás a szerződéstől” link a láblécbe.
3. Online fizetésnél: egy teljes próbavásárlás és egy visszatérítés a szolgáltató tesztfiókjával, utána az éles kulcs és a „Teszt üzemmód” pipa kivétele. SimplePay: az értesítési cím beírása (Technikai adatok → IPN URL), majd az élesítés kérése. Stripe: végpont létrehozása az értesítési címmel. Barion: a logó az oldalra, majd a bolt jóváhagyatása.
4. Számlázásnál: a Számlázz.hu fiókban a „Rendelésszám ismétlődés tiltása” bekapcsolva; egy próbaszámla teszt üzemmódban, és a könyvelő nézze át az ÁFA-kódokat.
5. Kupon esetén a könyvelő nézze át a kedvezmény ÁFA-kulcsonkénti sorait egy próbaszámlán.
6. Az ÁFA-beállítások jóváhagyatva a könyvelővel, külföldi eladásnál különösen. Amit a rendszer nem kezel: az EU különleges adózású területei (pl. Kanári-szigetek, Åland).

## 5. Amit a részek elején ellenőrizni kell

A szolgáltatók felülete változik, ezért a kódolás előtt a hivatalos leírást kell elolvasni:
- **Barion, SimplePay, Stripe:** kész (M15.5). A Barion HMAC-aláírása (a boltban bekapcsolható plusz védelem) nincs bekötve: ha egy boltnál aktiválják, a kéréseket elutasítja, ezért ne kapcsolják be.
- **Számlázz.hu, Billingo:** kész (M15.6).
- **Foxpost, GLS, Packeta:** kész (M15.7). A Foxpost a Packeta-csoport része; ha a térképe vagy a listája megszűnik, a Packeta widgetje átveszi.

A valódi próbához szolgáltatónként teszt-hozzáférés kell.
