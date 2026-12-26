# Telepítés

## 1. Helyi fejlesztés (macOS)

### Egyszeri beállítás

```bash
brew install php@8.4 mariadb@11.4
brew services start mariadb@11.4
```

A gépen több PHP-verzió is lehet. A projekthez a 8.4 kell, ezért a terminálban ez legyen elöl:

```bash
export PATH="/opt/homebrew/opt/php@8.4/bin:$PATH"
```

A MariaDB alapból minden hálózati címen figyel. Csak helyi elérésre a `/opt/homebrew/etc/my.cnf.d/local-only.cnf` fájl szűkíti:

```ini
[mariadbd]
bind-address = 127.0.0.1
```

Két adatbázis kell, egy a fejlesztéshez és egy a tesztekhez (`/opt/homebrew/opt/mariadb@11.4/bin/mariadb`):

```sql
CREATE DATABASE cms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE cms_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'cms'@'localhost' IDENTIFIED BY 'sajat-jelszo';
CREATE USER 'cms'@'127.0.0.1' IDENTIFIED BY 'sajat-jelszo';
GRANT ALL ON cms.* TO 'cms'@'localhost', 'cms'@'127.0.0.1';
GRANT ALL ON cms_testing.* TO 'cms'@'localhost', 'cms'@'127.0.0.1';
```

Ezután a projekt mappájában:

```bash
composer install
npm install
cp .env.example .env        # és írd be a DB_PASSWORD értékét
php artisan key:generate
php artisan migrate --seed
```

A `--seed` három helyi tesztfiókot hoz létre, mindegyik jelszava `password`:

| E-mail-cím | Szerepkör |
|---|---|
| `dev@example.com` | Fejlesztő |
| `admin@example.com` | Adminisztrátor |
| `editor@example.com` | Szerkesztő |

Az első kettőnél az első belépéskor be kell állítani a 2FA-t. A `--seed` telepítettnek is jelöli a helyi példányt, ezért a webes telepítő nem indul el.

### Indítás

```bash
composer dev
```

- Nyilvános oldal: http://cms.localhost:8100
- Admin: http://cms.localhost:8100/admin

A saját név azért kell, mert a `localhost` sütijei minden porton közösek: egy másik helyi rendszer különben kiléptetne. A Vite az 5180-as porton fut.

### Ellenőrzés

| Parancs | Mit csinál |
|---|---|
| `composer test` | PHP-tesztek (a `cms_testing` adatbázison) |
| `scripts/test.sh` | ugyanazok a PHP-tesztek csoportokban, egyszerre (kb. 1 perc) |
| `composer lint` | Pint és Larastan |
| `composer format` | PHP-kód automatikus formázása |
| `npm run check` | formátum, lint, típusok és JS-tesztek |
| `npm run format` | JS/Vue-kód automatikus formázása |

## 2. Kiadási csomag

```bash
scripts/build-release.sh
```

Az eredmény a `release/straqe-{verzió}.zip`. A verzió a `VERSION` fájlból jön. A `scripts/trim-vendor.php` kihagyja a külső csomagok tesztjeit, leírásait és a nem használt dátumnyelveket (a licencek maradnak), és a kész csomagot a szkript el is indítja: ha egy szükséges fájl hiányzik, megáll. A csomag mindig az utolsó commitból készül, ezért nem mentett változtatásokkal a szkript megáll.

## 3. Telepítés tárhelyre (SSH nélkül)

Előtte a cPanelben:

- a domain PHP-verziója legyen **8.4 vagy újabb** (MultiPHP Manager vagy Select PHP Version),
- a fájlkezelőben kapcsold be a **rejtett fájlok megjelenítését** (Settings → Show Hidden Files), különben a `.htaccess` kimarad a mozgatásból.

### Telepítés a csomagból (a legegyszerűbb)

A telepítő a kiadási zip része (D-141), külön fájl nem kell hozzá.

1. Töltsd fel a `straqe-….zip`-et az üres `public_html` mappába, és csomagold ki a cPanel fájlkezelőjével (Extract).
2. Nyisd meg a domaint. A csomag telepítője indul el: ellenőrzi a PHP-verziót és a bővítményeket, a csomag aláírását, majd darabokban minden egyes fájlt az aláírt lista szerint. Hiányzó vagy megváltozott fájlnál megáll.
3. Válaszd ki az elrendezést. Ha lehet, az „A” az ajánlott: a telepítő a programot és a beállításokat kiköltözteti a `public_html` melletti `straqe` mappába (ha ez a név már foglalt, mert a tárhelyen másik Straqe-oldal is van: `straqe-{a nyilvános mappa neve}`).
4. A végén a telepítő, a feltöltött zip és az aláírásfájl törlődik, a cPanel alap `index.html`-je `index.html.old` lesz. A `.htaccess`-be a tárhely által írt sorok (például a PHP-verzió) megmaradnak a mieink után. A böngésző a webes telepítőhöz lép (lásd lent).

