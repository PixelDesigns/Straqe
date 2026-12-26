# M14 – Mentés és visszaállítás

Döntések (2026-12-18, D-106): helyben + letöltés, S3-kompatibilis tároló, FTP/FTPS/SFTP, Google Drive és Dropbox; a mentésben az adatbázis, a feltöltött fájlok és a `site/` mappa; ütemezve (alapból naponta, 7 megőrizve); visszaállítás böngészőből, előtte biztonsági mentéssel.

## 1. Korlátok (spec 3. fejezet)

- Nincs `mysqldump`, nincs `exec`: az adatbázist PHP írja ki SQL-be, táblánként, 500 soros darabokban.
- Egy lépés legfeljebb ~20 s: a munka a sorban fut (`RunBackup`), és ahol abbahagyta, onnan folytatja (állapot a `backups` táblában). A cron percenkénti `queue:work`-je viszi tovább.
- A ZIP-et a `ZipArchive` írja; a már tömörített fájlok (kép, videó, PDF) tömörítés nélkül kerülnek bele, így gyors.
- A mentések a nyilvános mappán kívül vannak: `storage/app/private/backups` (telepített oldalon `site/storage/…`).

## 2. Mi van egy mentésben

`cms-mentes-<dátum>-<idő>.zip`:
- `manifest.json`: verzió, dátum, webcím, táblák, fájlok száma;
- `database/NNN-<tábla>.sql`: `DROP TABLE` + `CREATE TABLE` + `INSERT`-ek;
- `files/<forrás>/…`: a bejelentett mappák (`BackupFolders`): a médiatár (`media`), a védett médiafájlok (`protected-media`), az űrlapokra feltöltött fájlok (`form-uploads`) és a `site/` mappa.

Kimarad: a rendszer kódja (azt a kiadási csomag adja), az `.env` (jelszavak), a gyorsítótár, a munkamenetek, a sor és maga a mentéslista. A titkosított beállítások az `APP_KEY`-jel titkosítottak: ugyanarra a telepítésre (vagy ugyanazzal a kulccsal) állítható vissza.

## 2b. Védelem (D-132)

- **Jelszó:** a Mentések oldal beállításainál megadható (legalább 12 karakter, titkosított beállítás, a böngészőbe nem kerül vissza). Ilyenkor az adatbázis és a fájlok AES-256-tal titkosítva kerülnek a ZIP-be (`BackupPassword`); a `manifest.json` olvasható marad, és jelzi (`encrypted`). Visszaállításhoz az oldalnak ugyanazt a jelszót kell ismernie; más jelszónál a feltöltés szavakkal megmondja. A korábbi mentések nem változnak. Ha a tárhely zip-bővítménye nem tud titkosítani, a mentés hibával megáll (nem készül látszólag védett mentés).
- **Külső tárhely:** SFTP vagy FTPS; a sima FTP nem választható, és egy régi ilyen beállítás hibát jelez.
- **Törlési kérések:** egy visszaállítás visszahozná a mentés után törölt személyek adatait. Ezért a törlések az adatbázison és a mentéseken kívül, titkosítva megmaradnak 2 évig (`ErasureLedger`, `storage/app/private/erasures.json`), és a visszaállítás végén újra lefutnak.

## 3. Részek

| Rész | Tartalom |
|---|---|
| **M14.1** | Mentés motorja, helyi tárolás, letöltés, törlés; ütemezés (ki / naponta / hetente, megőrzött darabszám); Rendszer → Eszközök → Mentések. |
| **M14.2** | Visszaállítás böngészőből: listából vagy feltöltött ZIP-ből; előtte biztonsági mentés, karbantartási mód, darabolva; csak fejlesztő, jelszó újra megadásával. |
| **M14.3** | Külső helyek: S3-kompatibilis (saját SigV4-kód), FTP/FTPS (beépített), SFTP (phpseclib). |
| **M14.4** | Google Drive és Dropbox, ügyfelenként saját OAuth-kulccsal (Integrációk), saját kóddal. |

## 4. Elkészült

**M14.1 (2026-12-18):**
- **Rendszer → Eszközök → Mentések** (`system/backups`, jog: `backups.manage`, alapból adminisztrátor és fejlesztő): „Mentés most”, lista haladásjelzővel (a lap 4 másodpercenként frissül, amíg készül), letöltés, törlés, szabad hely.
- Motor: `Core\Backup\BackupRunner` (adatbázis 500 soros darabokban, utána a fájlok, végül a ZIP lezárása), `Jobs\RunBackup` (~20 s egy lépés, utána újra a sorba), `BackupService` (egyszerre csak egy mentés; fél óráig nem haladó mentés elakadtnak számít).
- Mappák a `Core\Backup\BackupFolders` bővítési ponton: `site` (mag), `media` és `protected-media` (médiatár), `form-uploads` (Űrlapok modul). Új modul így teheti bele a saját fájljait.
- Kimaradó táblák: `cache`, `cache_locks`, `sessions`, `jobs`, `job_batches`, `failed_jobs`, `backups`.
- Ütemezés: `backup.schedule` (off/daily/weekly, alapból daily), `backup.keep` (7). Hajnali 2 és 6 óra között fut (a webhely idejében), naponta vagy hetente egyszer. Csak az automatikus mentésekből marad meg a beállított darab; a kézi mentések maradnak, amíg nem törlik őket.
- Figyelem: a mentés minden személyes adatot és a jelszavak lenyomatát is tartalmazza: a letöltött fájlt biztonságosan kell kezelni.

