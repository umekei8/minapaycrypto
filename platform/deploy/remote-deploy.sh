#!/usr/bin/env bash
# Runs ON THE SERVER (Xserver) after the release files were uploaded.
# Usage: remote-deploy.sh <app-base-dir> <release-dir> "<docroot> [<docroot> ...]" <app-url> [first-admin-email]
# Every docroot (one per sub-domain) is linked to the same current/public; Laravel routes by host.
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
mkdir -p "$SHARED"/storage/{app/public,framework/{cache/data,sessions,views},logs}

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
say "Migrate"
"$PHP" artisan migrate --force
"$PHP" artisan db:seed --class=MasterSeeder --force   # re-runnable; never overwrites admin edits made with a new effective date
if [ -n "$FIRST_ADMIN" ]; then
  "$PHP" artisan mp:bootstrap-admin "$FIRST_ADMIN"   # no-op once any admin exists
fi
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

# ---- switch "current" atomically ----
ln -sfn "$RELEASE" "$BASE/current.tmp"
mv -Tf "$BASE/current.tmp" "$BASE/current"
say "current -> $RELEASE"

# ---- document roots of the sub-domains -> current/public ----
# Only sub-domains already created in the Xserver panel (their folder exists) are linked.
# A folder holding anything but Xserver's default page is left alone and the deploy stops.
for DOCROOT in $DOCROOTS; do
  if [ -L "$DOCROOT" ]; then
    ln -sfn "$BASE/current/public" "$DOCROOT"
    say "linked: $DOCROOT"
  elif [ -d "$DOCROOT" ]; then
    others="$(find "$DOCROOT" -mindepth 1 -maxdepth 1 ! -name index.html ! -name .htaccess ! -name default_page.png | head -5)"
    if [ -n "$others" ]; then
      echo "STOP: $DOCROOT contains files other than the default page:"; echo "$others"
      echo "Nothing was removed. Move them away or tell the developer, then deploy again."
      exit 1
    fi
    mv "$DOCROOT" "$DOCROOT.default-$(date +%Y%m%d%H%M%S)"
    ln -s "$BASE/current/public" "$DOCROOT"
    say "linked: $DOCROOT (default page kept as backup)"
  else
    say "SKIPPED: $DOCROOT does not exist. Add the sub-domain in the Xserver panel, then deploy again."
  fi
done

# ---- keep the 5 latest releases ----
ls -1dt "$BASE"/releases/*/ | tail -n +6 | xargs -r rm -rf

say "Cron (set once in the Xserver panel, every minute):"
echo "$PHP $BASE/current/artisan schedule:run >> /dev/null 2>&1"
say "Done: $APP_URL"
