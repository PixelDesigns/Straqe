# Telepítés és frissítés

## 1. Telepítés tárhelyre (SSH nélkül)

Előtte a cPanelben:

- a domain PHP-verziója legyen **8.4 vagy újabb** (MultiPHP Manager vagy Select PHP Version),
- a fájlkezelőben kapcsold be a **rejtett fájlok megjelenítését** (Settings → Show Hidden Files), különben a `.htaccess` kimarad a mozgatásból.

### Telepítés a csomagból (a legegyszerűbb)

A telepítő a kiadási zip része, külön fájl nem kell hozzá.

1. Töltsd fel a `straqe-….zip`-et az üres `public_html` mappába, és csomagold ki a cPanel fájlkezelőjével (Extract).
2. Nyisd meg a domaint. A csomag telepítője indul el: ellenőrzi a PHP-verziót és a bővítményeket, a csomag aláírását, majd darabokban minden egyes fájlt az aláírt lista szerint. Hiányzó vagy megváltozott fájlnál megáll.
3. Válaszd ki az elrendezést. Ha lehet, az „A” az ajánlott: a telepítő a programot és a beállításokat kiköltözteti a `public_html` melletti `straqe` mappába (ha ez a név már foglalt, mert a tárhelyen másik Straqe-oldal is van: `straqe-{a nyilvános mappa neve}`).
4. A végén a telepítő, a feltöltött zip és az aláírásfájl törlődik, a cPanel alap `index.html`-je `index.html.old` lesz. A `.htaccess`-be a tárhely által írt sorok (például a PHP-verzió) megmaradnak a mieink után. A böngésző a webes telepítőhöz lép (lásd lent).

A kicsomagolás felülírja a mappa `.htaccess` fájlját, ezért a cPanel visszaállhat a tárhely alap PHP-verziójára. Ilyenkor a telepítő megírja, mit kell átállítani; a MultiPHP Managerben állítsd vissza 8.4-re, és töltsd újra az oldalt.

Egyszerre csak az a böngésző futtathatja, amelyik elindította (10 perc után újraindítható). Ha a csomag egy WordPress fölé lett kicsomagolva, a telepítő megáll.

**Ha a tárhely nem tud zipet kicsomagolni:** vedd ki a zipből az `installer.php`-t, töltsd fel a zip mellé a `public_html` mappába, és nyisd meg a `https://domain/installer.php` címet. Ekkor a telepítő maga csomagolja ki a zipet, ugyanazokkal az ellenőrzésekkel.

### A mappák

Egy telepített oldalon a program és a webhely saját fájljai külön vannak:

| Mappa | Mi van benne | Frissítéskor |
|---|---|---|
| `system/` | a program | egyben cserélődik, ne írj bele |
| `site/` | a webhelyé: `.env`, `storage/` (mentések, naplók, védett fájlok), `definitions/` (saját típusok, elemek) | érintetlen |
| `assets/` | az admin fájljai, betűtípusok, ikonok | egyben cserélődik |
| `media/` | a feltöltött képek | érintetlen |
| `cache/` | a kész oldalak, bármikor törölhető | érintetlen |

### „A” elrendezés (ajánlott)

A `system/` és a `site/` a nyilvános mappán kívül van, így a web felől semmilyen címen nem érhető el.

```
/home/fiok/
├── straqe/
│   ├── system/
│   └── site/
└── public_html/
    ├── index.php, .htaccess
    └── assets/, cache/, media/
```

A telepítő magától így rendezi el. Kézzel is lehet: hozd létre a `straqe` mappát a `public_html` **mellett**, és a kicsomagolt `system` és `site` mappát mozgasd át bele; az `index.php` megtalálja. A nyilvános mappa helyét a telepítő a `site/.env` fájlba írja (`CMS_PUBLIC_PATH`), hogy a cron is tudja. Ha később átnevezed vagy áthelyezed a mappát, ezt a sort is módosítsd.

### „B” elrendezés (tartalék)

Akkor kell, ha a `public_html` mellé nem lehet mappát tenni. Ugyanezek a mappák mind a `public_html`-ben vannak, mozgatni semmit nem kell.

### Hogyan van elzárva a `system/` és a `site/`

1. A nyilvános mappa `.htaccess` fájlja minden rájuk mutató kérést elutasít, ahogy a rejtett fájlokat (`.env`, `.git`) is.
2. Mindkét mappában saját `.htaccess` van, amely ettől függetlenül is tilt mindent, `mod_rewrite` nélkül is. A `site/` mappáét a frissítés pótolja, ha hiányzik.
3. A telepítő a `site/` mappát 0700 jogosultságra állítja, ha a PHP a fiók tulajdonosaként fut: így a szerver többi felhasználója és maga a webszerver sem olvassa.
4. A rendszer a telepítéskor és utána minden éjjel kívülről is megpróbálja elolvasni mindkét mappát (Rendszerállapot → „Belső fájlok védelme”). Ha sikerül neki, a telepítés nem megy tovább, amíg a hiba fennáll.

Az `assets/`, a `cache/` és a `media/` mappában PHP nem futhat.

### Ha az oldal Cloudflare vagy más közvetítő mögött van

A `site/.env` fájlba írd be a közvetítő címeit vesszővel elválasztva, különben a rendszer minden látogatót egynek lát, és a belépési és űrlapkorlát mindenkit egyszerre zár ki:

```
CMS_TRUSTED_PROXIES=173.245.48.0/20,103.21.244.0/22
```

