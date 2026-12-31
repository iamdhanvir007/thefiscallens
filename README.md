# The Fiscal Lens

Economics • Economy • Policy

The WordPress website for The Fiscal Lens: courses, day-wise lessons, free notes, mock tests and a store.

## What is in this repository

| Folder | What it is |
|---|---|
| `fiscal-lens-core/` | WordPress plugin: courses, lessons, notes, question bank, test papers, CSV upload, contact messages, student accounts and progress, test engine |
| `fiscal-lens/` | WordPress theme: the design and all page layouts |
| `docs/mcq-sample.csv` | Sample file for uploading MCQs |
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

## Progress

- [x] Phase 1: design and public pages
- [x] Phase 2: question bank, test papers and CSV upload
- [x] Phase 3: student login and dashboard
- [x] Phase 4: test engine
- [ ] Phase 5: store and payments (Razorpay test mode first)
- [ ] Phase 6: AI doubt solver
- [ ] Phase 7: SEO, security testing and launch

## Keep out of this repository

This repository is public. Never add passwords, API keys, `wp-config.php`, student data, paid PDFs or real question files with answers.

Developed by Dhanvir Singh Thakur