**M14.2 (2026-12-18):**
- **Visszaállítás** a Mentések listájából (jog: `backups.restore`, csak fejlesztő), a jelszó újra megadásával. Előtte figyelmeztetés: mi áll vissza, hogy készül biztonsági mentés, és hogy utána mindenkinek újra be kell jelentkeznie.
- **Mentés feltöltése** a gépről, 2 MB-os darabokban (a tárhely feltöltési korlátja nem számít, legfeljebb 4 GB), utána ugyanúgy visszaállítható („Feltöltött”).
- Ellenőrzés (`BackupArchive`): van leírás (`manifest.json`) és adatbázis, minden fájlnév a saját mappáján belül marad (nincs `../`), és a mentés nem újabb rendszerverzióval készült.
- Menet (`BackupRestore`, `Jobs\RunRestore`, ~20 s-os lépések a sorban): biztonsági mentés a mostani állapotról („Visszaállítás előtti”) → az adatbázis kicsomagolása → a mentésben nem szereplő (újabb) táblák törlése → az adatbázis soronként (`SqlDump::run`) → `migrate` (régebbi mentésnél) → a fájlok egy-egy új mappába a régi mellé → a mappák helycseréje → a munkamenetek törlése, gyorsítótár, beállítások, nyilvános oldalak ürítése (`Restored` esemény).
- Az állapot fájlban van (`<mentések mappája>/restore.json`), mert épp az adatbázis cserélődik. Közben minden kérés karbantartási oldalt kap (`BlockWhileRestoring`, az útválasztás előtt), csak a haladást mutató cím nem (`system/restore/{token}`, bejelentkezés nélkül, a 40 karakteres kód a kulcs). Az ütemezett feladatok szünetelnek, csak a háttérsor fut (az viszi a visszaállítást).
- Hiba esetén a webhely kijön a karbantartásból, a hiba a listában látszik, és a „Visszaállítás előtti” mentés visszahozza az előző állapotot.
- A mentések helye a `CMS_BACKUP_PATH`-szal áthelyezhető; a tesztek ezzel tartják távol a valódi `storage` mappától.

**M14.3 (2026-12-19):**
- **Külső helyek** a Mentések oldalon (jog: `backups.manage`): egy S3-kompatibilis tároló és egy FTP/FTPS/SFTP szerver. Minden új kézi és automatikus mentés felkerül a bekapcsolt helyekre; a visszaállítás előtti biztonsági mentés nem. A listában mentésenként látszik a másolat állapota, a sikertelen vagy hiányzó egy kattintással küldhető. A mentés törlésekor és lejáratakor a külső másolat is törlődik (`DeleteCopy`).
- Darabolva, a sorban (`BackupCopies`, `Jobs\CopyBackup`, ~20 s egy lépés): S3-nál 8 MB-os részekben (multipart), FTP/SFTP-nél a már fent lévő mérettől folytatva. FTP/SFTP-nél a fájl `.part` néven megy fel, és csak a végén kap nevet.
- **S3** (`Destinations\S3Destination`, `S3Signer`): saját SigV4-aláírás, az AWS dokumentációjának két példájával ellenőrizve. Csak `https`. Az Amazonnál a tároló a gépnévbe, másutt az útvonalba kerül.
- **FTP/FTPS/SFTP** (`Destinations\FtpDestination`): SFTP jelszóval vagy privát kulccsal (phpseclib). Az SFTP-szerver azonosítóját az első kapcsolódás megjegyzi; ha később más, a rendszer nem küld semmit, amíg el nem fogadják az újat. A PHP az FTPS tanúsítványát nem ellenőrzi, ezért az SFTP az ajánlott.
- A titkok titkosított beállítások, a böngészőbe nem kerülnek vissza. Ha a szerver, a port vagy a protokoll változik, a jelszót újra meg kell adni: így a tárolt jelszó nem küldhető át egy másik szerverre.
- Valódi próba (2026-12-19): helyi OpenSSH SFTP-szerver és egy kis próba-FTP-szerver, 60 MB-os fájl több lépésben, bájtra azonosan. Valódi S3-szolgáltatóval és FTPS-sel még nem próbáltuk: az éles próbán kell.
- Új hely (M14.4: Google Drive, Dropbox) a `Destination` felülettel és a `Destinations` listájával vehető fel.

**M14.4 (2026-12-19):**
- **Google Drive és Dropbox** a Mentések oldal Külső helyek részében (nem az Integrációknál, hogy minden mentési hely egy helyen legyen). Telepítésenként saját kliensazonosító és titkos kulcs, a felület lépésenként leírja, hogyan készül, és kiírja a bemásolandó visszatérési címet.
- Belépés: OAuth (`BackupCloudController`), egyszer használatos `state` a munkamenetben, 15 percig él. A frissítő token titkosított beállítás, a rövid életű hozzáférési token titkosítva a gyorsítótárban. Más kliensazonosítónál a fiókot újra csatlakoztatni kell; a leválasztás a szolgáltatónál is visszavonja az engedélyt.
- Jogok: a Google-nél `drive.file` (csak a saját maga által létrehozott fájlokat látja, nem érzékeny jog), a Dropboxnál „App folder” és `files.content.write`.
- **Google-figyelmeztetés:** az alkalmazást közzé kell tenni (Publish app). „Testing” állapotban a frissítő token 7 nap után lejár.
- Feltöltés 8 MB-os darabokban, folytathatóan: a Google-nél minden lépés elején lekérdezi, mennyi van fent; a Dropboxnál az `incorrect_offset` válaszból tudja. A Google-nél a „CMS mentések – <domain>” mappába kerülnek.
- Hálózati hiba vagy túlterhelt szerver után minden külső helynél percenként újrapróbálja, összesen négyszer, csak utána jelez hibát.
- Próba: a dokumentáció szabályait követő ál-szerverekkel, bájtra azonosan. **Valódi Google- és Dropbox-fiókkal még nem:** ehhez https-cím kell, az éles próbán kell megnézni.

Ezzel az **M14** teljes (0.13.0).

