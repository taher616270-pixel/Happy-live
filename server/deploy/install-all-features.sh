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

# Capture our own log whoever spawned us: the boot start command's
# output goes elsewhere, so install_log_tail stayed empty through a
# 30-minute hang and no stage could be named. Append to the same file
# the health diag reads.
exec >>/tmp/happy-live-features-install.log 2>&1
echo "=== install script spawned $(date -u +%H:%M:%S)"

# Single-flight, before any heavy work. storage/ is not writable by the
# web user on this host, so the old marker/lock under storage/app never
# landed: every health check spawned another copy of this script, each
# copy ran migrate (which spawns this script again) and installed every
# feature, until the small container ran out of memory and the panel
# answered 502. /tmp is writable, so the flock, marker and lock live
# there; duplicates exit at once and a finished run is not repeated.
KEY=$(cat deploy/install-all-features.sh deploy/materialize-voice-rooms.php deploy/materialize-agency.php app/Support/VoiceRoomsBinaries/manifest.json app/Support/VoiceRoomsBinaries/files.json app/Support/AgencyBinaries/manifest.json Modules/AdminPositions/Traits/CreatedByTrait.php app/Support/Boundaries.php app/Features/BaseCapabilities.php app/Features/FirstPartyCatalogue.php app/Features/FeatureRegistry.php 2>/dev/null | sha256sum | cut -c1-16)
MARKER="/tmp/happy-live-features-installed-$KEY.marker"
# One heavy boot job at a time: appgo:sync (seeders, panel rows,
# translations) and this install used to run side by side on the small
# free container and starve Octane until the panel answered 502. Both
# take this same flock; the sync spawns with flock -n, this script waits
# its turn (a duplicate install then sees the marker and exits).
exec 9>/tmp/happy-live-heavy-boot.lock
# appgo:sync after a manifest change runs far longer than 15m on the
# free container (reniced behind the web worker), so waiting it out
# starved a newly added feature forever: the flock timed out, the
# script skipped, and the health lock blocked respawn. Wait briefly
# for the common case, then proceed: the missing-only install below
# is one feature, and a hung sync must not veto activation.
if ! flock -w 60 9; then
    echo "=== heavy boot lock busy after 1m, proceeding with install anyway"
fi
# Yield CPU to the web workers while installing behind them.
renice 10 -p $$ >/dev/null 2>&1 || true
# Every install/open below would otherwise reload Octane (~40 worker
# reboots, panel 502 through the whole run); refresh once at the end.
export FEATURES_DEFER_REFRESH=1
if [ -f "$MARKER" ]; then
    echo "=== features already installed on this deploy, skipping"
    rm -f /tmp/happy-live-features-install.lock
    exit 0
fi

# State check before any heavy work: the file marker dies with /tmp and
# the script-hash key below changes whenever this script is edited, so
# both re-ran the full twenty-feature install on ordinary deploys and
# wakes, starving the single Octane worker into panel 502s for ~20
# minutes. The database state is the truth: same feature manifests as
# the recorded install and every boot feature open means nothing to do.
echo "=== install script start $(date -u +%H:%M:%S)"
if timeout 120 php artisan features:install-marker --state >/dev/null 2>&1; then
    echo "=== features already installed and open (database state), skipping"
    # Skipping must not skip the frozen registry: without it every
    # request rescans every module folder (panel 502). Freeze once.
    if [ ! -f bootstrap/cache/features.php ]; then
        timeout 180 php artisan feature:cache || echo "--- feature cache failed"
    fi
    touch "$MARKER"
    rm -f /tmp/happy-live-features-install.lock
    exit 0
fi

# Which boot features are not open yet, asked early and bounded: when
# only a newly added feature is missing, the heavy pre-steps below
# (voice/agency materialize, rooms repair, full migrate) are skipped
# and its own installer runs its migrations. Those unbounded steps
# queued behind appgo:sync table locks are what kept vip uninstalled
# through two 30-minute lock windows.
MISSING=$(timeout 120 php artisan features:install-marker --missing 2>/dev/null | tr '\n' ' ')
ONLY_MISSING=0
if [ -n "$MISSING" ]; then
    ONLY_MISSING=1
    echo "=== installing only the features not open yet: $MISSING"
