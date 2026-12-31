# The Fiscal Lens

Economics • Economy • Policy

The WordPress website for The Fiscal Lens: courses, day-wise lessons, free notes, mock tests and a store.

## What is in this repository

| Folder | What it is |
|---|---|
| `fiscal-lens-core/` | WordPress plugin: courses, lessons, notes, question bank, test papers, CSV upload, contact messages, student accounts and progress, test engine, store and payments, AI doubt solver |
| `fiscal-lens/` | WordPress theme: the design and all page layouts |
| `docs/mcq-sample.csv` | Sample file for uploading MCQs |
| `docs/launch.md` | Step-by-step guide to put the website online |
| `build.sh` | Makes the two zip files to upload to WordPress |

## Install

Needs self-hosted WordPress 6.4 or newer and PHP 7.4 or newer.

1. Run `./build.sh`. It puts two zip files in `dist/`.
2. In WordPress, go to **Plugins → Add Plugin → Upload Plugin**, upload file 1 and activate it.
3. Go to **Appearance → Themes → Add Theme → Upload Theme**, upload file 2 and activate it.
4. Open **Fiscal Lens → Start here** and press **Set up my website**.

To update, upload the new zip files the same way, plugin first, and choose "Replace".

## Google login (optional)

Open **Fiscal Lens → Login settings** in WordPress and follow the steps there. The keys can also be set in `wp-config.php` as `FL_GOOGLE_CLIENT_ID` and `FL_GOOGLE_CLIENT_SECRET`. Never put them in this repository.

## Payments (test mode only)

Open **Fiscal Lens → Payments** and add the test keys of Razorpay, PhonePe or PayU. Only the companies' test systems are used, so no real money can move. These settings can also be set in `wp-config.php`:

| Company | Settings |
|---|---|
| Razorpay | `FL_RAZORPAY_KEY_ID`, `FL_RAZORPAY_KEY_SECRET` |
| PhonePe | `FL_PHONEPE_CLIENT_ID`, `FL_PHONEPE_CLIENT_SECRET`, `FL_PHONEPE_CLIENT_VERSION` |
| PayU | `FL_PAYU_KEY`, `FL_PAYU_SALT` |

`FL_PRIVATE_DIR` sets the folder for paid files. A folder outside the public website is safest.

## AI doubt solver

Open **Fiscal Lens → Doubt solver**. It uses Claude by Anthropic, which is a paid service. The key can also be set in `wp-config.php` as `FL_ANTHROPIC_API_KEY`. Answers come only from published lessons and notes, and are shown only when they point to a source. Each student has a daily limit, and the website has a monthly limit.

PDF text is read in the admin's browser with [PDF.js](https://mozilla.github.io/pdf.js/) by Mozilla (Apache License 2.0, in `fiscal-lens-core/assets/pdfjs/`).

## Search engines and security

The plugin adds page descriptions, sharing pictures, structured data and a clean sitemap. Pages with placeholders or draft marks, and private pages, stay out of search engines. It also closes XML-RPC, comments, the public user list and the code editor. **Fiscal Lens → Launch check** shows what is left before going public.

## Progress

- [x] Phase 1: design and public pages
- [x] Phase 2: question bank, test papers and CSV upload
- [x] Phase 3: student login and dashboard
- [x] Phase 4: test engine
- [x] Phase 5: store and payments (Razorpay, PhonePe and PayU, test mode only)
- [x] Phase 6: AI doubt solver
- [x] Phase 7: SEO, security testing and launch check (putting it online: follow [docs/launch.md](docs/launch.md))
- [ ] Real payments (only after separate approval)

## Keep out of this repository

This repository is public. Never add passwords, API keys, `wp-config.php`, student data, paid PDFs or real question files with answers.

Developed by Dhanvir Singh Thakur
