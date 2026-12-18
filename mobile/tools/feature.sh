#!/usr/bin/env bash
# Install or remove one feature of the app.
#
#   tools/feature.sh remove <feature> [--dry-run]
#   tools/feature.sh install <feature> [--dry-run]
#
# It flips `enabled` in the feature's own feature.yaml, regenerates everything derived from
# it (lib/src/app_modules.dart, the component packages in pubspec.yaml, the
# manifest / proguard / Info.plist regions), runs `flutter pub get`, `flutter
# analyze lib` and the architecture guards, and prints the data the feature
# leaves on the phone. If analyze or a guard fails the change is rolled back and
# the files that still import the feature are listed: remove those imports first.
#
# --dry-run changes nothing: it says which components drop out, which files
# would be rewritten and who still imports the feature.
set -euo pipefail
cd "$(dirname "$0")/.."

usage() { echo "usage: tools/feature.sh install|remove <feature> [--dry-run]" >&2; exit 2; }
[ $# -ge 2 ] || usage
ACTION="$1"; SLUG="$2"; shift 2
case "$ACTION" in install) STATE=on ;; remove) STATE=off ;; *) usage ;; esac
DRY=""
for a in "$@"; do [ "$a" = "--dry-run" ] && DRY="--dry-run"; done

PY=python3
command -v "$PY" >/dev/null 2>&1 || PY=python

if [ -n "$DRY" ]; then
  exec "$PY" tools/apply_features.py --set "$SLUG" "$STATE" --dry-run
fi

GENERATED=(
  pubspec.yaml
  pubspec.lock
  lib/src/app_modules.dart
  android/app/src/main/AndroidManifest.xml
  android/app/proguard-rules.pro
  android/app/build.gradle
  android/build.gradle
  ios/Runner/Info.plist
  ios/Runner/Runner.entitlements
  ios/Podfile
)
# the feature.yaml files: `enabled` of the feature and of its addons is written there
while IFS= read -r f; do GENERATED+=("$f"); done < <(find lib/src/features -name feature.yaml)
BACKUP="$(mktemp -d)"
for f in "${GENERATED[@]}"; do
  mkdir -p "$BACKUP/$(dirname "$f")"
  cp "$f" "$BACKUP/$f"
done
rollback() {
  echo "!! $ACTION $SLUG failed: restoring the generated files" >&2
  for f in "${GENERATED[@]}"; do cp "$BACKUP/$f" "$f"; done
  rm -rf "$BACKUP"
}

"$PY" tools/apply_features.py --set "$SLUG" "$STATE" || { rollback; exit 1; }

flutter pub get >/dev/null || { rollback; exit 1; }

# Not a pipeline: with pipefail a failing analyze would make `! ... | grep` succeed.
# An error line, or analyze failing without one (a crash), both roll back. A feature that is off, and a part that was
# left off because the feature it hangs under is not here (wallet/charge_level without levels), keep their files in lib
# while their packages leave pubspec.yaml: the errors in their files do not count unless the app still imports them.
ANALYZE_RC=0
flutter analyze lib --no-fatal-infos --no-fatal-warnings >"$BACKUP/analyze.txt" 2>&1 || ANALYZE_RC=$?
cat "$BACKUP/analyze.txt"
ERRORS="$(grep -E "^\s*error" "$BACKUP/analyze.txt" || true)"
COUNTED="$(PYTHONUTF8=1 "$PY" tools/apply_features.py --errors-that-count "$BACKUP/analyze.txt" 2>/dev/null | tr -d '\r')" || COUNTED="$ERRORS"
if [ -n "$COUNTED" ] || { [ "$ANALYZE_RC" -ne 0 ] && [ -z "$ERRORS" ]; }; then
  printf '\n-- the errors that stop this --\n%s\n' "$COUNTED" >&2
  rollback; exit 1
fi

# Guards: the whole-set declaration tests live in test/integration, which a
# buyer's copy does not have (they need every feature present). Run them where
# they exist; everywhere run the architecture guards. The feature's own tests may touch
# other features, so they are run by the buyer after installing what they need.
# Left out: the tests of the whole app (monorepo-only), and the counts of how the features look (look-ratchet), which are held
# against the versions the base came out with, not the ones installed here. Both are in dart_test.yaml.
# One option with both names: flutter test keeps only the last --exclude-tags it is given.
TESTS=()
for t in test/integration/component_declared_test.dart test/integration/native_declared_test.dart; do
  if [ -f "$t" ]; then TESTS+=("$t"); fi
done
if [ -d test/architecture ]; then TESTS+=(test/architecture); fi
if [ ${#TESTS[@]} -gt 0 ]; then
  flutter test --exclude-tags "monorepo-only || look-ratchet" "${TESTS[@]}" || { rollback; exit 1; }
fi

echo
echo "-- data $SLUG leaves on the phone --"
"$PY" tools/apply_features.py --local-data "$SLUG" || true
rm -rf "$BACKUP"
echo "$ACTION $SLUG: done"
