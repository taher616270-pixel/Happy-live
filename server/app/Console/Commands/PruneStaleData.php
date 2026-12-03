<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The retention command the Kernel has been scheduling nightly (03:30) to
 * keep the admin_operation_log from bloating — it was once scheduled but never written,
 * so the schedule silently failed every night. Chunked PK-ordered deletes
 * (bounded batches + a pause) so a large table is trimmed without
 * holding long locks.
 *
 * telescope_entries is covered too: an install may run
 * with TELESCOPE_ENABLED=true by accident, and its tags table cascades via the
 * entry-uuid FK, so pruning entries is enough.
 */
class PruneStaleData extends Command
{
    protected $signature = 'data:prune-stale
                            {--chunk=5000 : Rows per delete batch}';

    protected $description = 'Prune high-churn log tables past their retention window (admin_operation_log 90d, telescope_entries 7d)';

    /** table => retention days */
    private const RETENTION = [
        'admin_operation_log' => 90,
        'telescope_entries' => 7,
        // Response snapshots only need to survive the client's own retry
        // window (seconds to minutes); 3 days is a generous buffer for a
        // resumed-from-background app, not a place to keep durable data.
        'idempotency_keys' => 3,
        // One row per user per day (the Overview's active users, platforms and versions): 400 days covers a year and its comparison.
        'user_activity_days' => 400,
    ];

    /** @var array<string, int> table => retention days, the tables a feature asks to have trimmed (retain()) */
    private static array $retained = [];

    /** A feature's own high-churn table, trimmed with the base's: call from its provider (the same table again replaces the days). */
    public static function retain(string $table, int $days): void
    {
        self::$retained[$table] = $days;
    }

    public function handle(): int
    {
        $chunk = max(1, (int) $this->option('chunk'));
        $summary = [];

        foreach (self::RETENTION + self::$retained as $table => $days) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $summary[$table] = $this->pruneTable($table, Carbon::now()->subDays($days), $chunk);
        }

        Log::info('data:prune-stale completed', $summary);
        $this->info('Done: ' . json_encode($summary));

        return self::SUCCESS;
    }

    private function pruneTable(string $table, Carbon $cutoff, int $chunk): int
    {
        $total = 0;

        do {
            // PK-ordered bounded delete: the oldest rows sit at the low end of
            // the PK, so the scan finds each batch immediately even without a
            // created_at index, and the small limit keeps the row-lock window
            // short (same pattern as cleanup:fair-luck-transactions).
            $deleted = DB::table($table)
                ->where('created_at', '<', $cutoff)
                ->orderBy($table === 'telescope_entries' ? 'sequence' : 'id')
                ->limit($chunk)
                ->delete();

            $total += $deleted;

            if ($deleted > 0) {
                $this->info("  {$table}: deleted batch of {$deleted} (total {$total})");
                usleep(200000); // 200ms breather between batches
            }
        } while ($deleted > 0);

        return $total;
    }
}
