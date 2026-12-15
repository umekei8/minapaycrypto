#!/usr/bin/env bash
# Runs ON THE SERVER (Xserver) after the release files were uploaded.
# Usage: remote-deploy.sh <app-base-dir> <release-dir> "<docroot> [<docroot> ...]" <app-url> [first-admin-email]
# Every docroot (one per sub-domain) serves the same live release; Laravel routes by host.
# Expects <app-base-dir>/shared/.env.incoming (mode 600) with the values from GitHub Secrets.
set -euo pipefail

BASE="$1"; RELEASE="$2"; DOCROOTS="$3"; APP_URL="$4"; FIRST_ADMIN="${5:-}"
SHARED="$BASE/shared"
umask 077

say() { printf '\n== %s\n' "$*"; }

# ---- PHP binary: the server's default "php" may be older than 8.4 ----
PHP="${PHP_BIN:-}"   # override for local testing
[ -n "$PHP" ] || for c in php8.4 /usr/bin/php8.4 /opt/php-8.4*/bin/php; do
  if command -v "$c" >/dev/null 2>&1 || [ -x "$c" ]; then PHP="$(command -v "$c" || echo "$c")"; break; fi
done
if [ -z "$PHP" ]; then
  echo "PHP 8.4 was not found. Available:"; ls -1 /usr/bin/php* /opt/php-*/bin/php 2>/dev/null || true
  exit 1
fi
say "PHP: $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

# ---- shared files kept across releases ----
mkdir -p "$SHARED"/storage/{app/public,app/private,framework/{cache/data,sessions,views},logs}

# .env = incoming secrets + APP_KEY kept from the previous .env (generated once).
# APP_KEY must never change: encrypted columns (bank accounts, 2FA secrets) depend on it.
KEY=""
[ -f "$SHARED/.env" ] && KEY="$(grep -E '^APP_KEY=' "$SHARED/.env" | head -1 | cut -d= -f2- || true)"
if [ -z "$KEY" ]; then
  KEY="base64:$("$PHP" -r 'echo base64_encode(random_bytes(32));')"
  say "APP_KEY generated (first deploy)"
fi
{ cat "$SHARED/.env.incoming"; echo "APP_KEY=$KEY"; } > "$SHARED/.env.new"
mv "$SHARED/.env.new" "$SHARED/.env"
rm -f "$SHARED/.env.incoming"
chmod 600 "$SHARED/.env"

ln -sfn "$SHARED/.env" "$RELEASE/.env"
rm -rf "$RELEASE/storage"
ln -sfn "$SHARED/storage" "$RELEASE/storage"
mkdir -p "$RELEASE/bootstrap/cache"

cd "$RELEASE"
say "Database connection"
if ! "$PHP" -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); DB::connection()->getPdo();' 2>/dev/null; then
  echo "ERROR: cannot log in to the database. Check PROD_DB_USERNAME / PROD_DB_PASSWORD in GitHub Secrets"
  echo "       against the MySQL user list in the Xserver panel, and that the user has access to the database."
  echo "       Nothing was switched; the current site keeps running."
  exit 1
fi
echo "ok"

say "Migrate"
"$PHP" artisan migrate --force
"$PHP" artisan db:seed --class=MasterSeeder --force   # re-runnable; never overwrites admin edits made with a new effective date
if [ -n "$FIRST_ADMIN" ]; then
  "$PHP" artisan mp:bootstrap-admin "$FIRST_ADMIN"   # no-op once any admin exists
fi
# Staging only: made-up data for every screen, seeded once. A failure never stops the deploy (details in storage/logs).
if "$PHP" artisan env --no-ansi 2>/dev/null | grep -q '\[staging\]'; then
  if "$PHP" artisan mp:demo-data ${FIRST_ADMIN:+"$FIRST_ADMIN"} >/dev/null 2>&1; then echo "Demo data: ok"; else echo "WARNING: demo data was not seeded (see storage/logs on the server)"; fi
