#!/usr/bin/env bash
# Runs ON THE SERVER (Xserver), called by the android workflow after a signed build.
# Usage: remote-app-release.sh <app-base-dir> <apk-path> [notes]
# Registers the APK in 端末アプリ配信 and publishes it (terminals install it when idle), then removes the upload.
set -euo pipefail

BASE="$1"; APK="$2"; NOTES="${3:-}"

PHP="${PHP_BIN:-}"
[ -n "$PHP" ] || for c in php8.4 /usr/bin/php8.4 /opt/php-8.4*/bin/php; do
  if command -v "$c" >/dev/null 2>&1 || [ -x "$c" ]; then PHP="$(command -v "$c" || echo "$c")"; break; fi
done
[ -n "$PHP" ] || { echo "PHP 8.4 was not found."; exit 1; }

status=0
(cd "$BASE/current" && "$PHP" artisan mp:app-release-import "$APK" --notes="$NOTES" --publish) || status=$?
rm -f "$APK"
exit $status
