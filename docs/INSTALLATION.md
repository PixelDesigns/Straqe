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

Az eredmény a `release/straqe-{verzió}.zip`. A verzió a `VERSION` fájlból jön. A csomag mindig az utolsó commitból készül, ezért nem mentett változtatásokkal a szkript megáll.

## 3. Telepítés tárhelyre (SSH nélkül)

Előtte a cPanelben:

- a domain PHP-verziója legyen **8.4 vagy újabb** (MultiPHP Manager vagy Select PHP Version),
- a fájlkezelőben kapcsold be a **rejtett fájlok megjelenítését** (Settings → Show Hidden Files), különben a `.htaccess` kimarad a mozgatásból.

### Telepítés a csomagból (a legegyszerűbb)

A telepítő a kiadási zip része (D-141), külön fájl nem kell hozzá.

1. Töltsd fel a `straqe-….zip`-et az üres `public_html` mappába, és csomagold ki a cPanel fájlkezelőjével (Extract).
2. Nyisd meg a domaint. A csomag telepítője indul el: ellenőrzi a PHP-verziót és a bővítményeket, a csomag aláírását, majd darabokban minden egyes fájlt az aláírt lista szerint. Hiányzó vagy megváltozott fájlnál megáll.
3. Válaszd ki az elrendezést. Ha lehet, az „A” az ajánlott: a telepítő az alkalmazást kiköltözteti a `public_html` melletti `cms` mappába, a nyilvános fájlokat pedig a helyükre teszi.
4. A végén a telepítő, a feltöltött zip és az aláírásfájl törlődik, a cPanel alap `index.html`-je `index.html.old` lesz. A `.htaccess`-be a tárhely által írt sorok (például a PHP-verzió) megmaradnak a mieink után. A böngésző a webes telepítőhöz lép (lásd lent).

A kicsomagolás felülírja a mappa `.htaccess` fájlját, ezért a cPanel visszaállhat a tárhely alap PHP-verziójára. Ilyenkor a telepítő megírja, mit kell átállítani; a MultiPHP Managerben állítsd vissza 8.4-re, és töltsd újra az oldalt.

Egyszerre csak az a böngésző futtathatja, amelyik elindította (10 perc után újraindítható). Ha a csomag egy WordPress fölé lett kicsomagolva, a telepítő megáll.

**Ha a tárhely nem tud zipet kicsomagolni:** vedd ki a zipből az `installer.php`-t, töltsd fel a zip mellé a `public_html` mappába, és nyisd meg a `https://domain/installer.php` címet. Ekkor a telepítő maga csomagolja ki a zipet, ugyanazokkal az ellenőrzésekkel.

### „A” elrendezés (ajánlott)

Az alkalmazás a nyilvános mappán kívül van, így a fájljaihoz a web felől nem lehet hozzáférni.

```
/home/fiok/
├── cms/            ← az alkalmazás
└── public_html/    ← csak a cms/public tartalma
```

1. Hozz létre egy `cms` mappát a `public_html` **mellett**. A neve pontosan `cms` legyen.
2. Töltsd fel bele a zipet, és csomagold ki.
3. A `cms/public` **teljes tartalmát** (a rejtett `.htaccess`-t is) mozgasd a `public_html` mappába.
4. Töröld a zipet.

Az `index.php` magától megtalálja a szomszédos `cms` mappát. A nyilvános mappa helyét a telepítő a `.env` fájlba írja (`CMS_PUBLIC_PATH`), hogy a cron is tudja. Ha később átnevezed vagy áthelyezed a mappát, ezt a sort is módosítsd.

### „B” elrendezés (tartalék)

Akkor kell, ha a `public_html` mellé nem lehet mappát tenni.

1. Töltsd fel a zipet a `public_html` mappába, és csomagold ki. Semmit nem kell mozgatni.
2. Töröld a zipet.

A gyökérben lévő `.htaccess` minden kérést a `public/` mappába irányít, így a többi fájl nem érhető el. Ezt a fájlt ne töröld. A telepítő és utána minden nap a rendszer is kipróbálja, hogy a belső fájlok tényleg nem olvashatók-e kívülről (Rendszerállapot → „Belső fájlok védelme”).

### Ha az oldal Cloudflare vagy más közvetítő mögött van

A `.env` fájlba írd be a közvetítő címeit vesszővel elválasztva, különben a rendszer minden látogatót egynek lát, és a belépési és űrlapkorlát mindenkit egyszerre zár ki:

```
CMS_TRUSTED_PROXIES=173.245.48.0/20,103.21.244.0/22
```

A Rendszerállapot oldal figyelmeztet, ha ez hiányzik. `*` értéket ne írj be: akkor bárki hamis címet mondhat magának.

### Az oldal saját definíciói

A csomag nem tartalmaz `site/` mappát, hogy a frissítés soha ne írja felül. Ha az ügyfélnek saját tartalomtípusai vannak, töltsd fel a `site/` mappát az alkalmazás mappájába (A elrendezésben `cms/site/`). Enélkül csak a beépített Oldal és Blogbejegyzés típus van. Leírás: [CONTENT-TYPES.md](CONTENT-TYPES.md).

### A webes telepítő

Előtte a cPanelben hozz létre egy üres adatbázist és egy felhasználót (MySQL Databases), és rendeld hozzá minden joggal.

1. Nyisd meg a domaint. A telepítő ellenőrzi a tárhelyet, és kéri a **telepítőkódot**.
2. A kódot a fájlkezelőben az alkalmazás `storage/app/private/install-code.txt` fájljában találod.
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
| `/storage/logs/laravel.log` | 404 |
| `/vendor/autoload.php` | 404 |
| `/composer.json` | 404 |
| `/media/.htaccess` | 403 |
| egy `.php` fájl a `media/` mappában (fájlkezelőből feltöltve, próbának) | 403, és utána töröld |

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

A frissítés nem nyúl hozzá: `site/`, `public/media/`, `.env`, `storage/`, a lecserélt favicon és robots.txt, valamint a `.htaccess` fájloknak a `# BEGIN CMS` és `# END CMS` jelölésen kívüli része. **Saját szabályt a `.htaccess`-be mindig a jelölésen kívülre írj.**

### Ha a visszaállítás is elakad

Ritka eset, például elfogyott tárhelynél. Az oldal ilyenkor karbantartási módban marad.

1. Szabadíts fel helyet. A következő látogatás újra megpróbálja a visszaállítást.
2. Ha így sem sikerül, a cPanel fájlkezelőjében, az alkalmazás `storage/app/private/update/` mappájában:
   - a `files/base/` tartalmát mozgasd vissza az alkalmazás mappájába, a `files/public/` tartalmát a nyilvános mappába, felülírva a mostaniakat,
   - a `database.sql` fájlt importáld phpMyAdminban, ha az adatbázis is megváltozott.
3. Töröld a `storage/framework/maintenance.php` fájlt. Az oldal ettől kezdve újra működik.