fi
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache
say "Page check (CLI)"
"$PHP" artisan mp:page-check || echo "WARNING: a page failed to render (details above)"

# ---- where the sites are served from (read-only; helps match docroots to domains) ----
say "Web folders on this account"
for top in "$HOME"/*/public_html; do
  [ -d "$top" ] || continue
  echo "$top  $(cd "$top" && { ls -d index.* .htaccess 2>/dev/null || true; } | tr '\n' ' ')"
  for d in "$top"/*/; do
    [ -e "$d" ] || continue
    entry="${d%/}"; kind=dir; [ -L "$entry" ] && kind="link -> $(readlink "$entry")"
    idx=$(cd "$entry" 2>/dev/null && { ls -d index.* .htaccess 2>/dev/null || true; } | tr '\n' ' ')
    echo "  $(basename "$entry")/  [$kind] ${idx}"
  done
done

# ---- switch "current" atomically ----
ln -sfn "$RELEASE" "$BASE/current.tmp"
mv -Tf "$BASE/current.tmp" "$BASE/current"
say "current -> $RELEASE"

# ---- document roots of the sub-domains ----
# PHP on this host keeps resolved symlink paths for a long time (realpath cache), so a
# docroot that is a symlink into current/ kept running an old release and broke once that
# release was pruned. A docroot is therefore a real folder: the static files are copied in,
# and its index.php reads the live release with readlink() (not cached) and runs it.
# - our docroot (marker file, or the symlink of earlier deploys): refreshed;
# - folder with only Xserver's default page: replaced (default page kept next to it);
# - folder listed in REPLACE_EXISTING (an old system, even one that is only an .htaccess):
#   moved OUT of public_html to $BACKUP_DIR, never deleted;
# - any other folder with more than the default page: left alone and reported;
# - folder missing (sub-domain not created in the panel): skipped.
# Every folder is handled before the script reports a problem, so one blocked
# sub-domain does not hold back the others.
MARK=".minapay-docroot"
publish() {
  local d="$1"
  mkdir -p "$d"
  rsync -a --delete --exclude "/index.php" --exclude "/$MARK" "$RELEASE/public/" "$d/"
  cat > "$d/index.php.tmp" <<PHP
<?php
// Written by deploy (remote-deploy.sh). Runs the live release; see the note there.
\$release = readlink('$BASE/current');
if (\$release === false || ! is_file(\$release.'/public/index.php')) {
    http_response_code(503);
    exit('Service temporarily unavailable.');
}
require \$release.'/public/index.php';
PHP
  chmod 644 "$d/index.php.tmp"
  mv -f "$d/index.php.tmp" "$d/index.php"
  touch "$d/$MARK"
  chmod 755 "$d"
}
BACKUP_DIR="${BACKUP_DIR:-$HOME/old-system-backup}"
# Links this script made in a folder that turned out not to be a docroot: remove the
# link (only if it points at this app) and move the newest backup of that folder back.
for L in ${UNDO_LINKS:-}; do
  [ -L "$L" ] && [ "$(readlink "$L")" = "$BASE/current/public" ] || continue
  bak=$(ls -1d "$BACKUP_DIR/$(basename "$L")"-* 2>/dev/null | sort | tail -1 || true)
  rm "$L"
  if [ -n "$bak" ]; then mv "$bak" "$L"; say "restored: $L (from $bak)"; else say "unlinked: $L"; fi
