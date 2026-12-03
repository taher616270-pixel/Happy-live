<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two reward tables let the same claim be paid twice.
 *
 * Both are written the same way: read a row, decide it is absent, insert. No
 * transaction, no lock. Two requests that arrive together both read "absent",
 * both pass, and both pay. Nothing in the schema stopped the second insert -
 * only PRIMARY existed on either table.
 *
 *   daily_gift_counts   one streak row per user. getUserDailyGiftData() reads it
 *                       with where('user_id')->first(), so a second row is not a
 *                       second streak - it is a row the code cannot see, while
 *                       the claim it recorded was still paid.
 *   host_level_winners  one claim per (user, level). pickHostLevel() checks this
 *                       exact pair before paying.
 *
 * winner_rankings is deliberately NOT constrained here. Its natural key includes
 * the period a ranking was won in, and the table carries no period column - only
 * created_at. A UNIQUE on (winner_id, reward_id, type) would block a legitimate
 * second win in a later week. That one needs the period modelled first.
 *
 * REFUSES rather than deletes. A duplicate here means a user was paid twice, and
 * which row to keep is a decision about someone's money - not something a
 * migration should make silently at 3am on a client's server.
 */
/**
 * The part of the base migration 2026_09_07_120000_stop_reward_tables_paying_the_same_claim_twice.php that is this feature's: its tables only, the same code and the same guards
 * (a table, a column or an index that is not there is skipped, so a server that already ran the original is left as it is).
 */
return new class extends Migration
{
    private const TARGETS = [
        'daily_gift_counts' => ['index' => 'uq_daily_gift_counts_user', 'columns' => ['user_id']],
    ];

    public function up(): void
    {
        foreach (self::TARGETS as $table => $spec) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($spec['columns'] as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue 2;
                }
            }

            if ($this->indexExists($table, $spec['index'])) {
                continue;
            }

            $duplicates = DB::table($table)
                ->select($spec['columns'])
                ->groupBy($spec['columns'])
                ->havingRaw('COUNT(*) > 1')
                ->get();

            if ($duplicates->isNotEmpty()) {
                throw new RuntimeException(sprintf(
                    "%s already holds %d duplicated %s. Each one is a reward that was paid twice.\n"
                    . "Deciding which row survives is a decision about a user's balance, so this "
                    . "migration will not make it. Review them, keep one of each, then run again:\n"
                    . "  SELECT %s, COUNT(*) FROM %s GROUP BY %s HAVING COUNT(*) > 1;",
                    $table,
                    $duplicates->count(),
                    implode('+', $spec['columns']),
                    implode(', ', $spec['columns']),
                    $table,
                    implode(', ', $spec['columns'])
                ));
            }

            Schema::table($table, function (Blueprint $t) use ($spec) {
                $t->unique($spec['columns'], $spec['index']);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TARGETS as $table => $spec) {
            if (Schema::hasTable($table) && $this->indexExists($table, $spec['index'])) {
                Schema::table($table, function (Blueprint $t) use ($spec) {
                    $t->dropUnique($spec['index']);
                });
            }
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }
};
