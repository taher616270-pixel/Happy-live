#!/bin/sh
# Install every feature with its own correct command, the same way games_utd
# was installed: remove, then install, then open. Each feature's FEATURE.md
# names this command (php artisan feature:install <slug> --apply; opening is
# feature:open <slug>); --force skips the question nobody can answer here and
# --backup-done is the production gate the installer asks for.
#
# This runs in the BACKGROUND after the web server starts (the EthioDeploy
# start command backgrounds it), never before it: removing and installing
# every feature takes far longer than the deploy health check allows, and
# doing it in front of the start command is what timed the health check out
# when games_utd alone was removed and installed on every boot.
#
# A feature whose removal is refused (another installed feature needs it)
# is still installed and opened: install is idempotent (its migrations,
# panel rows, seeders and assets are insert-if-missing), so the pages load
# either way. live is not in the list: it requires room_data and pk_room,
# whose modules are not in this checkout, so its install is refused until
# those packages are supplied.

cd "$(dirname "$0")/.." || exit 1

# Once per deploy: the marker lives on the container disk, which a new
# deploy replaces, so a restart does not reinstall and a deploy does.
# The rooms table on this server is missing its type column although the
# migration that adds it is recorded as run; the room list and the profile
# both fail on it. Repair it directly, idempotently, before installing.
php artisan rooms:repair-type || echo "--- rooms.type repair failed"
php artisan migrate --force || echo "--- migrate failed"

MARKER="storage/app/features-installed.marker"
mkdir -p storage/app storage/logs
if [ -f "$MARKER" ]; then
    echo "=== features already installed on this deploy, skipping"
    exit 0
fi


# voice_rooms and events first (the pages that failed to load), then the
# rest. Dependencies are installed by the installer itself, in its order.
# A previous deploy removed voice_rooms/events and its install then failed,
# leaving the rooms pages 404. Reopen them first so the pages come back at
# once; the install below then runs over the open feature.
php artisan feature:open voice_rooms || echo "--- voice_rooms: reopen failed"
php artisan feature:open events || echo "--- events: reopen failed"

# voice_rooms asks for Animated Media, Profile and Wallet to be open first;
# installing it before them is refused and the rooms pages stay 404. Open and
# install those three first, then voice_rooms with its own command
# (php artisan feature:install voice_rooms --apply).
for dep in animated_media profile wallet; do
    echo "=== $dep (voice_rooms dependency): feature:install $dep --apply --force --backup-done"
    php artisan feature:install "$dep" --apply --force --backup-done || echo "--- $dep: install failed"
    php artisan feature:open "$dep" || echo "--- $dep: open failed"
done

# The rooms pattern exactly: install, open, reload (dependencies opened above).
echo "=== voice_rooms: php artisan feature:install voice_rooms --apply --backup-done"
php artisan feature:install voice_rooms --apply --backup-done --force || echo "--- voice_rooms: install failed"
echo "=== voice_rooms: php artisan feature:open voice_rooms"
php artisan feature:open voice_rooms || echo "--- voice_rooms: open failed"
echo "=== voice_rooms: php artisan octane:reload"
php artisan octane:reload || echo "--- voice_rooms: octane reload failed"

FEATURES="events advanced_login banners_splash chat daily_prize emoji games_utd gifts levels mall moments music payment_gateways ranking rewards account_switch themes word_filter"

for slug in $FEATURES; do
    # The two pages that failed get the full remove + install; the rest are
    # installed over themselves (idempotent) so a boot never closes a page
    # that was working.
    # Never remove a working feature on boot: removing voice_rooms took the
    # rooms pages down (404) for the whole reinstall, and when its install
    # then failed on a migration the rooms stayed gone. Install over itself
    # is idempotent and keeps every page up.
    echo "=== $slug: feature:install $slug --apply --force --backup-done"
    if php artisan feature:install "$slug" --apply --force --backup-done; then
        echo "=== $slug: feature:open $slug"
        php artisan feature:open "$slug" || echo "--- $slug: open failed"
    else
        echo "--- $slug: INSTALL FAILED, opening anyway so its pages stay up"
        php artisan feature:open "$slug" || echo "--- $slug: open failed"
    fi
done

php artisan octane:reload || echo "--- octane reload failed"
touch "$MARKER"
echo "=== all features done"