done
blocked=""
for DOCROOT in $DOCROOTS; do
  if [ -L "$DOCROOT" ] && [ "$(readlink "$DOCROOT")" = "$BASE/current/public" ]; then
    rm "$DOCROOT"; publish "$DOCROOT"
    say "published: $DOCROOT (was a symlink)"
  elif [ -f "$DOCROOT/$MARK" ]; then
    publish "$DOCROOT"
    say "published: $DOCROOT"
  elif [ -d "$DOCROOT" ] && [ ! -L "$DOCROOT" ]; then
    others="$(find "$DOCROOT" -mindepth 1 -maxdepth 1 ! -name index.html ! -name .htaccess ! -name default_page.png | head -5)"
    stamp="$(date +%Y%m%d%H%M%S)"
    if [[ " ${REPLACE_EXISTING:-} " == *" $DOCROOT "* ]]; then
      mkdir -p "$BACKUP_DIR"
      dest="$BACKUP_DIR/$(basename "$DOCROOT")-$stamp"
      mv "$DOCROOT" "$dest"
      publish "$DOCROOT"
      say "published: $DOCROOT (old files moved, not deleted, to $dest)"
      echo "To restore the old system: rm -r '$DOCROOT' && mv '$dest' '$DOCROOT'"
    elif [ -z "$others" ]; then
      mv "$DOCROOT" "$DOCROOT.default-$stamp"
      publish "$DOCROOT"
      say "published: $DOCROOT (default page kept as backup)"
    else
      echo "BLOCKED: $DOCROOT contains files other than the default page:"; echo "$others"
      blocked="$blocked $DOCROOT"
    fi
  elif [ -e "$DOCROOT" ]; then
    echo "BLOCKED: $DOCROOT is a link this script did not make."
    blocked="$blocked $DOCROOT"
  else
    say "SKIPPED: $DOCROOT does not exist. Add the sub-domain in the Xserver panel, then deploy again."
  fi
done

# ---- keep the 5 latest releases ----
# A pruned release becomes a link to the live one instead of disappearing, so a PHP process
# still holding its old path keeps working (and runs the live code).
# 20261207122559-1863bc8 was deleted while PHP still served it: bring that path back too.
[ -e "$BASE/releases/20261207122559-1863bc8" ] || ln -s "$RELEASE" "$BASE/releases/20261207122559-1863bc8"
find "$BASE/releases" -mindepth 1 -maxdepth 1 -type d | sort -r | tail -n +6 | while IFS= read -r old; do
  rm -rf "$old"; ln -s "$RELEASE" "$old"
done
find "$BASE/releases" -mindepth 1 -maxdepth 1 -type l | while IFS= read -r t; do [ "$t" = "$RELEASE" ] || ln -sfn "$RELEASE" "$t"; done
if [ -n "$blocked" ]; then
  echo "Nothing was removed from:$blocked"
  exit 1
fi

say "Scheduler (Xserver cron)"
"$PHP" "$BASE/current/artisan" mp:cron-check || true

say "Exchange-rate sources reachable from this server"
"$PHP" "$BASE/current/artisan" mp:rates-check || echo "  (rate check failed; payments need at least one source)"

say "Chain data sources reachable from this server"
"$PHP" "$BASE/current/artisan" mp:chains-check || echo "  (chain check failed)"

# ---- recent application errors: exception class and code location only ----
# The Actions log is public, so messages (which can hold addresses or SQL values) are never printed.
say "Recent errors (last 2 days; class and location only)"
for f in $(ls -1t "$SHARED/storage/logs"/laravel-*.log 2>/dev/null | head -2); do
  { grep -a '\.ERROR: ' "$f" || true; } | while IFS= read -r line; do
    t="${line:1:19}"
    cls=$(printf '%s' "$line" | { grep -ao 'object\] ([A-Za-z0-9_\\]*' || true; } | head -1 | sed 's/.*(//; s/\\\\/\\/g')
    loc=$(printf '%s' "$line" | { grep -ao ' at /[^ ]*:[0-9]*)' || true; } | head -1 | sed 's#.*/releases/[^/]*/##; s/)$//')
    echo "  $t ${cls:-?} ${loc:-}"
  done | tail -10
done
echo "(end)"

say "Cron (set once in the Xserver panel, every minute):"
echo "$PHP $BASE/current/artisan schedule:run >> /dev/null 2>&1"
say "Done: $APP_URL"