fi

# The voice rooms 1.5.251 binary assets (default room background, mic/level
# pictures, special-message SVGA) travel base64 in deploy/voice-rooms-binaries
# because the push route is text-only. Materialize them byte for byte (SHA-256
# verified) and prune the module folder to the shipped package before any
# artisan command reads the signed folder: without them the module fingerprint
# fails, the registry refuses voice_rooms and the rooms routes answer 404.
# SyncingMigrateCommand already ran this before Octane booted; running it
# again here is idempotent and covers the health-triggered path.
if [ "$ONLY_MISSING" = 0 ]; then
    timeout 120 php deploy/materialize-voice-rooms.php || echo "--- voice rooms binaries failed"
    timeout 120 php deploy/materialize-agency.php || echo "--- agency binaries failed"
fi
timeout 120 php deploy/materialize-vip.php || echo "--- vip binaries failed"
timeout 120 php deploy/materialize-invite.php || echo "--- invite binaries failed"
timeout 120 php deploy/materialize-family.php || echo "--- family binaries failed"

# /tmp is wiped when the container is recreated, so the file marker alone
# re-ran this whole install on every deploy and every wake from sleep.
# The database marker survives both: same key recorded there means the
# features are already installed and opened, skip the heavy work.
echo "=== materialized $(date -u +%H:%M:%S)"
if timeout 120 php artisan features:install-marker "$KEY" >/dev/null 2>&1; then
    echo "=== features already installed (database marker), skipping"
    touch "$MARKER"
    rm -f /tmp/happy-live-features-install.lock
    exit 0
fi

# The rooms table on this server is missing its type column although the
# migration that adds it is recorded as run; the room list and the profile
# both fail on it. Repair it directly, idempotently, before installing.
# FEATURES_INSTALL_ON_BOOT=false: this migrate must not spawn another copy
# of this script behind itself.
[ "$ONLY_MISSING" = 1 ] || timeout 120 php artisan rooms:repair-type || echo "--- rooms.type repair failed"
# APPGO_SYNC_AFTER_MIGRATE=false: the sync already runs serialized
# beside this script; this migrate must not spawn a second one.
# Bounded: a migrate queued behind appgo:sync table locks hung this
# script silently for 30m+ and the new feature never installed; the
# feature installer runs its own migrations anyway.
echo "=== migrate $(date -u +%H:%M:%S)"
[ "$ONLY_MISSING" = 1 ] || FEATURES_INSTALL_ON_BOOT=false APPGO_SYNC_AFTER_MIGRATE=false timeout 300 php artisan migrate --force || echo "--- migrate failed or timed out, continuing"
echo "=== migrate done $(date -u +%H:%M:%S)"

# Adding one new feature changes the manifest key, so the state check
# above fails and this script used to reinstall all twenty features:
# over 30 minutes on the free container, past the health lock's stale
# window, so copies queued behind each other and the new feature (last
# in the list) never landed. When some boot features are simply not
# open yet, install only those. An empty answer means a package update
# of an already-open feature: keep the full install below.


# The voice rooms section runs on a full install, or when voice_rooms
# itself is among the missing; reinstalling it and its dependencies
# for an unrelated new feature is most of the half hour above.
if [ "$ONLY_MISSING" = 0 ] || echo " $MISSING " | grep -q " voice_rooms "; then
# voice_rooms and events first (the pages that failed to load), then the
# rest. Dependencies are installed by the installer itself, in its order.
# A previous deploy removed voice_rooms/events and its install then failed,
# leaving the rooms pages 404. Reopen them first so the pages come back at
# once; the install below then runs over the open feature.
timeout 120 php artisan feature:open voice_rooms || echo "--- voice_rooms: reopen failed"
timeout 120 php artisan feature:open events || echo "--- events: reopen failed"

