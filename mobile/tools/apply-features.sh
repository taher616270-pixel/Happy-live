#!/usr/bin/env bash
# Keep pubspec.yaml's component packages in step with the feature declarations (lib/src/features/*/feature.yaml).
#   tools/apply-features.sh            rewrite pubspec.yaml, then flutter pub get
#   tools/apply-features.sh --check    exit 1 when pubspec.yaml is stale (CI)
#   tools/apply-features.sh --list     print the components in use
set -euo pipefail
cd "$(dirname "$0")/.."

PY=python3
command -v "$PY" >/dev/null 2>&1 || PY=python

case "${1:-}" in
  --check|--list) exec "$PY" tools/apply_features.py "$1" ;;
esac

before=$(cksum pubspec.yaml)
"$PY" tools/apply_features.py
if [ "$before" != "$(cksum pubspec.yaml)" ]; then
  flutter pub get
fi
