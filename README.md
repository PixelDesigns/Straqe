# Straqe

**English** · [Magyar](README.hu.md)

A content management system for ordinary shared hosting (cPanel), with a visual page builder and a built-in web shop. It installs from the browser like WordPress: no SSH, Composer or Node.js on the server.

> **Early version.** It is tested automatically and has been installed locally on Apache, but it has not run on a live site yet. Try it on an empty domain first, and keep backups.

> **Language.** The admin interface and the installer speak English and Hungarian; every user picks their own. The public pages have Hungarian, English and German texts. Most of the documents in `docs/` are in Hungarian.

## Install

**Do not use the green "Code → Download ZIP" button for a website.** That is the source code, and it does not run without a build.

1. Open **[Releases](../../releases)** and download `straqe-x.y.z.zip`.
2. Create an empty database and a database user at your host.
3. Upload the zip to the empty web root (`public_html`) and unpack it with the file manager of your host.
4. Open your domain. The installer checks the server, the signature of the package and every file of it, then moves the program and your settings out of the web root.
5. Follow the wizard: database, site, your own account. It asks for a code: the wizard shows which file it is in (`site/install-code.txt` in the new `straqe` folder beside your web root; use the file manager of your host).
6. Set the cron job that the System status page shows.

The full guide, updates included, is in [docs/INSTALLATION.md](docs/INSTALLATION.md) (Hungarian).

### Requirements

- PHP 8.4 or newer, MariaDB 10.11 or newer
- Apache or LiteSpeed with `.htaccess`
- a cron job (every minute, or every 5 minutes)

## Features

Blog, builder, forms, languages, comments, popups, projects, services, shop and API are modules: what a site does not need can be switched off, and the dashboard offers what is off.

### Content

- Pages and blog, and your own content types and categories, defined in JSON files without programming
- Field types: text, rich text, number, date, link, color, choice, media, relation, group, repeating rows and more
- Draft, scheduled publishing, expiry date, password-protected pages, revisions that can be restored
- Duplicating, bulk actions, search and replace across the whole site with a preview
- Media library with folders, image sizes, WebP and AVIF, protected folders, and "where is it used"

### Visual builder

- Over 30 elements: section, container, heading, image, video, button, icon, menu, list, accordion, tabs, slider, popup, form, query loop, share buttons and more
- Drag and drop on the canvas, separate settings per screen size, hover styles, scroll animations
- Select several elements at once: move, copy, style or wrap them together; copy a style from one element to another
- Frosted glass, filters, blend modes and clip shapes without writing CSS
- Design system: colors, fonts uploaded to your own server, fluid spacing and type scales, element styles, global classes
- Reusable components and sections, templates for headers, footers, content types and shop pages
- Gallery with a lightbox, icons on buttons, captions, overlays and video backgrounds; data of an entry inside any text ("From {fields.price}")
- More elements: testimonials in seven layouts (moving rows and columns, bento, portraits …), ratings, pricing cards, timeline, counter, progress bar, countdown, marquee / logo wall, a map that loads only on a click, table of contents, previous / next entry, author box
- Galleries from picked pictures or a folder of the media library (grid, masonry, rows of equal height, bento, showcase, a row to turn); videos from YouTube, Vimeo and TikTok, in place or in a popup; before-and-after pictures; lists with icons and links; icons from the set or your own SVG
- Accessibility settings on the elements where they have an effect: a name for screen readers, the element that names or describes it, a role, decoration
- Lists of entries anywhere: related or hand-picked ones, filtered and ordered by fields, with page numbers or a "Load more" button; breadcrumbs; the rows of a repeater field in a template
- Privacy by default: consent for every measuring code, a list of cookies and processors for the notice, retention limits, encrypted backups
- Popups with rules of their own: where, when (delay, scroll, exit intent, any link), how often, on which device and between which dates
- Mega menu, slide-in mobile menu, a header that changes on scrolling; slider with fade, endless turning, thumbnails and video; staggered, line-by-line and scroll-linked animations
- Conditions: show an element by language, date or the value of a field
- Client mode: the client edits texts and pictures, and cannot break the layout
- Logo element that can show another logo on certain pages, reading time and reading progress; background colour, picture, video or gradient in one place, with an overlay
- Motion without a library: text arriving by line, word or letter, pictures opening from a shape, sections that grow, light up or recolour the page while scrolling, cards that follow the pointer, page transitions; all of it stands still for visitors who prefer less motion
- Content slides in sixteen layouts (cards to page through, bento, mosaic, expanding panels, steps with a large picture, content tabs, logo wall …), from items typed by hand, entries, a repeater field or a folder of pictures
- Charts in ten kinds (bars and columns, two series, population pyramid, rings, meters, timeline, target and actual, parts of a whole, ratings), from typed or pasted rows, a CSV file, entries or a repeater field; readable without JavaScript, with a data table for screen readers, and saved as a picture by the visitor if you allow it
- Panels that follow the element: the style panel shows only the groups an element has, the most important first; layouts are picked from small drawings; the items of a list, an accordion, tabs and slides are edited in their parent's panel
- Fonts of its own (Straqe Sans, Straqe Text): no upload and no outside service, cut into parts by script so a page loads only what it needs