A Rendszerállapot oldal figyelmeztet, ha ez hiányzik. `*` értéket ne írj be: akkor bárki hamis címet mondhat magának.

### Az oldal saját definíciói

Ha az ügyfélnek saját tartalomtípusai vagy elemei vannak, a fejlesztői gép `site/` mappájának tartalmát töltsd fel a `site/definitions/` mappába (hozd létre, ha nincs). A frissítés soha nem nyúl hozzá, a mentésbe bekerül. Leírás: [CONTENT-TYPES.md](CONTENT-TYPES.md).

### A webes telepítő

Előtte a cPanelben hozz létre egy üres adatbázist és egy felhasználót (MySQL Databases), és rendeld hozzá minden joggal.

1. Nyisd meg a domaint. A telepítő ellenőrzi a tárhelyet, és kéri a **telepítőkódot**.
2. A kódot a fájlkezelőben a `site/install-code.txt` fájlban találod; a pontos helyét a telepítő kiírja.
3. Menj végig a képernyőkön, mindegyiken egy téma van:
   - **Adatbázis:** a cPanelben létrehozott adatbázis neve, felhasználója és jelszava.
   - **Fiók:** vezetéknév, keresztnév, e-mail-cím és egy legalább 12 karakteres jelszó.
   - **Profil** (kihagyható): saját fotó, avatar vagy monogram, és a megjelenítendő név.
   - **Megjelenés** (kihagyható): világos, sötét vagy a gép beállítása szerint.
   - **Weboldal:** név, nyelv, időzóna és az admin címe. Az admin címe később nem módosítható a felületen.
   - **Weboldaltípus:** blog, landing page, üzleti weboldal, portfólió vagy webshop. Ez dönti el, mely modulok kapcsolódnak be; a listában modulonként módosíthatod, és később a Modulok oldalon is.
4. A telepítés végén a rendszer azonnal beléptet. Jegyezd fel az admin címét, és állítsd be a kétlépcsős azonosítást: az admin csak utána nyílik meg. A helyreállító kódokat tedd el a jelszókezelődbe.
5. A Rendszerállapot oldal megmutatja a cron-parancsot. Másold be a cPanel → Cron Jobs menübe, „Once Per Minute” beállítással.
6. Az E-mail menüben add meg az SMTP-adatokat, és küldj egy próbalevelet.
7. Tölts fel egy képet a Médiatárba. A Rendszerállapot oldalon a „Médiamappa” sor legyen rendben, a „Képformátumok” sorban pedig szerepeljen a WEBP (és ha a szerver tudja, az AVIF).

A telepítő a végén véglegesen zárolja magát. Ha egy lépés hibára fut, javítás után ugyanonnan folytatható.

### Ellenőrzés telepítés után

| Cím | Elvárt eredmény |
|---|---|
| `/` | „Hamarosan” oldal |
| `/install` | 404 |
| `/.env` | 403 |
| `/site/.env` | „A”: 403 vagy 404, „B”: 403 |
| `/system/VERSION` | „A”: 403 vagy 404, „B”: 403 |
| `/media/.htaccess` | 403 |
| egy `.php` fájl a `media/` vagy az `assets/` mappában (fájlkezelőből feltöltve, próbának) | 403, és utána töröld |

## 2. Frissítés

### Egy oldal frissítése

1. Admin → Eszközök → Frissítés (csak fejlesztőnek, ismételt jelszókéréssel).
2. Ha van új verzió, a **Letöltés és frissítés** gomb mindent elintéz: letölti a GitHubról, ellenőrzi, mentést készít és frissít. A végéig hagyd nyitva a lapot. A rendszer hetente magától megnézi, van-e új, és a kezdőlapon meg levélben is szól; az **Ellenőrzés most** gomb azonnal megnézi.

Ha a tárhely nem éri el a GitHubot, fájlból is megy:

1. Válaszd ki az új `straqe-….zip`-et. Aláírás nélküli vagy módosított csomagot a rendszer nem fogad el. A rendszer feltölti, ellenőrzi és kicsomagolja, közben az oldal működik.
2. Indítsd el a frissítést, és a végéig hagyd nyitva a lapot. Az oldal addig karbantartási módban van.

Ha bármelyik lépés hibára fut, vagy bezárod a böngészőt, magától visszaáll a régi verzió és a régi adatbázis. Bezárt böngésző esetén ez 3 perc után, az első látogatáskor történik meg.

A frissítés nem nyúl hozzá: `site/` (benne a `.env`, a mentések és a saját definíciók), `media/`, `cache/`, `robots.txt`, valamint a nyilvános `.htaccess`-nek a `# BEGIN CMS` és `# END CMS` jelölésen kívüli része. **Saját szabályt a `.htaccess`-be mindig a jelölésen kívülre írj.**

### Ha a visszaállítás is elakad

Ritka eset, például elfogyott tárhelynél. Az oldal ilyenkor karbantartási módban marad.

1. Szabadíts fel helyet. A következő látogatás újra megpróbálja a visszaállítást.
2. Ha így sem sikerül, a cPanel fájlkezelőjében, a `site/storage/app/private/update/` mappában:
   - a `files/system` mappát tedd vissza a `site` mellé `system` néven (a mostanit előbb töröld), a `files/public/` tartalmát a nyilvános mappába, felülírva a mostaniakat,
   - a `database.sql` fájlt importáld phpMyAdminban, ha az adatbázis is megváltozott.
3. Töröld a `site/storage/framework/maintenance.php` fájlt. Az oldal ettől kezdve újra működik.