A kicsomagolás felülírja a mappa `.htaccess` fájlját, ezért a cPanel visszaállhat a tárhely alap PHP-verziójára. Ilyenkor a telepítő megírja, mit kell átállítani; a MultiPHP Managerben állítsd vissza 8.4-re, és töltsd újra az oldalt.

Egyszerre csak az a böngésző futtathatja, amelyik elindította (10 perc után újraindítható). Ha a csomag egy WordPress fölé lett kicsomagolva, a telepítő megáll.

**Ha a tárhely nem tud zipet kicsomagolni:** vedd ki a zipből az `installer.php`-t, töltsd fel a zip mellé a `public_html` mappába, és nyisd meg a `https://domain/installer.php` címet. Ekkor a telepítő maga csomagolja ki a zipet, ugyanazokkal az ellenőrzésekkel.

### A mappák (D-152)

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
3. Add meg az adatbázis, a webhely és a saját fiókod adatait. A fiók jelszava legalább 12 karakter legyen.
4. Lépj be, és állítsd be a 2FA-t. A helyreállító kódokat tedd el a jelszókezelődbe.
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

## 4. Frissítés

### Új verzió kiadása

1. Írd át a verziót a `VERSION` fájlban, és commitolj.
2. Futtasd a `scripts/build-release.sh` szkriptet. A végén a `manifest.sig: signed` sornak meg kell jelennie.

### A kiadási kulcs

A csomagokat egy titkos kulcs írja alá, az oldalak csak az ezzel aláírt csomagot fogadják el. A kulcs helye: `~/.config/pixeldesigns-cms/release.key`.

- **Tarts róla másolatot a jelszókezelődben.** Ha elvész, a meglévő oldalakat egyszer kézzel kell frissíteni.
- Soha ne kerüljön a Gitbe, tárhelyre vagy e-mailbe. Aki megszerzi, a nevedben adhat ki frissítést.
- Új kulcs: `php scripts/release-key.php create`, majd a kiírt nyilvános kulcs a `config/cms.php` fájlba. Az új kulccsal aláírt csomagot csak az az oldal fogadja el, amelyikre ez a `config/cms.php` már felkerült.

### Egy oldal frissítése

1. Admin → Rendszer → Frissítés (csak fejlesztőnek, ismételt jelszókéréssel).
2. Válaszd ki a zipet. A rendszer feltölti, ellenőrzi és kicsomagolja, közben az oldal működik.
3. Indítsd el a frissítést, és a végéig hagyd nyitva a lapot. Az oldal addig karbantartási módban van.

Ha bármelyik lépés hibára fut, vagy bezárod a böngészőt, magától visszaáll a régi verzió és a régi adatbázis. Bezárt böngésző esetén ez 3 perc után, az első látogatáskor történik meg.

A frissítés nem nyúl hozzá: `site/` (benne a `.env`, a mentések és a saját definíciók), `media/`, `cache/`, `robots.txt`, valamint a nyilvános `.htaccess`-nek a `# BEGIN CMS` és `# END CMS` jelölésen kívüli része. **Saját szabályt a `.htaccess`-be mindig a jelölésen kívülre írj.**

### Ha a visszaállítás is elakad

Ritka eset, például elfogyott tárhelynél. Az oldal ilyenkor karbantartási módban marad.

1. Szabadíts fel helyet. A következő látogatás újra megpróbálja a visszaállítást.
2. Ha így sem sikerül, a cPanel fájlkezelőjében, a `site/storage/app/private/update/` mappában:
   - a `files/system` mappát tedd vissza a `site` mellé `system` néven (a mostanit előbb töröld), a `files/public/` tartalmát a nyilvános mappába, felülírva a mostaniakat,
   - a `database.sql` fájlt importáld phpMyAdminban, ha az adatbázis is megváltozott.
3. Töröld a `site/storage/framework/maintenance.php` fájlt. Az oldal ettől kezdve újra működik.
