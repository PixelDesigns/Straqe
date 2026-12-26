# Straqe

[English](README.md) · **Magyar**

Tartalomkezelő rendszer hagyományos, cPaneles tárhelyre, vizuális oldalépítővel és beépített webshoppal. Böngészőből telepíthető, mint a WordPress: a szerveren nem kell SSH, Composer vagy Node.js.

> **Korai változat.** Automatikus tesztek ellenőrzik, és helyi Apache-szerveren már telepítettük, de éles weboldalon még nem futott. Először üres domainen próbáld ki, és készíts mentéseket.

> **Nyelv.** Az admin felület és a telepítő magyarul és angolul is tud; mindenki a sajátját választja. A nyilvános oldal szövegei magyarul, angolul és németül vannak meg.

## Telepítés

A csomagot a **Releases** oldalról töltsd le. A fenti mappák ugyanezt a rendszert mutatják kicsomagolva: a `system/` a program, a `site/` a saját fájljaid helye, az `assets/` az admin felület fájljai.

1. Nyisd meg a **[Releases](../../releases)** oldalt, és töltsd le a `straqe-x.y.z.zip` fájlt.
2. A tárhelyeden hozz létre egy üres adatbázist és egy adatbázis-felhasználót.
3. Töltsd fel a zipet az üres `public_html` mappába, és csomagold ki a tárhely fájlkezelőjével.
4. Nyisd meg a domained. A telepítő ellenőrzi a tárhelyet, a csomag aláírását és minden fájlját, majd a programot és a beállításaidat a nyilvános mappán kívülre költözteti.
5. Menj végig a varázslón: adatbázis, webhely, saját fiók. Kérni fog egy kódot: a varázsló kiírja, melyik fájlban van (a nyilvános mappa melletti új `straqe` mappában a `site/install-code.txt`; a tárhely fájlkezelőjével nyisd meg).
6. Állítsd be a cron-feladatot, amelyet a Rendszerállapot oldal mutat.

A teljes leírás, a frissítéssel együtt: [docs/INSTALLATION.md](docs/INSTALLATION.md).

**Ami kell hozzá:** PHP 8.4 vagy újabb, MariaDB 10.11 vagy újabb, Apache vagy LiteSpeed `.htaccess`-szel, és cron (percenként vagy 5 percenként).

## Funkciók

A blog, az oldalépítő, az űrlapok, a nyelvek, a hozzászólások, a felugró ablakok, a referenciák, a szolgáltatások, a webshop és az API külön modul: amire egy oldalnak nincs szüksége, az kikapcsolható, és a kezdőlap felkínálja, ami ki van kapcsolva.

### Tartalom

- Oldalak és blog, valamint saját tartalomtípusok és kategóriák, JSON-fájlban megadva, programozás nélkül
- Mezőtípusok: szöveg, formázott szöveg, szám, dátum, hivatkozás, szín, választó, média, kapcsolat, csoport, ismétlődő sorok és mások
- Piszkozat, időzített közzététel, lejárati dátum, jelszóval védett oldal, visszaállítható előzmények
- Másolás, tömeges műveletek, keresés és csere az egész oldalon, előnézettel
- Médiatár mappákkal, képméretekkel, WebP- és AVIF-változatokkal, védett mappákkal és „hol használják” nézettel

### Vizuális oldalépítő

