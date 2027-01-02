<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The boot feature install's done-marker, kept in the database.
 *
 * It used to live only as a file in /tmp (storage/ is not writable by the
 * web user on this host), and /tmp is wiped whenever the container is
 * recreated: every deploy and every wake from sleep re-ran the full
 * install of every feature behind the web server, and on the small free
 * container that starved Octane until the panel answered 502. The
 * settings table survives all of that, so a boot whose install key is
 * already recorded here skips the heavy work entirely.
 *
 * The key the script passes hashes the script itself, so any edit to the
 * boot script changed the key and the next deploy reinstalled all twenty
 * features again (~20 minutes of artisan boots beside the single Octane
 * worker, panel 502 through it). --state keys on what actually decides
 * whether an install is needed: the feature manifests on disk
 * (Modules/*\/feature.json) and every boot feature already open in
 * app_features. Same manifests + all open = nothing to install, whatever
 * the script's own bytes are. A package update changes its manifest, the
 * recorded key stops matching, and the install runs again.
 *
 * Exit code is the answer: 0 when installed, 1 when not.
 * --set records the keys after a finished install.
 */
class FeaturesInstallMarkerCommand extends Command
{
    protected $signature = 'features:install-marker {key?} {--set : record this key as installed} {--state : succeed when the manifests match the recorded install and every boot feature is open} {--missing : print the boot slugs that are not open yet, one per line}';

    protected $description = 'Check or record the boot feature-install marker in the database';

    public const SETTING_KEY = 'features_installed_key';

    public const MANIFEST_KEY = 'features_installed_manifest_key';

    /** Every slug deploy/install-all-features.sh installs and opens. */
    public const BOOT_SLUGS = [
        'animated_media', 'profile', 'wallet', 'voice_rooms',
        'agencies', 'targets', 'events', 'advanced_login', 'banners_splash', 'chat',
        'daily_prize', 'emoji', 'games_utd', 'gifts', 'levels', 'mall',
        'moments', 'music', 'payment_gateways', 'ranking', 'rewards',
        'account_switch', 'themes', 'word_filter', 'vip', 'invite_code', 'families',
    ];

    public static function manifestKey(): string
    {
        $hash = hash_init('sha256');
        $files = glob(base_path('Modules/*/feature.json')) ?: [];
        sort($files);
        foreach ($files as $file) {
            hash_update($hash, basename(dirname($file)) . "\0" . (string) @file_get_contents($file) . "\0");
        }

        return substr(hash_final($hash), 0, 32);
    }

    /** True when every boot feature already has an open app_features row. */
    public static function allBootFeaturesOpen(): bool
    {
        try {
            if (! Schema::hasTable('app_features')) {
                return false;
            }
            $open = DB::table('app_features')
                ->whereIn('slug', self::BOOT_SLUGS)
                ->where('status', 1)
                ->pluck('slug')
                ->all();

            return array_diff(self::BOOT_SLUGS, $open) === [];
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * The --state answer for in-process boot callers, so migrate can skip
     * spawning the install script (an artisan boot beside the single
     * Octane worker) when the database already proves the install.
     * Records the manifest key on the legacy all-open state, like --state.
     */
    public static function installedState(): bool
    {
        try {
            if (! Schema::hasTable('settings')) {
                return false;
            }
            $recorded = DB::table('settings')->where('key', self::MANIFEST_KEY)->value('value');
            if ($recorded !== null) {
                return $recorded === self::manifestKey();
            }
            if (! self::allBootFeaturesOpen()) {
                return false;
            }
            DB::table('settings')->updateOrInsert(
                ['key' => self::MANIFEST_KEY],
                ['value' => self::manifestKey(), 'updated_at' => now(), 'created_at' => now()],
            );

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function handle(): int
    {
        $key = (string) $this->argument('key');
        try {
            if (! Schema::hasTable('settings')) {
                return self::FAILURE;
            }
            if ($this->option('set')) {
                foreach ([self::SETTING_KEY => $key, self::MANIFEST_KEY => self::manifestKey()] as $name => $value) {
                    if ($value === '') {
                        continue;
                    }
                    DB::table('settings')->updateOrInsert(
                        ['key' => $name],
                        ['value' => $value, 'updated_at' => now(), 'created_at' => now()],
                    );
                }
                $this->info('features install marker recorded');

                return self::SUCCESS;
            }
            if ($this->option('missing')) {
                // Adding one new feature changed the manifest key, so
                // --state failed and the boot script reinstalled all
                // twenty features: over 30 minutes on the free
                // container, past the health lock's stale window, so
                // copies queued behind each other and the new feature
                // (last in the list) never landed. The script asks
                // here which boot slugs are not open yet and installs
                // only those; an empty answer (a package update of an
                // already-open feature) keeps the full install.
                $open = Schema::hasTable('app_features')
                    ? DB::table('app_features')
                        ->whereIn('slug', self::BOOT_SLUGS)
                        ->where('status', 1)
                        ->pluck('slug')
                        ->all()
                    : [];
                foreach (array_diff(self::BOOT_SLUGS, $open) as $slug) {
                    $this->line($slug);
                }

                return self::SUCCESS;
            }
            if ($this->option('state')) {
                $recorded = DB::table('settings')->where('key', self::MANIFEST_KEY)->value('value');
                if ($recorded !== null) {
                    // Same manifests as the recorded install: nothing to
                    // install, even if an admin later closed a feature --
                    // a boot must not reopen what the panel closed.
                    return $recorded === self::manifestKey() ? self::SUCCESS : self::FAILURE;
                }
                if (! self::allBootFeaturesOpen()) {
                    return self::FAILURE;
                }
                // Legacy state from before the manifest key existed:
                // every boot feature is open, so the install this
                // marker guards has already happened. Record the
                // manifest key so a later package update is seen.
                DB::table('settings')->updateOrInsert(
                    ['key' => self::MANIFEST_KEY],
                    ['value' => self::manifestKey(), 'updated_at' => now(), 'created_at' => now()],
                );

                return self::SUCCESS;
            }
            $recorded = DB::table('settings')->where('key', self::SETTING_KEY)->value('value');

            return $key !== '' && $recorded === $key ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable $e) {
            $this->warn('features install marker unavailable: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
