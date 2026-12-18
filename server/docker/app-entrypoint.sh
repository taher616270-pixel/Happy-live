#!/bin/sh
# Starts the app container: publishes the public files of the features that are open NOW (php artisan feature:assets), then runs the
# container's command (supervisord, which starts Octane).
# Why at start: feature:assets writes into /app/public of the RUNNING container, which is neither the image nor a volume, so a
# recreated container (a deploy, a changed .env, a pulled image) started without them and the pages that use them answered 404 (the
# VIP deploy of 2026-11-30: the events).
# The switch file is the one the app itself reads (config modules.activators.file.statuses-file: MODULES_STATUSES_FILE when the container
# sets it, else /app/modules_statuses.json). This script sets NO default and exports nothing: supervisord and Octane get the container's
# environment as it is (a default here made an install whose switch file is /app/modules_statuses.json see every feature off).
# feature:assets touches no database and skips a file already in place (same sha256), so a normal start only hashes the feature files.
# A failure to publish is logged and the app starts anyway (decision 2026-11-30): a page without its pictures is better than no app,
# and the deploy's own check (a request for the published files) stops a release whose files are missing.
set -u
APP_ROOT="${APP_ROOT:-/app}"

# timeout: a publish that hangs (a stuck disk, a lock) must not keep Octane from starting; 124 is timeout's own exit code
out=$(timeout 120 php "$APP_ROOT/artisan" feature:assets --no-interaction 2>&1)
rc=$?
if [ "$rc" -eq 0 ]; then
    echo "app-entrypoint: $out"
elif [ "$rc" -eq 124 ]; then
    echo "app-entrypoint: ERROR feature:assets timed out after 120s, the public files of the features (public/events, ...) may be missing: $out" >&2
else
    echo "app-entrypoint: ERROR feature:assets failed (exit $rc), the public files of the features (public/events, ...) may be missing: $out" >&2
fi

exec "$@"