- Több mint 30 elem: szekció, konténer, címsor, kép, videó, gomb, ikon, menü, lista, harmonika, fülek, diavetítő, felugró ablak, űrlap, lekérdezés-ciklus, megosztás és mások
- Húzás a vásznon, külön beállítás képernyőméretenként, hover-stílusok, görgetésre induló animációk
- Több elem kijelölése egyszerre: együtt mozgathatók, másolhatók, formázhatók, becsomagolhatók; egy elem stílusa átmásolható a többire
- Üveghatás, szűrők, keverési módok és kivágás CSS írása nélkül
- Design rendszer: színek, saját szerverre feltöltött betűtípusok, folyékony térköz- és betűméret-skála, elemstílusok, globális osztályok
- Újrahasználható komponensek és szekciók; sablon a fejlécnek, a láblécnek, a tartalomtípusoknak és a bolti oldalaknak
- Galéria képnagyítóval, ikon a gombon, képaláírás, átfedés és videó a háttérben; a bejegyzés adata bármely szövegben („Ár: {fields.ar} Ft-tól”)
- További elemek: vélemények hét elrendezésben (futó sorok és oszlopok, bento, arcképek …), értékelés, árazó kártya, idővonal, számláló, folyamatjelző, visszaszámláló, futószalag / logófal, kattintásra betöltődő térkép, tartalomjegyzék, előző / következő bejegyzés, szerző doboza
- Galéria kiválasztott képekből vagy a médiatár egy mappájából (rács, mozaik, egyenlő magas sorok, bento, kirakat, lapozható sor); videó YouTube-ról, Vimeóról és TikTokról, helyben vagy felugró ablakban; előtte–utána kép; lista ikonokkal és hivatkozásokkal; ikon a készletből vagy saját SVG-ből
- Akadálymentességi beállítások az elemeken, ahol van hatásuk: felirat felolvasóknak, névadó és leíró elem, szerep, díszítés
- Bejegyzéslista bárhol: kapcsolódó vagy kézzel válogatott bejegyzések, szűrés és rendezés mező szerint, oldalszámokkal vagy „Több betöltése” gombbal; morzsamenü; ismétlődő mező sorai a sablonban
- Adatvédelem alapból: minden mérőkód hozzájáruláshoz kötött, sütik és adatfeldolgozók listája a tájékoztatóhoz, megőrzési idők, titkosított mentés
- Felugró ablakok saját szabályokkal: hol, mikor (késleltetve, görgetésre, kilépési szándékra, bármely hivatkozásról), milyen gyakran, melyik eszközön és mettől meddig
- Megamenü, beúszó mobilmenü, görgetésre változó fejléc; diavetítő áttűnéssel, végtelenített lapozással, bélyegképekkel és videóval; egymás utáni, soronkénti és görgetéshez kötött animációk
- Feltételek: egy elem nyelv, dátum vagy egy mező értéke szerint jelenik meg
- Ügyfél mód: az ügyfél a szövegeket és a képeket szerkeszti, az elrendezést nem tudja elrontani
- Logó elem, amely bizonyos oldalakon más logót mutat, olvasási idő és olvasási folyamatjelző; a háttér színe, képe, videója vagy színátmenete egy helyen, átfedéssel
- Mozgások külső könyvtár nélkül: soronként, szavanként vagy betűnként érkező szöveg, formából kinyíló kép, görgetésre táguló, kivilágosodó vagy az oldalt átszínező szekció, az egeret követő kártya, oldalváltás; aki kevesebb mozgást kér, annál minden a helyén áll
- Tartalomdiák tizenhat elrendezésben (lapozható kártyák, bento, mozaik, kinyíló panelek, lépések nagy képpel, tartalomfülek, logófal …), kézi tételekből, bejegyzésekből, ismétlődő mezőből vagy egy képmappából
- Diagramok tíz fajtában (sáv és oszlop, két adatsor, korfa, gyűrűk, mérők, ütemterv, cél és tény, részek egy egészből, értékelések), kézzel felvett vagy beillesztett sorokból, CSV-fájlból, bejegyzésekből vagy ismétlődő mezőből; JavaScript nélkül is olvashatók, a felolvasóknak táblázattal, és ha engeded, a látogató képként is elmentheti
- A panelek az elemhez igazodnak: a Stílus panel csak az elemhez tartozó csoportokat mutatja, a legfontosabbal az elején; az elrendezések kis rajzokból választhatók; a lista, a harmonika, a fülek és a diák tételei a szülő paneljén szerkeszthetők
- Saját betűtípusok a rendszerben (Straqe Sans, Straqe Text): feltöltés és külső szolgáltató nélkül, nyelvi részekre bontva, hogy egy oldal csak azt töltse le, amire szüksége van

### Menük, űrlapok, e-mail

- Menük húzással, JavaScript nélkül is működő mobilmenüvel
- Űrlapok feltételes mezőkkel, több lépéssel, számított mezőkkel és fájlfeltöltéssel
- Beküldések az adminban, CSV-export, értesítő és visszaigazoló levél
- Fizetés az űrlapban: fix vagy számított összeg, Barionnal, SimplePayjel vagy Stripe-pal
- Beépített spamvédelem; mellé Turnstile, hCaptcha vagy reCAPTCHA is választható
- Hírlevél-feliratkozás: Mailchimp, MailerLite, Brevo, Sender

### Webshop

