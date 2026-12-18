#!/usr/bin/env bash
# Change the app's own identity from tools/brand/<name>/ in one run: the application id
# (Android namespace + applicationId, the Kotlin package and folder, the iOS bundle id), the
# name, description, URL scheme and deep-link host, then the logo, launcher icon, splash
# background color and status-bar icon, and regenerate the native splash (Android + iOS) and
# launcher icons from them.
#
#   tools/apply-identity.sh <name> [--app-id com.acme.app] [--name "Acme"] [--description "..."]
#                                  [--url-scheme acme] [--deep-link-host acme.com] [--team-id ABCDE12345]
#
# The text values may also sit in tools/brand/<name>/identity (a line per value, `app-id: com.acme.app`,
# `name: Acme`, `description: ...`, `url-scheme: acme`, `deep-link-host: acme.com`, `team-id: ABCDE12345`); a flag wins over the file.
# --team-id is your Apple Team ID for iOS signing; the project ships with none (DEVELOPMENT_TEAM empty).
# Run it once; a value you leave out stays as it is (App Go, com.utdsoftware.appgo). Then put your
# google-services.json / GoogleService-Info.plist of the new id in place (see tools/brand/README.md).
#
# Put your art in tools/brand/<name>/ (nothing of it is tracked):
#   logo.png        -> assets/images/logo.png  (splash + in-app logo)
#   icon.png        -> assets/images/app_icon.png (launcher icon source, 1024x1024)
#   splash-color    -> optional hex (e.g. #FEC901) for the splash background
#   stat-icon.png   -> android res/drawable-*/ic_stat_notification.png (status-bar glyph,
#                      alpha = shape; falls back to tools/brand/stat-icon.default.png)
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

NAME="${1:?usage: tools/apply-identity.sh <name> [--app-id ID] [--name NAME] [--description TEXT] [--url-scheme S] [--deep-link-host H] [--team-id ID]}"
shift
BRAND="tools/brand/$NAME"
# Status-bar notification icon (monochrome glyph from tools/brand/<name>/stat-icon.png, the neutral default glyph when absent).
# Runs before the brand-dir early exit so everyone gets it. Its tint is not set here: the app holds no colour, a push carries its own.
PY="$(command -v python3 || command -v python || true)"
[ -n "$PY" ] || { echo "!! apply-identity: python not found (needed for the status-bar icon)"; exit 1; }
"$PY" tools/set_app_identity.py --brand "$BRAND" "$@"
# The client build exports REQUIRE_OWN_STAT_ICON=1: gen-stat-icon.py then fails (and so does this script) for a client without its own glyph.
"$PY" tools/gen-stat-icon.py "$NAME"
if [ ! -d "$BRAND" ]; then
  echo ">> apply-identity: no $BRAND — skipping (create it with your logo.png/icon.png)"
  exit 0
fi

did=0
if [ -f "$BRAND/logo.png" ]; then cp "$BRAND/logo.png" assets/images/logo.png;     echo ">> applied $NAME logo -> assets/images/logo.png"; did=1; fi
if [ -f "$BRAND/icon.png" ]; then cp "$BRAND/icon.png" assets/images/app_icon.png;  echo ">> applied $NAME icon -> assets/images/app_icon.png"; did=1; fi

# Optional splash background color (hex in tools/brand/<name>/splash-color).
if [ -f "$BRAND/splash-color" ]; then
  COLOR="$(tr -d ' \r\n' < "$BRAND/splash-color")"
  sed -i -E "/^flutter_native_splash:/,/^[^[:space:]#]/ s/(color(_dark)?:[[:space:]]*)\"#?[0-9A-Fa-f]{3,8}\"/\1\"${COLOR}\"/" pubspec.yaml
  echo ">> applied $NAME splash color -> ${COLOR}"
fi

[ "$did" -eq 1 ] || { echo ">> apply-identity: nothing to apply for $NAME"; exit 0; }

flutter pub get >/dev/null 2>&1 || true
if grep -q "^flutter_native_splash:" pubspec.yaml; then
  dart run flutter_native_splash:create >/dev/null 2>&1 \
    && echo ">> regenerated native splash (Android + iOS)" \
    || echo "!! native splash regen FAILED — run manually: dart run flutter_native_splash:create"
fi
# flutter_native_splash writes the dark-mode splash into drawable-night-*/ even
# when image_dark == image (the usual case), so the
# same PNG ships twice at every density — 5.2 MB of byte-identical duplicates.
# Android already falls back from drawable-night-<dpi>/ to drawable-<dpi>/, so
# dropping an exact duplicate changes nothing on screen. Only byte-identical
# files are removed; a brand that ever ships a genuinely different dark splash
# keeps it.
dedup=0
for f in android/app/src/main/res/drawable-night*/*.png; do
  [ -f "$f" ] || continue
  day="${f/drawable-night/drawable}"
  [ -f "$day" ] || continue
  if [ "$(sha1sum "$f" | cut -d' ' -f1)" = "$(sha1sum "$day" | cut -d' ' -f1)" ]; then
    rm "$f"; dedup=$((dedup+1))
  fi
done
[ "$dedup" -gt 0 ] && echo ">> dropped $dedup duplicate dark-mode splash images (identical to light)"
find android/app/src/main/res -type d -name 'drawable-night*' -empty -delete 2>/dev/null || true

if [ -f "$BRAND/icon.png" ] && grep -q "^flutter_launcher_icons:" pubspec.yaml; then
  dart run flutter_launcher_icons >/dev/null 2>&1 \
    && echo ">> regenerated launcher icons (Android + iOS)" \
    || echo "!! launcher icon regen FAILED — run manually: dart run flutter_launcher_icons"
fi
echo ">> apply-identity: done for $NAME"
