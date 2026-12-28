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
 * Exit code is the answer: 0 when the recorded key matches, 1 when not.
 * --set records the key after a finished install.
 */
class FeaturesInstallMarkerCommand extends Command
{
    protected $signature = 'features:install-marker {key} {--set : record this key as installed}';

    protected $description = 'Check or record the boot feature-install marker in the database';

    public const SETTING_KEY = 'features_installed_key';

    public function handle(): int
    {
        $key = (string) $this->argument('key');
        try {
            if (! Schema::hasTable('settings')) {
                return self::FAILURE;
            }
            if ($this->option('set')) {
                DB::table('settings')->updateOrInsert(
                    ['key' => self::SETTING_KEY],
                    ['value' => $key, 'updated_at' => now(), 'created_at' => now()],
                );
                $this->info('features install marker recorded');

                return self::SUCCESS;
            }
            $recorded = DB::table('settings')->where('key', self::SETTING_KEY)->value('value');

            return $recorded === $key ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable $e) {
            $this->warn('features install marker unavailable: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
