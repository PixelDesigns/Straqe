<div align="center">

<img src="docs/images/banner-hu.webp" alt="Straqe: weboldal, webshop és foglalás egy rendszerben. A vizuális oldalépítő egy kitalált kerámiabolt oldalával." width="100%">

<br><br>

[![Legújabb kiadás](https://img.shields.io/github/v/release/PixelDesigns/Straqe-CMS?style=flat-square&color=12463A)](../../releases/latest)
[![Licenc: GPL v3](https://img.shields.io/badge/licenc-GPL%20v3-101815?style=flat-square)](LICENSE)
![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-101815?style=flat-square)
![MariaDB 10.11+](https://img.shields.io/badge/MariaDB-10.11%2B-101815?style=flat-square)

**[Letöltés](../../releases/latest)** · [Telepítés](#telepítés) · [Funkciók](#funkciók) · [English](README.md)

</div>

# Straqe

Tartalomkezelő rendszer vizuális oldalépítővel, webshoppal és foglalással, hagyományos tárhelyre. Feltöltesz egy zipet, megnyitod a domained, és végigmész a varázslón. A szerveren nem kell SSH, Composer vagy Node.js.

> [!NOTE]
> **Korai változat.** Automatikus tesztek ellenőrzik, és helyi Apache-szerveren már telepítettük, de éles weboldalon még nem futott. Először üres domainen próbáld ki, és készíts mentéseket.

## Miért a Straqe

<table>
<tr>
<td width="33%" valign="top"><b>Minden egy rendszerben</b><br><br>Az oldalépítő, az űrlapok, a webshop, a foglalás, az események, a felugró ablakok, a SEO és a mentés is beépített. Nem kell hozzá bővítményeket gyűjteni és frissítgetni.</td>
<td width="33%" valign="top"><b>Hagyományos tárhelyen fut</b><br><br>PHP, MariaDB és egy cron-feladat elég hozzá. A telepítés, a frissítés és a visszaállítás is böngészőből megy.</td>
<td width="33%" valign="top"><b>Gyors oldalak</b><br><br>A kész oldalak fájlból jönnek, a képek a megfelelő méretben és formátumban.</td>
</tr>
<tr>
<td valign="top"><b>Alapból adatkímélő</b><br><br>A mérőkódok megvárják a hozzájárulást, a videólejátszó csak kattintásra töltődik be. A betűtípusok a saját szerveredről jönnek.</td>
<td valign="top"><b>Biztonságos frissítés</b><br><br>A csomagok aláírtak, és a rendszer minden fájlt ellenőriz. Ha egy lépés elakad, visszaáll az előző verzió.</td>
<td valign="top"><b>Csak az, ami kell</b><br><br>A funkciók modulok. A webshopot vagy a foglalást akkor kapcsolod be, amikor az oldalnak szüksége van rá.</td>
</tr>
</table>

<img src="docs/images/site.webp" alt="Az oldalépítővel készült oldal: világos asztali gépen, sötét telefonon" width="100%">

## Így néz ki

### Az oldalépítő

<table>
<tr>
<td width="50%" valign="top"><img src="docs/images/builder-chart.webp" alt="Az oldalépítő egy kijelölt diagrammal, a diagramfajták kis rajzaival"><br><b>Választás rajzokból.</b> Az elrendezéseknél, a diagramoknál, a gomboknál és a füleknél előre látod, milyen lesz.</td>
<td width="50%" valign="top"><img src="docs/images/builder-grid.webp" alt="A rácsszerkesztő a vászon alatt, egy mozaik oszlopaival és soraival"><br><b>Rácsszerkesztő.</b> Az elemeket a helyükre húzod és méretezed, képernyőméretenként külön.</td>
</tr>
<tr>
<td valign="top"><img src="docs/images/builder-scene.webp" alt="A Mozgás panel egy jelenet négy lépésével"><br><b>Mozgások külső könyvtár nélkül.</b> Sorba teszed egy szekció elemeit, és egymás után jelennek meg.</td>
<td valign="top"><img src="docs/images/elements.webp" alt="Kép kattintható pontokkal, hanglejátszó, kérdések és négy számláló"><br><b>Több mint 65 elem.</b> Kép kattintható pontokkal, lejátszók, számlálók, árazók, podcast, térkép és sok más.</td>
</tr>
</table>

### Világos és sötét

<img src="docs/images/dark-mode.webp" alt="Ugyanaz az oldal világos és sötét módban, egymás mellett" width="100%">

A sötét színek a tieidből számolódnak, és bármelyiket átírhatod. A látogató az eszköze beállítását kapja, vagy maga vált.

### Tartalom, webshop, foglalás

<table>
<tr>
<td width="50%" valign="top"><img src="docs/images/text-elements.webp" alt="Egy bejegyzés, a szövegében diagrammal, alatta a diagram beállításaival"><br><b>Elemek a szövegben.</b> Diagramot, podcastot, galériát vagy űrlapot tehetsz egy bejegyzésbe, és írás közben is látod.</td>
<td width="50%" valign="top"><img src="docs/images/shop.webp" alt="Termékoldal méretekkel és színmintákkal"><br><b>Webshop.</b> Változatok, készlet, kuponok, online fizetés, csomagpontok és számlázás.</td>
</tr>
<tr>
<td valign="top"><img src="docs/images/booking.webp" alt="A foglalási oldal naptárral"><br><b>Foglalás.</b> Időpontok, csoportos órák és kölcsönzés; a szabad időket a nyitvatartásból számolja.</td>
<td valign="top"><img src="docs/images/design-dark.webp" alt="A Design oldal Sötét mód füle, az admin sötét témájában"><br><b>Design rendszer.</b> Színek, sötét mód, betűtípusok és folyékony méretek egy helyen. Az admin világos és sötét témát is tud.</td>
</tr>
</table>

A képeken egy kitalált bolt látható.

## Funkciók

Kattints egy témára a részletekért.

<details>
<summary><b>Vizuális oldalépítő</b> · több mint 65 elem, design rendszer, sötét mód, mozgások, sablonok</summary>
<br>

**A vásznon**

- Húzás, külön beállítás képernyőméretenként, stílus egér alatt, fókuszban és görgetés után
- Több elem egyszerre: együtt mozgathatók, másolhatók, formázhatók, becsomagolhatók; egy elem stílusa átmásolható a többire
- Az elemhez igazodó panelek: csak a hozzá tartozó csoportok, a legfontosabbal az elején; az elrendezések kis rajzokból választhatók
- Rácsszerkesztő a vászon alatt: oszlopok, sorok, helyek és méretek húzással, képernyőméretenként; formázott szekciószélek
- Az egész oldal beállításai az építőben: fejléc és lábléc ki-be, háttér, egyoldalas navigáció, SEO, megosztás, egyéni kód
- Színválasztó a design színeivel, azokhoz kötve
- Ügyfél mód: az ügyfél a szövegeket és a képeket szerkeszti, az elrendezést nem tudja elrontani

**Elemek**

- Szekció, konténer, címsor, kép, videó, gomb, ikon, menü, lista, harmonika, fülek, diavetítő, űrlap, bejegyzéslista és mások
- Címsor kiemelt, váltakozó vagy gépelődő szavakkal; félkövér, hivatkozás, hasábok és iniciálé a sima szövegben
- Gomb, harmonika, fülek, idővonal és elválasztó többféle kinézettel; a harmonika és a fülek részei külön formázhatók
- Tartalomdiák tizenhat elrendezésben, kézi tételekből, bejegyzésekből, ismétlődő mezőből vagy egy képmappából
- Diagramok tíz fajtában, beírt vagy beillesztett sorokból, CSV-fájlból, bejegyzésekből vagy ismétlődő mezőből; JavaScript nélkül is olvashatók, a felolvasóknak táblázattal
- Vélemények hét elrendezésben, galéria nagyítóval, előtte–utána kép, árazó kártya havi/éves váltóval, idővonal, számlálók húsz, visszaszámláló hat megjelenésben, logófal, kattintásra betöltődő térkép
- Táblázat, amely úgy szerkeszthető, mint egy kis Excel: beilleszthető, CSV-ből, bejegyzésekből vagy ismétlődő mezőből is töltődik, rendezhető, kereshető, keskeny helyen kártyákká alakul
- Kód elem saját HTML-hez, CSS-hez és JavaScripthez, ha kell, süti-hozzájárulásig visszatartva
- Összehasonlító táblázat és árlista, telefonon is olvashatóan
- Hanglejátszó leirattal, podcast a Spotifyról, az Apple Podcastsról és a YouTube-ról, kép kattintható pontokkal, YouTube-, Facebook- és Instagram-videók, YouTube-lejátszási listák, kirajzolódó ikonok
- Oldalanként változó logó, olvasási idő és folyamatjelző, tartalomjegyzék, morzsamenü, szerző doboza

**Design rendszer**

- Színek, folyékony térköz- és betűméret-skála, elemstílusok, globális osztályok; a builder mindenhol felkínálja őket; a betűméretek kategóriákban
- Változók és osztályok tömeges importálása: beillesztett CSS, egyszerű lista, táblázat oszlopai vagy szövegfájl, előnézettel
- Sötét mód a weboldalon: a sötét színek a tieidből számolódnak, egyenként átírhatók, a látogató kapcsolóval válthat
- Saját tartalomtípusok, taxonómiák és mezők az adminból, kód nélkül: csoportok, ismétlődő sorok, kapcsolatok, és fájl, amellyel a következő webhelyre átvihetők
- Apró meglepetések a látogatóknak, külön kapcsolhatók: üzenet az elhagyott fülön (a váró kosárról is), üzenet a forráskódban, titkos szó, konfetti rendelés vagy űrlapküldés után
- Saját szerverre feltöltött betűtípusok, vagy a két beépített (Straqe Sans, Straqe Text)
- Üveghatás, szűrők, keverési módok, kivágás, valamint kép, videó és színátmenet a háttérben, CSS írása nélkül
- Lágy fényfoltok bármelyik szekció vagy doboz mögött, állva vagy lassan úszva, és keretek, amelyek az egér közelében felfénylenek
- Mozgások külső könyvtár nélkül: soronként, szavanként vagy betűnként érkező szöveg, jelenetek egymás után mozgó elemekkel, görgetésre oldalra haladó sorok és kirajzolódó vonalak, az egeret követő kártyák, oldalváltás; aki kevesebb mozgást kér, annál minden a helyén áll

**Sablonok és adatok**

- Újrahasználható komponensek és szekciók; sablon a fejlécnek, a láblécnek, a tartalomtípusoknak és a bolti oldalaknak
- A bejegyzés adata bármely szövegben („Ár: {fields.ar} Ft-tól”), mező szerint szűrt és rendezett listák, megjelenési feltételek elemre, oldalra és bejegyzésre dátum, idő, nyelv, ország, böngésző, rendszer, belépés, szerepkör, mező vagy süti-választás szerint
- Megamenü, a menüből lenyíló, builderben készült szekciók, beúszó mobilmenü, cserélhető nyíl az almenük mellett, görgetésre változó fejléc
- Felugró ablakok saját szabályokkal: hol, mikor, milyen gyakran, melyik eszközön és mettől meddig
- Akadálymentességi beállítások, ahol van hatásuk: felirat, leírás, szerep, díszítés

</details>

<details>
<summary><b>Tartalom</b> · oldalak, blog, saját tartalomtípusok, médiatár</summary>
<br>

- Oldalak és blog, valamint saját tartalomtípusok és kategóriák, JSON-fájlban megadva, programozás nélkül
- Mezőtípusok: szöveg, formázott szöveg, szám, dátum, hivatkozás, szín, választó, média, kapcsolat, csoport, ismétlődő sorok és mások
- Piszkozat, időzített közzététel, lejárati dátum, jelszóval védett oldal, visszaállítható előzmények
- Builder-elemek a bejegyzés szövegében: podcast, diagram, galéria vagy űrlap, írás közben is úgy látszik, ahogy az oldalon
- Táblázat, kiemelt doboz és tartalomjegyzék a formázott szövegben; a tartalomjegyzék minden bejegyzésbe magától is bekerülhet
- Másolás, tömeges műveletek, keresés és csere az egész oldalon, előnézettel
- Médiatár mappákkal, képméretekkel, WebP- és AVIF-változatokkal, védett mappákkal, „hol használják” nézettel és a lecserélt fájlok korábbi változataival
- Mentett szűrők a listák fölött, és színes kollekciók az oldalakhoz: a kezdőlap és a jogi oldalak maguktól a helyükre kerülnek

</details>

<details>
<summary><b>Webshop</b> · termékek, ÁFA, fizetés, szállítás, számlázás</summary>
<br>

- Termékek változatokkal (lista, gombok vagy színminta) és készlettel, letölthető termék, szolgáltatás, a vevő által megadott szöveg vagy fájl
- Termékértékelések csillagokkal és fotókkal: jóváhagyás, válasz, „Ellenőrzött vásárlás” jelzés, egyetlen meghívó levél a teljesített rendelés után
- Időzíthető akciós ár az előző 30 nap legalacsonyabb árával, kuponok (akár az akciós termékek kizárásával), elhagyott kosár levél
- Magyar, EU-s (OSS, VIES-ellenőrzés) és nemzetközi ÁFA; tíz pénznem, boltonként egy
- Fizetés: Barion, SimplePay, Stripe, Revolut, PayPal, Mollie, átutalás, utánvét; visszatérítés az adminból
- Számlázás: Számlázz.hu, Billingo
- Szállítás: saját módok, Foxpost-, GLS-, Packeta-, MPL-, DPD-, DHL-, UPS- és Express One-csomagpont, súlyhatár, csomagkövető link
- Csomagfeladás és címkenyomtatás a rendelésből, ugyanezzel a nyolc szolgáltatóval
- Vásárlás vendégként vagy vevői fiókkal, online elállás, termékimport CSV-ből (WooCommerce-ből is)

</details>

<details>
<summary><b>Foglalás és események</b> · időpontok, csoportos órák, kölcsönzés, programok, naptárak</summary>
<br>

- Időpont, napokra szóló kölcsönzés, csoportos óra, sorszám és ajánlatkérés
- Nyitvatartás, szabadnapok, munkatársak és helyszínek; a szabad időpontokat a rendszer ezekből számolja
- A vevő a saját oldalán áthelyezheti vagy lemondhatja a foglalását; betelt napnál várólista
- Teljes ár, előleg vagy fizetés nélkül; visszaigazoló és emlékeztető levelek
- Titkos naptárcím a Google Naptárhoz vagy a telefonhoz
- Események előadókkal, kategóriákkal és párhuzamos szekciós programmal; folyamatok lépésekben
- Egy árlista az egész webhelyhez: az oldalak, a szolgáltatások és a termékek onnan veszik az árat, piszkozattal, a változások előnézetével és korábbi állapotokkal
- Dokumentumtár verziókkal, nyelvenkénti fájlokkal és állandó linkkel; mindenkinek, kiválasztott embereknek vagy egy termék vásárlóinak, lejáró linkkel, „Elolvastam” visszaigazolással és lejárati figyelmeztetéssel
- Ismétlődő események, egyenként lemondható alkalmakkal
- Lista, havi naptár, „most zajlik”; letölthető és követhető naptárfájl
- A program CSV-fájlból beolvasható és abba menthető

</details>

<details>
<summary><b>Menük, űrlapok, e-mail</b> · feltételes és többlépéses űrlapok, fizetés, hírlevél</summary>
<br>

- Menük húzással, JavaScript nélkül is működő mobilmenüvel, csak telefonon vagy csak asztali gépen látszó pontokkal
- Űrlapok feltételes mezőkkel, több lépéssel, számított mezőkkel és fájlfeltöltéssel
- Beküldések az adminban, CSV-export, értesítő és visszaigazoló levél
- Fizetés az űrlapban: fix vagy számított összeg, bármelyik online fizetési szolgáltatóval
- Beépített spamvédelem; mellé Turnstile, hCaptcha vagy reCAPTCHA is választható
- Hírlevél-feliratkozás: Mailchimp, MailerLite, Brevo, Sender

</details>

<details>
<summary><b>Nyelvek, SEO, marketing</b> · fordítások, strukturált adatok, átirányítások, lead-források</summary>
<br>

- Magyar és angol admin felület, felhasználónként választható
- Több nyelv saját címekkel, összekötött fordításokkal és hreflang jelöléssel
- SEO-cím, leírás, megosztási adatok, AI-összefoglaló és egyéni kód oldalanként, a builderből is, sitemap, robots.txt, RSS, strukturált adatok, választható llms.txt
- Keresés abban, amit megadsz: oldalak, bejegyzések, termékek vagy mind, az összes szóra vagy bármelyikre
- Átirányítások a hiányzó oldalak naplójával és CSV-importtal
- Google Analytics 4, Tag Manager, Meta Pixel, Microsoft Clarity, Hotjar, TikTok és LinkedIn, mindegyik a saját hozzájárulása után, a vásárlásokkal és a beküldött űrlapokkal
- Beépített látogatottsági statisztika süti és látogatói azonosító nélkül, a saját tárhelyeden
- Lead-források: melyik kampányból vagy oldalról jött egy beküldés vagy rendelés

</details>

<details>
<summary><b>Adatvédelem és sebesség</b> · hozzájárulás, személyes adatok, megőrzési idők, gyorsítótár</summary>
<br>

- Sütisáv Google Consent Mode v2-vel: a mérőkódok megvárják a hozzájárulást
- A YouTube- és Vimeo-lejátszó csak kattintásra töltődik be
- Egy személy adatainak keresése, kiadása és törlése
- Sütilista a látogatóknak, amely a beállításokból magától készül: a sütisávban és oldalelemként
- Hozzájárulási napló név és IP-cím nélkül, megőrzési idők, titkosított mentés
- A vevő letöltheti a saját adatait; a rég nem használt fiók figyelmeztető levél után törlődik
- A kész oldalak fájlból, tömörítve jönnek; változáskor a gyorsítótár magától ürül
- Megfelelő méretű és formátumú képek, késleltetett betöltés, előre betöltött betűk és linkek

</details>

<details>
<summary><b>Biztonság és üzemeltetés</b> · kétlépcsős belépés, szerepkörök, mentés, aláírt frissítés, API</summary>
<br>

- Kétlépcsős belépés, belépési korlát, értesítés új eszközről és adminisztrátori fiókról, tevékenységnapló
- Szerepkörök részletes jogokkal, és egy ellenőrző, amely megmondja, valaki miért nem lát valamit
- Hozzáférés egy-egy embernek: megadott napig, külön adott vagy elvett jogokkal, vagy csak kijelölt oldalakhoz és kategóriákhoz
- Szerepkörök átvitele fájlban a következő webhelyre, tevékenységnapló CSV-ben
- Ütemezett mentés: a szerverre, S3-kompatibilis tárolóra, FTP-re, SFTP-re, Google Drive-ra vagy Dropboxra; visszaállítás böngészőből
- Hetente megnézi, van-e új verzió; egy gomb letölti, ellenőrzi az aláírását, mentést készít és frissít, hiba esetén visszaáll
- Rendszerállapot, háttérfeladatok és oldalankénti sebességmérés
- Csak olvasható JSON API kulcsokkal

</details>

### Ezekkel működik együtt

| Terület                       | Szolgáltatók                                                          |
| ----------------------------- | --------------------------------------------------------------------- |
| **Fizetés**                   | Barion, SimplePay, Stripe, Revolut, PayPal, Mollie, átutalás, utánvét |
| **Számlázás**                 | Számlázz.hu, Billingo                                                 |
| **Csomagpont, csomagfeladás** | Foxpost, GLS, Packeta, MPL (Magyar Posta), DPD, DHL, UPS, Express One |
| **Hírlevél**                  | Mailchimp, MailerLite, Brevo, Sender                                  |
| **Mérés**                     | Google Analytics 4, Tag Manager, Meta Pixel                           |
| **Mentés**                    | S3-kompatibilis tároló, FTP, SFTP, Google Drive, Dropbox              |

A szolgáltatókhoz saját szerződés és kulcs kell, és nem mindegyiket próbáltuk még éles fiókkal.

### Nyelvek

Az admin felület és a telepítő magyarul és angolul is tud, mindenki a sajátját választja. A nyilvános oldal beépített szövegei magyarul, angolul és németül vannak meg.

## Telepítés

**Ami kell hozzá:** PHP 8.4 vagy újabb, MariaDB 10.11 vagy újabb, Apache vagy LiteSpeed `.htaccess`-szel, és cron (percenként vagy 5 percenként).

1. Töltsd le a `straqe-x.y.z.zip` fájlt a **[Releases](../../releases/latest)** oldalról.
2. A tárhelyeden hozz létre egy üres adatbázist és egy adatbázis-felhasználót.
3. Töltsd fel a zipet az üres `public_html` mappába, és csomagold ki a tárhely fájlkezelőjével.
4. Nyisd meg a domained. A telepítő ellenőrzi a tárhelyet, a csomag aláírását és minden fájlját, majd a programot és a beállításaidat a nyilvános mappán kívülre költözteti.
5. Menj végig a varázslón: adatbázis, saját fiók és profilkép, világos vagy sötét megjelenés, webhely, végül a weboldal fajtája (blog, landing page, üzleti weboldal, portfólió vagy webshop; ez dönti el, mely modulok kapcsolódnak be). A végén azonnal beléptet. Kérni fog egy kódot, és kiírja, melyik fájlban van (a nyilvános mappa melletti új `straqe` mappában a `site/install-code.txt`).
6. Állítsd be a cron-feladatot, amelyet a Rendszerállapot oldal mutat.

A teljes leírás, a frissítéssel együtt: [docs/INSTALLATION.md](docs/INSTALLATION.md).

### Mi van ebben a tárolóban

Ugyanaz a rendszer, mint a zipben, kicsomagolva.

| Mappa     | Mi van benne                                                |
| --------- | ----------------------------------------------------------- |
| `system/` | a program, frissítéskor egyben cserélődik                   |
| `site/`   | a saját fájljaid: beállítások, mentések, tartalomtípusok    |
| `assets/` | az admin felület fájljai                                    |
| `docs/`   | telepítés és [saját tartalomtípusok](docs/CONTENT-TYPES.md) |

## Jó tudni

- Teljes WordPress-oldal még nem importálható, csak termékek.
- Számla csak a webshop rendeléseiről készül, az űrlapon és a foglalásnál fizetett összegről nem.
- Az ÁFA-beállításokat az értékesítés előtt nézesd meg a könyvelőddel.

## Biztonság, licenc

Biztonsági hibát ne nyilvánosan jelents, hanem a repó **Security** fülén.

Licenc: GPL v3 vagy újabb, garancia nélkül. Copyright (C) 2026 PixelDesigns. A teljes szöveg: [LICENSE](LICENSE).