- Termékek változatokkal (lista, gombok vagy színminta) és készlettel, letölthető termék, szolgáltatás, a vevő által megadott szöveg vagy fájl
- Időzíthető akciós ár az előző 30 nap legalacsonyabb árával, kuponok (akár az akciós termékek kizárásával), elhagyott kosár levél
- Magyar, EU-s (OSS, VIES-ellenőrzés) és nemzetközi ÁFA; tíz pénznem, boltonként egy
- Fizetés: Barion, SimplePay, Stripe, átutalás, utánvét; visszatérítés az adminból
- Számlázás: Számlázz.hu, Billingo
- Szállítás: saját módok, Foxpost-, GLS- és Packeta-csomagpont, súlyhatár, csomagadatok exportja, csomagkövető link
- Vásárlás vendégként vagy vevői fiókkal, online elállás, termékimport CSV-ből (WooCommerce-ből is)

### Események

- Események előadókkal, kategóriákkal és párhuzamos szekciós programmal; folyamatok lépésekben
- Ismétlődő események, egyenként lemondható alkalmakkal
- Lista, havi naptár, „most zajlik”; letölthető és követhető naptárfájl
- A program CSV-fájlból beolvasható és abba menthető

### Foglalás

- Időpont, napokra szóló kölcsönzés, csoportos óra, sorszám és ajánlatkérés
- Nyitvatartás, szabadnapok, munkatársak és helyszínek; a szabad időpontokat a rendszer ezekből számolja
- A vevő a saját oldalán áthelyezheti vagy lemondhatja a foglalását; betelt napnál várólista
- Teljes ár, előleg vagy fizetés nélkül; visszaigazoló és emlékeztető levelek
- Titkos naptárcím a Google Naptárhoz vagy a telefonhoz

### Nyelvek, kereső, marketing

- Magyar és angol admin felület, felhasználónként választható
- Több nyelv saját címekkel, összekötött fordításokkal és hreflang jelöléssel
- SEO-cím, leírás és megosztási kép oldalanként, sitemap, robots.txt, RSS, strukturált adatok, választható llms.txt
- Átirányítások a hiányzó oldalak naplójával és CSV-importtal
- Google Analytics 4, Tag Manager és Meta Pixel, hozzájárulás után a vásárlásokkal és a beküldött űrlapokkal; látogatottság az admin kezdőlapján
- Lead-források: melyik kampányból vagy oldalról jött egy beküldés vagy rendelés

### Adatvédelem

- Sütisáv Google Consent Mode v2-vel: a mérőkódok megvárják a hozzájárulást
- A YouTube- és Vimeo-lejátszó csak kattintásra töltődik be
- Egy személy adatainak keresése, kiadása és törlése

### Sebesség

- A kész oldalak fájlból, tömörítve jönnek; változáskor a gyorsítótár magától ürül
- Megfelelő méretű és formátumú képek, késleltetett betöltés, előre betöltött betűk és linkek

### Biztonság és üzemeltetés

- Kétlépcsős belépés, belépési korlát, értesítés új eszközről és adminisztrátori fiókról, tevékenységnapló
- Szerepkörök részletes jogokkal, és egy ellenőrző, amely megmondja, valaki miért nem lát valamit
- Ütemezett mentés: a szerverre, S3-kompatibilis tárolóra, FTP-re, SFTP-re, Google Drive-ra vagy Dropboxra; visszaállítás böngészőből
- Aláírt frissítés böngészőből, hiba esetén visszaállással
- Rendszerállapot, háttérfeladatok és oldalankénti sebességmérés
- Csak olvasható JSON API kulcsokkal

### Ami még nincs

- Teljes WordPress-oldal importja (csak termékeket lehet áthozni)

Számla csak a webshop rendeléseiről készül, az űrlapon és a foglalásnál fizetett összegről nem. A fizetéshez, a számlázáshoz és a csomagpontokhoz saját szerződés és kulcs kell, és nem mindegyiket próbáltuk még éles fiókkal. Az ÁFA-beállításokat az értékesítés előtt nézesd meg a könyvelőddel.

## Biztonság, licenc

Biztonsági hibát ne nyilvánosan jelents, hanem a repó **Security** fülén.

Licenc: GPL v3 vagy újabb, garancia nélkül. Copyright (C) 2026 PixelDesigns. A teljes szöveg: [LICENSE](LICENSE).
