<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Say something before the disk fills, and before an error storm goes unseen.
 *
 * Two things can go unnoticed on a live server until someone happens to look:
 *
 *  - the disk fills with old rollback images, dead layers, build cache and an
 *    uncapped system journal, accumulating for weeks in silence.
 *  - Redis drops its connection and the application logs that over and over
 *    all day, while nobody knows it is happening.
 *
 * The second is the one that matters. Space is recoverable. An error firing a
 * hundred thousand times a day, with nothing saying so, is how a real outage
 * stays invisible.
 *
 * Deliberately a report, not a repair: it never deletes. Deciding what to
 * remove from an installed server is not something a scheduled job should do on its
 * own - the deploy's own housekeeping step does that, where a human is present.
 */
class WatchDiskAndLogs extends Command
{
    protected $signature = 'appgo:watch-disk
        {--disk=70 : warn at or above this disk percentage}
        {--errors=500 : warn at or above this many errors in today\'s log}
        {--quiet-ok : print nothing when everything is fine}';

    protected $description = 'Report disk usage, today\'s error count; warn past a threshold. Never deletes.';

    public function handle(): int
    {
        $problems = [];

        // ── disk ──────────────────────────────────────────────────────────
        $root = '/';
        $total = @disk_total_space($root);
        $free = @disk_free_space($root);

        if ($total && $free) {
            $usedPct = (int) round(($total - $free) / $total * 100);
            $freeGb = round($free / 1024 / 1024 / 1024, 1);
            $limit = (int) $this->option('disk');

            $line = sprintf('Disk %d%% used - %s GB free', $usedPct, $freeGb);

            if ($usedPct >= $limit) {
                $problems[] = $line . sprintf(' (limit %d%%)', $limit);
                $this->warn('⚠️  ' . $line);
            } elseif (!$this->option('quiet-ok')) {
                $this->info('✓ ' . $line);
            }
        } else {
            $this->warn('Cannot read the disk space');
        }

        // ── today's errors ────────────────────────────────────────────────
        // Counted from the file rather than a metrics store: the log is what
        // actually grew, and it is the thing a reader will open next.
        $log = storage_path('logs/laravel-' . now()->format('Y-m-d') . '.log');
        $errors = 0;
        $worst = null;

        if (is_readable($log)) {
            $counts = [];
            $fh = fopen($log, 'r');

            while (($row = fgets($fh)) !== false) {
                if (!str_contains($row, '.ERROR:') && !str_contains($row, '.CRITICAL:')) {
                    continue;
                }
                $errors++;

                // Group by the message head so a storm shows as one line with a
                // count, which is the shape that makes a cause obvious.
                if (preg_match('/\.(?:ERROR|CRITICAL): (.{0,80})/', $row, $m)) {
                    $key = trim($m[1]);
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            }
            fclose($fh);

            if ($counts !== []) {
                arsort($counts);
                $worst = array_key_first($counts);
            }

            $limit = (int) $this->option('errors');

            if ($errors >= $limit) {
                $problems[] = sprintf('%d errors today, most frequent: %s (%d times)',
                    $errors, $worst, $counts[$worst]);
                $this->warn(sprintf('⚠️  %d errors today (limit %d)', $errors, $limit));
                $this->line('    most frequent: ' . $worst . sprintf('  ×%d', $counts[$worst]));
            } elseif (!$this->option('quiet-ok')) {
                $this->info(sprintf('✓ %d errors today', $errors));
            }
        } elseif (!$this->option('quiet-ok')) {
            $this->info('✓ no log for today');
        }

        // ── log directory size ────────────────────────────────────────────
        $logDir = storage_path('logs');
        $bytes = 0;

        foreach (glob($logDir . '/*.log') ?: [] as $f) {
            $bytes += (int) @filesize($f);
        }

        $mb = round($bytes / 1024 / 1024, 1);

        if ($mb >= 500) {
            $problems[] = sprintf('log folder %s MB', $mb);
            $this->warn(sprintf('⚠️  log folder %s MB', $mb));
        } elseif (!$this->option('quiet-ok')) {
            $this->info(sprintf('✓ log folder %s MB', $mb));
        }

        // ── the version constraints of requires that the features on disk do not meet (report only until the switch is on: then the feature is out) ──
        // (a test binds the registry of its own fixture folder)
        $registry = app()->bound(\App\Features\FeatureRegistry::class) ? app(\App\Features\FeatureRegistry::class) : \App\Features\FeatureRegistry::make();
        foreach ($registry->warnings() as $slug => $sentences) {
            foreach ($sentences as $sentence) {
                if (str_ends_with($sentence, \App\Features\RequiresVersions::KNOWN_NOTE)) {
                    // the known list (fixed by each owner): said every run, never the one error line the command logs
                    $this->line('ℹ️  ' . $sentence);

                    continue;
                }
                $problems[] = $sentence;
                $this->warn('⚠️  ' . $sentence);
            }
        }

        // ── the checks the installed features added (WatchChecks) ──────────
        foreach (\App\Support\WatchChecks::run() as $row) {
            if ($row['problem']) {
                $problems[] = $row['line'];
                $this->warn('⚠️  ' . $row['line']);
            } elseif (! $this->option('quiet-ok')) {
                $this->info('✓ ' . $row['line']);
            }
        }

        if ($problems === []) {
            return self::SUCCESS;
        }

        // One line carrying every problem, so whatever reads the log next - a
        // person or an alert - sees the whole picture in one place.
        //
        // ERROR, not WARNING, and that is not severity inflation: a deployment
        // may run LOG_LEVEL=error, which drops every level below it. A warning here
        // would be written to nothing - the report about silence, silenced.
        Log::error('appgo:watch-disk: ' . implode(' · ', $problems));

        return self::FAILURE;
    }
}
