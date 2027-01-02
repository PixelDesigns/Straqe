<div align="center">

<img src="docs/images/banner-en.webp" alt="Straqe: website, shop and booking in one system. The visual builder with a page of a sample ceramics shop." width="100%">

<br><br>

[![Latest release](https://img.shields.io/github/v/release/PixelDesigns/Straqe-CMS?style=flat-square&color=12463A)](../../releases/latest)
[![License: GPL v3](https://img.shields.io/badge/license-GPL%20v3-101815?style=flat-square)](LICENSE)
![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-101815?style=flat-square)
![MariaDB 10.11+](https://img.shields.io/badge/MariaDB-10.11%2B-101815?style=flat-square)

**[Download](../../releases/latest)** · [Install](#install) · [Features](#features) · [Magyar](README.hu.md)

</div>

# Straqe

A content management system with a visual page builder, a web shop and booking, made for ordinary shared hosting. You upload one zip, open your domain and follow the wizard. The server needs no SSH, Composer or Node.js.

> [!NOTE]
> **Early version.** It is tested automatically and has been installed locally on Apache, but it has not run on a live site yet. Try it on an empty domain first, and keep backups.

## Why Straqe

<table>
<tr>
<td width="33%" valign="top"><b>Everything in one system</b><br><br>Builder, forms, shop, booking, events, popups, SEO and backups come built in. There are no plugins to collect and keep up to date.</td>
<td width="33%" valign="top"><b>Runs on ordinary hosting</b><br><br>PHP, MariaDB and a cron job are enough. Installing, updating and restoring all happen in the browser.</td>
<td width="33%" valign="top"><b>Fast pages</b><br><br>Finished pages are served from files, with pictures in the right size and format.</td>
</tr>
<tr>
<td valign="top"><b>Private by default</b><br><br>Tracking codes wait for consent, and video players load only on a click. Fonts come from your own server.</td>
<td valign="top"><b>Safe updates</b><br><br>Packages are signed and every file is checked. When a step fails, the previous version comes back.</td>
<td valign="top"><b>Only what you need</b><br><br>Features are modules. Switch on the shop or the booking when the site needs it, and leave the rest off.</td>
</tr>
</table>

<img src="docs/images/site.webp" alt="A page made with the builder: light on a desktop, dark on a phone" width="100%">

## A look inside

### The builder

<table>
<tr>
<td width="50%" valign="top"><img src="docs/images/builder-chart.webp" alt="The builder with a chart selected and its kinds as small drawings"><br><b>Pick from drawings.</b> Layouts, charts, buttons and tabs show what they look like before you choose.</td>
<td width="50%" valign="top"><img src="docs/images/builder-grid.webp" alt="The grid editor under the canvas with the columns and rows of a mosaic"><br><b>Grid editor.</b> Drag elements to their place and size, for each screen size on its own.</td>
</tr>
<tr>
<td valign="top"><img src="docs/images/builder-scene.webp" alt="The motion panel with the four steps of a scene"><br><b>Motion without a library.</b> Put the elements of a section in order, and they appear one after the other.</td>
<td valign="top"><img src="docs/images/elements.webp" alt="A picture with clickable points, an audio player, questions and four counters"><br><b>Over 65 elements.</b> Pictures with clickable points, players, counters, price cards, podcasts, maps and more.</td>
</tr>
</table>

### Light and dark

<img src="docs/images/dark-mode.webp" alt="The same page in light and in dark mode, side by side" width="100%">

The dark colors are worked out from yours, and you can change any of them. Visitors get the mode of their device, or switch it themselves.

### Content, shop and booking

<table>
<tr>
<td width="50%" valign="top"><img src="docs/images/text-elements.webp" alt="A post with a chart in its text, and the settings of the chart under it"><br><b>Elements inside a text.</b> Put a chart, a podcast, a gallery or a form into a post, and see it while you write.</td>
<td width="50%" valign="top"><img src="docs/images/shop.webp" alt="A product page with sizes and colour swatches"><br><b>Web shop.</b> Variants, stock, coupons, online payment, pickup points and invoicing.</td>
</tr>
<tr>
<td valign="top"><img src="docs/images/booking.webp" alt="The booking page with a calendar"><br><b>Booking.</b> Appointments, classes and rentals, with free times counted from your opening hours.</td>
<td valign="top"><img src="docs/images/design-dark.webp" alt="The dark mode tab of the Design page, in the dark theme of the admin"><br><b>Design system.</b> Colors, dark mode, fonts and fluid sizes in one place. The admin has a light and a dark theme too.</td>
</tr>
</table>

The pictures show an invented shop.

## Features

Open a topic to see the details.

<details>
<summary><b>Visual builder</b> · over 65 elements, design system, dark mode, motion, templates</summary>
<br>

**On the canvas**

- Drag and drop, separate settings per screen size, hover, focus and after-scrolling styles
- Several elements at once: move, copy, style or wrap them; copy a style from one element to another
- Panels that follow the element: only the groups it has, the most important first; layouts picked from small drawings
- A grid editor under the canvas: columns, rows, places and sizes by dragging, screen by screen; shaped edges for sections
- Settings of the whole page in the builder: header and footer on or off, background, one-page navigation, SEO, sharing, custom code
- A color picker with the colors of your design, linked to them
- Client mode: the client edits texts and pictures, and cannot break the layout

**Elements**

- Section, container, heading, image, video, button, icon, menu, list, accordion, tabs, slider, form, query loop and more
- Headings with highlighted, changing or typed words; bold, links, columns and drop caps in plain texts
- Buttons, accordions, tabs, timelines and dividers in several looks; the parts of accordions and tabs are styled on their own
- Content slides in sixteen layouts, from typed items, entries, a repeater field or a folder of pictures
- Charts in ten kinds, from typed or pasted rows, a CSV file, entries or a repeater field; readable without JavaScript, with a data table for screen readers
- Testimonials in seven layouts, galleries with a lightbox, before-and-after pictures, pricing cards with a monthly and yearly switch, timeline, counters in twenty looks, countdowns in six, logo wall, a map that loads only on a click
- Tables edited like a small spreadsheet, pasted from Excel or read from CSV, entries or a repeater field; sortable and searchable, and turning into cards in a narrow place
- A code element for your own HTML, CSS and JavaScript, held back until consent where it needs one
- Comparison tables and price lists, readable on a phone
- Audio player with a transcript, podcasts from Spotify, Apple Podcasts and YouTube, pictures with clickable points, videos of YouTube, Facebook and Instagram, YouTube playlists, icons that draw themselves
- Logo that can change by page, reading time and progress, table of contents, breadcrumbs, author box

**Design system**

- Colors, fluid spacing and type scales, element styles, global classes, all offered by the pickers of the builder; type sizes in categories
- Variables and classes imported in bulk: pasted CSS, a plain list, spreadsheet columns or a text file, with a preview
- Dark mode of the site: the dark colors are worked out from yours and can be changed one by one, with a switch for the visitors
- Your own content types, taxonomies and fields, made in the admin without code: groups, repeating rows, relations, and a file to take them to the next site
- Small surprises for the visitors, each optional: a message on the tab they left (also about a waiting cart), words in the source code, a secret word, confetti after an order or a sent form
- Fonts uploaded to your own server, or the two that come with it (Straqe Sans, Straqe Text)
- Frosted glass, filters, blend modes, clip shapes, picture, video and gradient backgrounds without writing CSS
- Soft lights behind any section or box, still or slowly moving, and borders that light up near the mouse
- Motion without a library: text by line, word or letter, scenes whose pieces follow each other, rows that move sideways and lines that draw themselves on scrolling, cards that follow the pointer, page transitions; it stands still for visitors who prefer less motion

**Templates and data**

- Reusable components and sections; templates for headers, footers, content types and shop pages
- Data of an entry inside any text ("From {fields.price}"), lists filtered and ordered by fields, display conditions for elements, pages and posts by date, time, language, country, browser, system, sign-in, role, field or cookie choice
- Mega menu, sections of the builder dropping down in the menu, slide-in mobile menu, an arrow of your choice beside submenus, a header that changes on scrolling
- Popups with rules of their own: where, when, how often, on which device and between which dates
- Accessibility settings where they have an effect: names, descriptions, roles, decoration

</details>

<details>
<summary><b>Content</b> · pages, blog, own content types, media library</summary>
<br>

- Pages and blog, and your own content types and categories, defined in JSON files without programming ([guide](docs/CONTENT-TYPES.md), Hungarian)
- Field types: text, rich text, number, date, link, color, choice, media, relation, group, repeating rows and more
- Draft, scheduled publishing, expiry date, password-protected pages, revisions that can be restored
- Elements of the builder inside the text of a post: a podcast, a chart, a gallery or a form, seen as on the page while you write
- Tables, callouts and a table of contents in rich text; the table of contents can go into every post by itself
- Duplicating, bulk actions, search and replace across the whole site with a preview
- Media library with folders, image sizes, WebP and AVIF, protected folders, "where is it used", and the earlier versions of a replaced file
- Saved filters above the lists, and colored collections for the pages: the home page and the legal pages find theirs by themselves

</details>

<details>
<summary><b>Web shop</b> · products, VAT, payment, shipping, invoicing</summary>
<br>

- Products with variants (as a list, buttons or colour swatches), stock, downloadable products, services, and texts or files given by the customer
- Product reviews with stars and photos: approval, answers, a verified purchase mark, one invitation after the order is done
- Sale prices with a schedule and the lowest price of the previous 30 days, coupons (not for items on sale, if you wish), abandoned cart e-mail
- Hungarian, EU (OSS, VIES check) and international VAT; ten currencies, one per shop
- Payment: Barion, SimplePay, Stripe, Revolut, PayPal, Mollie, bank transfer, cash on delivery; refunds from the admin
- Invoicing: Számlázz.hu, Billingo
- Shipping: own methods, pickup points of Foxpost, GLS, Packeta, the Hungarian Post, DPD, DHL, UPS and Express One, weight limits, links to follow the parcel
- Parcels sent and labels printed from the order, with the same eight carriers
- Guest checkout or customer accounts, online withdrawal form, product import from CSV (WooCommerce too)

</details>

<details>
<summary><b>Booking and events</b> · appointments, classes, rentals, programs, calendars</summary>
<br>

- Appointments, rentals by the day, group classes, queue numbers and requests for a quote
- Opening hours, days off, staff and locations; free times are counted from all of them
- Customers move or cancel their booking on a page of their own; waiting list for full days
- Full payment, a deposit, or none; confirmations and reminders by e-mail
- A secret calendar address for Google Calendar or a phone
- Events with speakers, categories and a program with parallel tracks; processes described in steps
- One price list for the whole site: pages, services and products take their prices from it, with a draft, a preview of what changes, and earlier lists
- Document library with versions, a file per language and a permanent link; for everybody, chosen people or the buyers of a product, with expiring links, read confirmations and expiry warnings
- Recurring events, with single dates that can be cancelled
- Lists, a month calendar, what is on now; calendar files to download or subscribe to
- The program read from and written to a CSV file

</details>

<details>
<summary><b>Menus, forms and e-mail</b> · conditional and multi-step forms, payment, newsletters</summary>
<br>

- Menus by drag and drop, with a mobile menu that works without JavaScript, and items only for phones or only for computers
- Forms with conditional fields, several steps, calculated fields and file upload
- Submissions in the admin, CSV export, notification and confirmation e-mails
- Payment inside a form: a fixed amount or a calculated one, with any of the online payment providers
- Spam protection built in; Turnstile, hCaptcha or reCAPTCHA can be added
- Newsletter sign-up: Mailchimp, MailerLite, Brevo, Sender

</details>

<details>
<summary><b>Languages, SEO and marketing</b> · translations, structured data, redirects, lead sources</summary>
<br>

- Admin interface in English and Hungarian, chosen per user
- Several languages with their own addresses, linked translations and hreflang
- SEO title, description, sharing data, AI summary and custom code per page, also from the builder, sitemap, robots.txt, RSS, structured data, optional llms.txt
- Search in what you choose: pages, posts, products or all of them, for all the words or any
- Redirects with a log of missing pages and CSV import
- Google Analytics 4, Tag Manager, Meta Pixel, Microsoft Clarity, Hotjar, TikTok and LinkedIn, each after its own consent; purchases and sent forms are reported
- Built-in visitor statistics without cookies or visitor identifiers, on your own server
- Lead sources: which campaign or site a form submission or an order came from

</details>

<details>
<summary><b>Privacy and speed</b> · consent, personal data, retention, page cache</summary>
<br>

- Cookie banner with Google Consent Mode v2: tracking codes wait for consent
- YouTube and Vimeo players load only after a click
- Finding, exporting and deleting the data of a person
- A cookie list for visitors that writes itself from the settings, in the banner and as a page element
- A log of consents without names or IP addresses, retention limits, encrypted backups
- Customers can download their own data; unused accounts are deleted after a warning letter
- Finished pages are served from files, compressed, with the cache emptied when something changes
- Pictures in the right size and format, lazy loading, preloaded fonts, prefetched links

</details>

<details>
<summary><b>Security and operation</b> · two-factor login, roles, backups, signed updates, API</summary>
<br>

- Two-factor login, login limits, alerts about new devices and administrator accounts, activity log
- Roles with detailed permissions, and a check that explains why somebody cannot see something
- Access for one person: until a given day, with single rights added or taken away, or only for chosen pages and categories
- Roles carried to the next site in a file, activity log as CSV
- Backups on a schedule: on the server, S3-compatible storage, FTP, SFTP, Google Drive, Dropbox; restore from the browser
- Looks for a new version every week; one button downloads it, checks its signature, makes a backup and updates, and rolls back when a step fails
- System status, background jobs, and a speed test per page
- Read-only JSON API with keys

</details>

### Works with

| Area                       | Services                                                                            |
| -------------------------- | ----------------------------------------------------------------------------------- |
| **Payment**                | Barion, SimplePay, Stripe, Revolut, PayPal, Mollie, bank transfer, cash on delivery |
| **Invoicing**              | Számlázz.hu, Billingo                                                               |
| **Pickup points, parcels** | Foxpost, GLS, Packeta, MPL (Hungarian Post), DPD, DHL, UPS, Express One             |
| **Newsletter**             | Mailchimp, MailerLite, Brevo, Sender                                                |
| **Measuring**              | Google Analytics 4, Tag Manager, Meta Pixel                                         |
| **Backups**                | S3-compatible storage, FTP, SFTP, Google Drive, Dropbox                             |

These services need your own contracts and keys, and not all of them have been tried with a live account.

### Languages

The admin and the installer speak English and Hungarian; every user picks their own. The built-in texts of the public pages exist in English, Hungarian and German. The guides in `docs/` are in Hungarian.

## Install

**You need:** PHP 8.4 or newer, MariaDB 10.11 or newer, Apache or LiteSpeed with `.htaccess`, and a cron job (every minute, or every 5 minutes).

1. Download `straqe-x.y.z.zip` from **[Releases](../../releases/latest)**.
2. Create an empty database and a database user at your host.
3. Upload the zip to the empty web root (`public_html`) and unpack it with the file manager of your host.
4. Open your domain. The installer checks the server, the signature of the package and every file of it, then moves the program and your settings out of the web root.
5. Follow the wizard: database, your own account and picture, light or dark, site, and what kind of site it is (blog, landing page, business site, portfolio or web shop; this decides which modules are on). It signs you in at the end. It asks for a code and shows which file it is in (`site/install-code.txt` in the new `straqe` folder beside your web root).
6. Set the cron job that the System status page shows.

The full guide, updates included: [docs/INSTALLATION.md](docs/INSTALLATION.md) (Hungarian).

### What is in this repository

The same system as in the zip, unpacked.

| Folder    | What it holds                                                                 |
| --------- | ----------------------------------------------------------------------------- |
| `system/` | the program, replaced as a whole by an update                                 |
| `site/`   | your own files: settings, backups, content types                              |
| `assets/` | what the admin interface needs                                                |
| `docs/`   | installation, and [your own content types](docs/CONTENT-TYPES.md) (Hungarian) |

## Good to know

- A whole WordPress site cannot be imported yet, only products.
- Only the shop makes invoices. Payments in a form or for a booking do not.
- Have an accountant check the VAT settings before you sell.

## Security

Please do not open a public issue for a vulnerability. Report it on the **Security** tab of this repository ("Report a vulnerability").

## License

Copyright (C) 2026 PixelDesigns

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version. It comes without any warranty. See [LICENSE](LICENSE).

The dependencies keep their own licenses. The icons are from [Lucide](https://lucide.dev) (ISC). The names and logos of payment, invoicing and parcel providers belong to their owners.
