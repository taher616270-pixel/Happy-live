<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Sync\AppSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The one command that brings the rows and texts that live in code into the database of a server that was updated. `php artisan
 * migrate` runs it by itself on an existing install; run it by hand after restoring a database, or when the migrate ran elsewhere.
 */
class AppSyncCommand extends Command
{
    protected $signature = 'appgo:sync {--force : retire translation keys that left the code even when that is more than a fifth of the active ones}';

    protected $description = 'After an update: bring the sidebar, permissions, defaults, feature rows and translation keys up to date (idempotent; keeps what an admin changed)';

    public function handle(): int
    {
        // This runs at every boot (twice: the migrate spawn and the
        // supervisor), and a full sync -- seeders, feature:upgrade --all,
        // every translation file -- beside the single Octane worker on
        // the small free container is what starved the panel into 502.
        // The sync only brings rows and texts that live in code into the
        // database, so when none of those inputs changed since the last
        // successful sync there is nothing to bring: skip by fingerprint.
        // --force always runs. The flag file tells the boot script a
        // real sync happened, so it reloads Octane only then.
        $fingerprint = $this->option('force') ? null : self::fingerprint();
        if ($fingerprint !== null && self::recordedFingerprint() === $fingerprint) {
            $this->info('Sync skipped: code rows and texts unchanged since the last sync.');

            return self::SUCCESS;
        }
        $result = $this->runSync(fn (string $line) => $this->line($line), (bool) $this->option('force'));
        if ($result['ok']) {
            @touch(sys_get_temp_dir() . '/happy-live-sync-ran');
            self::recordFingerprint($fingerprint ?? self::fingerprint());
        }
        foreach ($result['warnings'] as $warning) {
            $this->warn($warning);
        }
        foreach ($result['skipped'] as $skipped) {
            $this->warn($skipped);
        }
        if (! $result['ok']) {
            $this->error('Failed: ' . implode(', ', $result['failed']));

            return self::FAILURE;
        }
        $this->info('Synced.');

        return self::SUCCESS;
    }

    /** Hash of everything the sync reads: seeders, language files, feature manifests and their seeders/lang, panel menu code. */
    public static function fingerprint(): ?string
    {
        if (filter_var(env('APPGO_SYNC_FINGERPRINT', true), FILTER_VALIDATE_BOOLEAN) === false) {
            return null;
        }
        $patterns = [
            'database/seeders/*.php',
            'resources/lang/*.json',
            'resources/lang/*/*.php',
            'resources/lang/*/*/*.php',
            'Modules/*/feature.json',
            'Modules/*/Database/Seeders/*.php',
            'Modules/*/Resources/lang/*.json',
            'Modules/*/Resources/lang/*/*.php',
            'Modules/*/Resources/lang/*/*/*.php',
            'app/Admin/*.php', 'app/Admin/*/*.php', 'app/Admin/*/*/*.php',
            'deploy/admin-menu.manifest',
        ];
        $hash = hash_init('sha256');
        foreach ($patterns as $pattern) {
            $files = glob(base_path($pattern)) ?: [];
            sort($files);
            foreach ($files as $file) {
                hash_update($hash, str_replace(base_path() . '/', '', $file) . "\0" . (string) @hash_file('sha256', $file) . "\0");
            }
        }

        return substr(hash_final($hash), 0, 32);
    }

    /** True when a sync would skip: inputs unchanged since the last successful sync. Lets boot callers avoid spawning an artisan boot just to learn that. */
    public static function isCurrent(): bool
    {
        $fingerprint = self::fingerprint();

        return $fingerprint !== null && self::recordedFingerprint() === $fingerprint;
    }

    private static function recordedFingerprint(): ?string
    {
        try {
            return Schema::hasTable('settings')
                ? DB::table('settings')->where('key', 'appgo_sync_fingerprint')->value('value')
                : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function recordFingerprint(?string $fingerprint): void
    {
        if ($fingerprint === null) {
            return;
        }
        try {
            if (Schema::hasTable('settings')) {
                DB::table('settings')->updateOrInsert(
                    ['key' => 'appgo_sync_fingerprint'],
                    ['value' => $fingerprint, 'updated_at' => now(), 'created_at' => now()],
                );
            }
        } catch (\Throwable) {
            // A lost fingerprint only means the next boot syncs again.
        }
    }

    /** @return array{ok:bool,failed:list<string>,warnings:list<string>,reasons:list<string>,skipped:list<string>} */
    protected function runSync(callable $say, bool $force): array
    {
        return (new AppSync())->run($say, $force);
    }
}