### Menus, forms, e-mail

- Menus by drag and drop, with a mobile menu that works without JavaScript
- Forms with conditional fields, several steps, calculated fields and file upload
- Submissions in the admin, CSV export, notification and confirmation e-mails
- Payment inside a form: a fixed amount or a calculated one, with Barion, SimplePay or Stripe
- Spam protection built in; Turnstile, hCaptcha or reCAPTCHA can be added
- Newsletter sign-up: Mailchimp, MailerLite, Brevo, Sender

### Shop

- Products with variants (as a list, buttons or colour swatches), stock, downloadable products, services, and texts or files given by the customer
- Sale prices with a schedule and the lowest price of the previous 30 days, coupons (not for items on sale, if you wish), abandoned cart e-mail
- Hungarian, EU (OSS, VIES check) and international VAT; ten currencies, one per shop
- Payment: Barion, SimplePay, Stripe, bank transfer, cash on delivery; refunds from the admin
- Invoicing: Számlázz.hu, Billingo
- Shipping: own methods, Foxpost, GLS and Packeta pickup points, weight limits, parcel data export, links to follow the parcel
- Guest checkout or customer accounts, online withdrawal form, product import from CSV (WooCommerce too)

### Events

- Events with speakers, categories and a program with parallel tracks; processes described in steps
- Recurring events, with single dates that can be cancelled
- Lists, a month calendar, what is on now; calendar files to download or subscribe to
- The program read from and written to a CSV file

### Booking

- Appointments, rentals by the day, group classes, queue numbers and requests for a quote
- Opening hours, days off, staff and locations; free times are counted from all of them
- Customers move or cancel their booking on a page of their own; waiting list for full days
- Full payment, a deposit, or none; confirmations and reminders by e-mail
- A secret calendar address for Google Calendar or a phone

### Languages, search engines, marketing

- Admin interface in English and Hungarian, chosen per user
- Several languages with their own addresses, linked translations and hreflang
- SEO title, description and sharing image per page, sitemap, robots.txt, RSS, structured data, optional llms.txt
- Redirects with a log of missing pages and CSV import
- Google Analytics 4, Tag Manager and Meta Pixel, with purchases and sent forms after consent; visitor statistics on the dashboard
- Lead sources: which campaign or site a form submission or an order came from

### Privacy

- Cookie banner with Google Consent Mode v2: tracking codes wait for consent
- YouTube and Vimeo players load only after a click
- Finding, exporting and deleting the data of a person

### Speed

- Finished pages are served from files, compressed, with the cache emptied when something changes
- Pictures in the right size and format, lazy loading, preloaded fonts, prefetched links

### Security and operation

- Two-factor login, login limits, alerts about new devices and administrator accounts, activity log
- Roles with detailed permissions, and a check that explains why somebody cannot see something
- Backups on a schedule: on the server, S3-compatible storage, FTP, SFTP, Google Drive, Dropbox; restore from the browser
- Signed updates from the browser, rolled back when a step fails
- System status, background jobs, and a speed test per page
- Read-only JSON API with keys

### Not there yet

- Importing a whole WordPress site (only products can be imported)

Payments in a form or for a booking make no invoice, only the shop does. The payment, invoicing and parcel services need your own contracts and keys, and not all of them have been tried with a live account. Have an accountant check the VAT settings before you sell.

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
