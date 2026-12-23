# Manual screenshots

The in-app manuals (`config/manuals.php`, shown at `/{admin,merchant,agent}/manual`) display one
screenshot per item from `public/img/manual/{portal}/{key}.webp`. `shoot.js` regenerates them from a
local demo server; `export.js` builds the delivery copies (self-contained HTML + A4 PDF).

Each manual item is `[title, route, steps, image key, shot path?]`. The page captured for an item is
its route, or the optional shot path (relative to the portal, e.g. `merchants/1`) for detail pages.
`@login` / `@two-factor` are captured during sign-in. `tests/Feature/Portal/ManualTest.php` checks
that every image exists and that every menu screen (`config/menus.php`) has a manual item.

## Requirements

Node with `playwright` + Chromium, PHP, and `cwebp` or ImageMagick (`convert` with WebP support).

## 1. Demo database and server (never point this at a real database)

```bash
cd platform
export DB_CONNECTION=sqlite DB_DATABASE=/tmp/manual-demo.sqlite
touch $DB_DATABASE && php artisan migrate --seed --force && php artisan mp:demo-data
APP_URL=http://127.0.0.1:8790 MAIL_MAILER=log QUEUE_CONNECTION=sync php artisan serve --port=8790 &
```

Demo logins (password `Demo-pass-2026!`): `demo-admin@example.com`, `demo-m-cafe@example.com`
(a merchant that is also an agent), `demo-agent-p@example.com`; `demo-m-hotel@example.com` is used for
the merchant change-request form. The script replaces the mailed two-factor code with a known one in
the demo database and inserts fresh rate snapshots so screens show yen amounts.

## 2. Screenshots

```bash
SHOTS_DB=/tmp/manual-demo.sqlite node tools/manual-shots/shoot.js            # all portals
SHOTS_DB=/tmp/manual-demo.sqlite node tools/manual-shots/shoot.js merchant   # one portal
SHOTS_DB=/tmp/manual-demo.sqlite SHOTS_ONLY=shop,stock node tools/manual-shots/shoot.js agent   # only these images
```

Viewport 1280x800, device scale 1, top of the page, WebP quality 72 (about 25-50KB each, ~3MB in
total). Optional: `SHOTS_BASE` (default `http://127.0.0.1:8790`), `SHOTS_PASSWORD`. The script exits
non-zero and lists the pages it could not capture (error status or redirect). Detail pages use demo
IDs (e.g. `INV-2611-0003`, `O-0004`); update the shot paths in `config/manuals.php` if the demo data changes.

## 3. Delivery copies

```bash
node tools/manual-shots/export.js /path/to/output   # manual-{admin,merchant,agent}.html and .pdf
```
