<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Sync\AppSync;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Support\Facades\Log;

/**
 * `php artisan migrate`, and on a server that already ran migrations (an update) it ends with the sync of AppSync, so the sidebar, the
 * translations and the other rows that live in code arrive with the new schema and nobody has to remember `db:seed`.
 *
 * It runs also when nothing is pending: the sidebar can change with no migration at all. Not on a first install (the migrations
 * table is empty before it; the install steps run `db:seed`), not inside `migrate:fresh` (same: the tables are gone first), not for a
 * feature's own `migrate --path` (feature:install does its own), not on `--pretend`, `--seed` or `--database`, not under tests, and
 * not when APPGO_SYNC_AFTER_MIGRATE=false. A sync that fails is printed and logged and does not undo the migrations, but the command exits with FAILURE so a deploy gate stops: run `appgo:sync`.
 *
 * In production the sync runs detached behind the web server instead of in
 * front of it: seeders + feature:upgrade --all (panel rows) + translation
 * import over every installed feature outgrew the deploy health window
 * (30s on EthioDeploy) once agencies landed, so the whole deploy failed
 * its health check and the previous version kept serving. Serving first
 * and syncing behind it is the same pattern as the feature installs
 * below; the sync is idempotent and single-flight (flock), and a failure
 * lands in the log (appgo.sync.step_failed) instead of the exit code.
 * APPGO_SYNC_IN_BACKGROUND=false restores the inline deploy gate.
 */
class SyncingMigrateCommand extends MigrateCommand
{
    public function handle()
    {
        // The signed voice rooms folder must match its package before Octane
        // boots, or the registry refuses the module and every rooms route
        // answers 404 in workers that booted too early. The start command
        // runs migrate before the web server, so materialize the shipped
        // binaries (and prune files the package no longer ships) here,
        // before anything reads the module folder.
        if (empty($this->options()['pretend'])) {
            try {
                // In-process, not exec(): on the live host the exec never
                // landed and the folder stayed refused deploy after deploy.
                $result = \App\Support\VoiceRoomsMaterializer::run();
                \App\Support\AgencyMaterializer::run();
                \App\Support\VipMaterializer::run();
                \App\Support\InviteMaterializer::run();
                \App\Support\FamilyMaterializer::run();
                // A materialize that repaired a folder drops the frozen
                // registry; a fresh container may never have had one.
                // Freeze it here, once, in this process: without the
                // frozen file every request and every artisan boot
                // rescans and rehashes every module folder, which on
                // the single Octane worker queues the panel into 502.
                if (! is_file(base_path('bootstrap/cache/features.php'))) {
                    \App\Features\FeatureRegistry::make()->cache();
                }
                if ($result['failed']) {
                    $this->components->warn('voice rooms materialize failed: ' . implode("\n", $result['lines']));
                }
            } catch (\Throwable $e) {
                $this->components->warn('voice rooms materialize failed: ' . $e->getMessage());
            }
        }

        // The rooms repair must run before migrate, not only in the background
        // script after it: a migrate that fails on the stuck rooms migration
        // never reaches the background install, so the repair would never run.
        if (empty($this->options()['pretend'])) {
            try {
                $this->call('rooms:repair-type');
            } catch (\Throwable $e) {
                $this->components->warn('rooms:repair-type failed: ' . $e->getMessage());
            }
        }

        $existing = $this->shouldSync();

        try {
            $exit = $this->migrate();
        } catch (\Throwable $e) {
            // A stuck migration must not also stop the feature installs: the
            // rooms feature install is what repairs/opens voice_rooms, and
            // gating it on migrate success left the rooms pages 404.
            $this->installFeaturesInBackground();
            Log::critical('database.migrate.failed', ['exception' => $e]);
            $this->components->error('Migration failed; Octane will not start. Full exception follows:');
            $this->line($e->__toString());

            return self::FAILURE;
        }

        if ($exit === self::SUCCESS) {
            // Spawn the feature installs even when the sync failed: the sync's
            // panel-rows step is feature:upgrade --all, and when voice_rooms
            // cannot upgrade there (its folder was refused at boot) returning
            // FAILURE here first meant install/open/reload never ran at all
            // and the rooms tab stayed gone deploy after deploy. The script
            // is what repairs that state (dependencies first, then
            // install/upgrade, open, reload), so it must start either way.
            $synced = ! $existing || $this->syncInBackground() || $this->syncRows();
            $this->installFeaturesInBackground();
            if (! $synced) {
                return self::FAILURE;
            }
        }

        return $exit;
    }

