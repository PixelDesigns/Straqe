# CMS

A content management system for ordinary shared hosting (cPanel), with a visual page builder and a built-in web shop. It installs from the browser like WordPress: no SSH, Composer or Node.js on the server.

> **Early version.** It is tested automatically and has been installed locally on Apache, but it has not run on a live site yet. Try it on an empty domain first, and keep backups.

> **Language.** The admin interface is Hungarian only for now. The public pages have Hungarian, English and German texts.

## Install

**Do not use the green "Code → Download ZIP" button for a website.** That is the source code, and it does not run without a build.

1. Open **[Releases](../../releases)** and download `cms-x.y.z.zip` and `installer.php`.
2. Create an empty database and a database user at your host.
3. Upload both files, without unpacking, to the empty web root (`public_html`).
4. Open `https://your-domain/installer.php`. It checks the server and the signature of the package, then unpacks it.
5. Follow the wizard: database, site, your own account. It asks for a code, which is in `storage/app/private/install-code.txt` in the folder of the application (use the file manager of your host).
6. Set the cron job that the System status page shows.

The full guide, updates included, is in [docs/INSTALLATION.md](docs/INSTALLATION.md) (Hungarian).

### Requirements

- PHP 8.4 or newer, MariaDB 10.11 or newer
- Apache or LiteSpeed with `.htaccess`
- a cron job (every minute, or every 5 minutes)

## What it does

- **Content:** pages, blog, own content types and fields from JSON files, revisions, scheduling, media library with WebP and AVIF
- **Builder:** sections, reusable components, global classes, design variables, templates, a safe editing mode for clients
- **Site:** menus, forms with conditions and calculations, languages, comments, redirects, SEO fields, sitemap
- **Shop (optional):** variants, stock, EU VAT, coupons, downloads, customer accounts; Barion, SimplePay and Stripe; Számlázz.hu and Billingo; Foxpost, GLS and Packeta pickup points
- **Privacy:** cookie consent with Consent Mode v2, data export and deletion, videos that load only after a click
- **Operation:** two-factor login, backups with restore, signed updates that roll back on failure, health checks

The shop's payment, invoicing and parcel services need your own contracts and keys. Have an accountant check the VAT settings before you sell.

## Development

Laravel 13, Inertia, Vue 3, TypeScript, Tailwind CSS 4. You need PHP 8.4, Composer, Node.js and MariaDB 11.4.

```bash
composer install
npm install
cp .env.example .env    # set DB_PASSWORD
php artisan key:generate
php artisan migrate --seed
composer dev
```

The seeder creates local test accounts with the password `password`; never run it on a live site. Two databases are needed, `cms` and `cms_testing`; see [docs/INSTALLATION.md](docs/INSTALLATION.md).

| Command                    | What it does                             |
| -------------------------- | ---------------------------------------- |
| `composer test`            | PHP tests                                |
| `composer lint`            | Pint and Larastan                        |
| `npm run check`            | format, lint, types and JS tests         |
| `scripts/build-release.sh` | builds the release zip and the installer |

Comments in the code such as "D-101" or "spec 5.5" point to the maintainer's internal design notes, which are not published.

If you distribute your own builds, sign them with your own key: `php scripts/release-key.php create`, then put the public key in `config/cms.php`.

## Security

Please do not open a public issue for a vulnerability. Report it on the **Security** tab of this repository ("Report a vulnerability").

## License

Copyright (C) 2026 PixelDesigns

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version. It comes without any warranty. See [LICENSE](LICENSE).

The dependencies keep their own licenses. The icons are from [Lucide](https://lucide.dev) (ISC). The names and logos of payment, invoicing and parcel providers belong to their owners.
