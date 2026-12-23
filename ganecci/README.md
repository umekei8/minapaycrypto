# GANECCI corporate site (ganecci.net)

`public/` is the site as served at https://ganecci.net (imported from the live site on 2026-12-23).
A push to `claude/platform` that changes `ganecci/public/**` publishes it to the Sakura rental server
through `.github/workflows/ganecci-deploy.yml` (files are added or overwritten, never deleted; the
replaced files are backed up on the server in `~/backups/ganecci/`).

Translations for the English view are in `public/assets/i18n.js` (Japanese text → English).