    /**
     * The deploy start command runs `migrate` and then starts the web
     * server, and its health check gives that whole sequence seconds.
     * Installing every feature with its own command (remove, install, open)
     * takes far longer, so it is spawned detached here, after the
     * migrations: the server starts on time and the features finish
     * installing behind it, once per deploy (the script keeps a marker).
     * Production only, and FEATURES_INSTALL_ON_BOOT=false turns it off.
     */
    private function installFeaturesInBackground(): void
    {
        if (! app()->environment('production')
            || filter_var(env('FEATURES_INSTALL_ON_BOOT', true), FILTER_VALIDATE_BOOLEAN) === false
            || ! empty($this->options()['path'])) {
            return;
        }
        // Database state already proves the install: do not even spawn
        // the script. Its --state check is a full artisan boot beside
        // the single Octane worker at every wake, for a no-op answer
        // this process can read itself.
        if (FeaturesInstallMarkerCommand::installedState()) {
            $this->components->info('Features already installed (database state); install script not spawned.');

            return;
        }
        $script = base_path('deploy/install-all-features.sh');
        if (! is_file($script)) {
            return;
        }
        // storage/ is not writable on this host; log to /tmp like the sync.
        $log = sys_get_temp_dir() . '/happy-live-features-install.log';
        $command = 'nohup sh ' . escapeshellarg($script) . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
        exec($command);
        $this->components->info('Feature installs started in the background (deploy/install-all-features.sh).');
    }

    /**
     * Spawn `appgo:sync` detached (production only) so the deploy health
     * check sees the web server inside its window; the panel rows and
     * translations finish behind it. Single-flight via flock on /tmp
     * (storage is not writable by the web user on this host, and a second
     * migrate from the background install script must not run a second
     * sync over the first). Workers reload after it so they re-read the
     * registry/panel rows it planted. Returns false when it did not spawn
     * (not production, turned off, no exec), and the caller then syncs
     * inline exactly as before.
     */
    protected function syncInBackground(): bool
    {
        if (! app()->environment('production')
            || filter_var(env('APPGO_SYNC_IN_BACKGROUND', true), FILTER_VALIDATE_BOOLEAN) === false
            || ! function_exists('exec')) {
            return false;
        }
        // Nothing to sync: answer here instead of spawning an artisan
        // boot beside the single Octane worker just to skip. The flag
        // tells the supervisor its own sync run is likewise a no-op.
        if (AppSyncCommand::isCurrent()) {
            @touch('/tmp/happy-live-sync-current');
            $this->components->info('Sync already current (fingerprint); background sync not spawned.');

            return true;
        }
        @unlink('/tmp/happy-live-sync-current');
        $php = PHP_BINARY !== '' ? PHP_BINARY : 'php';
        // Reload only when the sync actually ran (it skips by fingerprint
        // when nothing changed): a reload of the single Octane worker is
        // a 502 window for the panel, so a no-op boot must not cause one.
        $inner = 'rm -f /tmp/happy-live-sync-ran; '
            . escapeshellarg($php) . ' artisan appgo:sync; '
            . 'if [ -f /tmp/happy-live-sync-ran ]; then ' . escapeshellarg($php) . ' artisan octane:reload; fi';
        // Same flock the feature install takes: sync and install running
        // side by side starved Octane on the small container (panel 502).
        // flock -n here: if the install already holds it, this sync is
        // skipped and the serialized supervisor sync still runs.
        $command = 'cd ' . escapeshellarg(base_path())
            . ' && nohup flock -n /tmp/happy-live-heavy-boot.lock nice -n 10 sh -c ' . escapeshellarg($inner)
            . ' >> /tmp/happy-live-appgo-sync.log 2>&1 &';
        exec($command);
        $this->components->info('Sync started in the background (appgo:sync); the web server starts first.');

        return true;
    }

    protected function shouldSync(): bool
    {
        return self::syncApplies($this->options(), underTests: app()->runningUnitTests()) && AppSync::isExistingInstall();
    }

    protected function migrate(): int
    {
        return (int) parent::handle();
    }

    /** @return array{ok:bool,failed:array<int,string>,warnings:array<int,string>,reasons?:array<int,string>,skipped?:array<int,string>} */
    protected function runSync(callable $say): array
    {
        return (new AppSync())->run($say);
    }

    /** @param array<string, mixed> $options the options of the migrate command */
    public static function syncApplies(array $options, bool $underTests): bool
    {
        if ($underTests || filter_var(env('APPGO_SYNC_AFTER_MIGRATE', true), FILTER_VALIDATE_BOOLEAN) === false) {
            return false;
        }

        return empty($options['pretend']) && empty($options['seed']) && empty($options['path']) && empty($options['database']);
    }

    /** @return bool false when the sync failed (the migrations stay applied) */
    private function syncRows(): bool
    {
        $this->components->info('Migrations done on an existing install: syncing the rows that live in code (appgo:sync).');
        try {
            $result = $this->runSync(fn (string $line) => $this->line($line));
        } catch (\Throwable $e) {
            Log::critical('appgo.sync.after_migrate_failed', ['exception' => $e]);
            $this->components->error('The sync after migrate failed; Octane will not start. Full exception follows:');
            $this->line($e->__toString());
            $this->components->error('The migrations ARE applied; inspect the sync failure before retrying.');

            return false;
        }
        foreach ($result['warnings'] as $warning) {
            $this->components->warn($warning);
        }
        foreach ($result['skipped'] ?? [] as $skipped) {
            $this->warn($skipped);
        }
        if (! $result['ok']) {
            $this->components->error('The sync after migrate failed at: ' . implode(', ', $result['failed']) . '. The migrations ARE applied; run `php artisan appgo:sync` and read its output.');

            return false;
        }

        return true;
    }
}