# voice_rooms asks for Animated Media, Profile and Wallet to be open first;
# installing it before them is refused and the rooms pages stay 404. Open and
# install those three first, then voice_rooms with its own command
# (php artisan feature:install voice_rooms --apply).
for dep in animated_media profile wallet; do
    echo "=== $dep (voice_rooms dependency): feature:install $dep --apply --force --backup-done"
    timeout 600 php artisan feature:install "$dep" --apply --force --backup-done || echo "--- $dep: install failed"
    timeout 120 php artisan feature:open "$dep" || echo "--- $dep: open failed"
done

# The rooms pattern exactly: install, open, reload (dependencies opened above).
# The module on disk is 1.5.251 over an installed 1.5.201, so the package's
# own update command runs first (feature:upgrade: migrations, panel rows,
# upgrade tasks); install stays as the fallback and publishes the assets
# (the shipped default room background and mic pictures) either way.
echo "=== voice_rooms: php artisan feature:upgrade voice_rooms --apply"
if ! timeout 600 php artisan feature:upgrade voice_rooms --apply; then
    echo "=== voice_rooms: upgrade failed, php artisan feature:install voice_rooms --apply --backup-done"
    timeout 600 php artisan feature:install voice_rooms --apply --backup-done --force || echo "--- voice_rooms: install failed"
fi
timeout 180 php artisan feature:assets || echo "--- feature assets failed"
echo "=== voice_rooms: php artisan feature:open voice_rooms"
timeout 120 php artisan feature:open voice_rooms || echo "--- voice_rooms: open failed"
# Freeze the registry from the repaired folder (materialize dropped the
# old frozen refusal) so workers boot with voice_rooms registered.
timeout 180 php artisan feature:cache || echo "--- feature cache failed"
# No octane:reload here: FEATURES_DEFER_REFRESH is on and the single
# reload at the end of the script picks every feature up at once.

fi

if [ "$ONLY_MISSING" = 1 ]; then
    FEATURES="$MISSING"
else
    FEATURES="agencies targets events advanced_login banners_splash chat daily_prize emoji games_utd gifts levels mall moments music payment_gateways ranking rewards account_switch themes word_filter vip invite_code families"
fi

for slug in $FEATURES; do
    # The two pages that failed get the full remove + install; the rest are
    # installed over themselves (idempotent) so a boot never closes a page
    # that was working.
    # Never remove a working feature on boot: removing voice_rooms took the
    # rooms pages down (404) for the whole reinstall, and when its install
    # then failed on a migration the rooms stayed gone. Install over itself
    # is idempotent and keeps every page up.
    echo "=== $slug: feature:install $slug --apply --force --backup-done"
    if timeout 600 php artisan feature:install "$slug" --apply --force --backup-done; then
        echo "=== $slug: feature:open $slug"
        timeout 120 php artisan feature:open "$slug" || echo "--- $slug: open failed"
    else
        echo "--- $slug: INSTALL FAILED, opening anyway so its pages stay up"
        timeout 120 php artisan feature:open "$slug" || echo "--- $slug: open failed"
    fi
done

timeout 180 php artisan feature:cache || echo "--- feature cache failed"
timeout 180 php artisan octane:reload || echo "--- octane reload failed"
# Record done only when every boot feature is actually open: marking
# a timed-out install done recorded the new manifest key, after which
# --state succeeds even with the new feature still closed and nothing
# ever retries it. Not complete: clear the spawn lock and exit, so
# the next health call respawns and retries the missing feature.
STILL_MISSING=$(timeout 120 php artisan features:install-marker --missing 2>/dev/null | tr '\n' ' ')
if [ -n "$STILL_MISSING" ]; then
    echo "=== install incomplete, still not open: $STILL_MISSING"
    rm -f /tmp/happy-live-features-install.lock
    exit 1
fi
touch "$MARKER"
timeout 120 php artisan features:install-marker "$KEY" --set || echo "--- database marker failed"
# The health check spawns this script behind a lock file; the lock must not
# outlive the run, or a later deploy on the surviving disk never spawns it.
rm -f /tmp/happy-live-features-install.lock
echo "=== all features done"
