<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * MONEY STAGE — fractional USD balances: DOUBLE -> DECIMAL(20,4)
 *
 * agencies.old_usd / target_token_usd / target_usd  ->  DECIMAL(20,4)
 * users.old_usd / target_token_usd / target_usd     ->  DECIMAL(20,4)
 * users.gold / flowers_value                         ->  DECIMAL(20,4)
 * user_sallaries.pending_dollar                       ->  DECIMAL(20,4)
 *
 * Why DECIMAL(20,4), and why these columns specifically
 * -------------------------------------------------------
 * UserSettingController.php's own FRACTIONAL_BALANCES constant (and the
 * identical one in ReportUserController.php) names exactly these columns as
 * the ones "credited with fractional amounts by the exchange and gift
 * paths" - unlike `di`/`coins`/`room_coins`, which are whole units. Scale 4
 * per the #167 reference decision: rounding real money to 2dp changes it
 * (0.025 -> 0.03 on one client, 0.0022222222222222 -> 0.00 on another, both measured
 * on live clients).
 *
 * agencies.* mirror users.* one-for-one (an agency is billed the same way a
 * user is). user_sallaries.pending_dollar is the earnings-engine's own
 * pending-USD column, same domain by name and by the sibling column
 * target_diamonds already being an integer amount.
 *
 * NOT included: charges.usd, charge_values.usd, coin_logs.paid_usd,
 * return_charges.usd - a different column family with a much deeper scale
 * requirement, converted separately in
 * 2026_09_29_090000_convert_charges_usd_family_double_columns_to_decimal.php.
 * See docs/DOUBLE-COLUMNS.md.
 *
 * RESOLVED (2026-09-29): owner decision on #5 is "no rounding of any
 * historical value, ever" - convert to DECIMAL with enough scale to hold
 * every existing value exactly. Read-only measurement on the demo and four
 * clients (one skipped, handed over) on 2026-09-29 found the maximum
 * scale actually needed for agencies, users and user_sallaries.pending_dollar
 * across all five clients is 2 (see docs/DOUBLE-COLUMNS.md) - scale 4 here
 * is a safe margin above the measured requirement, not merely an assumption
 * carried over from #167. MEDIUM-2 (this scale not being separately
 * confirmed) is closed.
 *
 * Safety, on top of the stage-2 contract already in this codebase
 * (2026_09_14_120000..120500), hardened after adversarial review (2026-09-28):
 *   1. Pre-check that aborts on any value DECIMAL(20,4) would move. NOTE:
 *      binary-float representation noise (e.g. -2.8e-14 on a value that was
 *      "really" a whole number) trips the same check as a genuine fraction,
 *      and this migration deliberately does not try to tell the two apart
 *      and round it away - a human reads the flagged rows and decides.
 *   2. The AFTER snapshot is bounded to `id <= :before_max_id` captured
 *      BEFORE the ALTER, on both row-count and checksum - comparing against
 *      the live table's current state produces a false "row count changed" /
 *      "checksum mismatch" from ordinary concurrent inserts landing between
 *      the two SELECTs (HIGH-2 in review), on a migration that already
 *      committed successfully. No maintenance window needed - the measured
 *      row counts on every client keep the ALTER itself to seconds; see
 *      docs/DOUBLE-COLUMNS.md.
 *   3. Each ALTER runs under a bounded `lock_wait_timeout` (5s, save/restore),
 *      the same pattern as
 *      2026_09_17_230000_unique_open_salary_row_and_core_wallet_name.php.
 *   4. A down() that restores DOUBLE.
 *
 * HIGH-4 (2026-09-29, found deploying to demo): this migration used to change
 * the column through Schema::table(...)->change(), which makes Laravel ask
 * Doctrine DBAL to introspect the table first. demo's `users` carries a
 * FUNCTIONAL index (`idx_users_phone_last10` on `right(phone,10)`) -
 * information_schema reports its COLUMN_NAME as NULL, which DBAL's index
 * parser cannot handle at all, and it threw
 * `Index::_addColumn(): Argument #1 ($column) must be of type string, null
 * given` before a single column changed. Local MariaDB has no functional
 * indexes, which is why this passed every test. Replaced with a raw
 * `ALTER TABLE ... MODIFY COLUMN` that never touches DBAL or looks at any
 * index at all - only the column's own current nullability/default/comment,
 * read fresh from information_schema.COLUMNS (not hardcoded, since assuming
 * one client's current values for another is the same class of mistake as
 * assuming no client has a functional index).
 */
return new class extends Migration
{
    private const SCALE = 4;
    private const LOCK_WAIT_SECONDS = 5;

    /** table => [column, ...] */
    private const TABLES = [
        'agencies' => ['old_usd', 'target_token_usd', 'target_usd'],
        'users' => ['old_usd', 'target_token_usd', 'target_usd', 'gold', 'flowers_value'],
        'user_sallaries' => ['pending_dollar'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $columns) {
            $this->convertTable($table, $columns);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => $columns) {
            $this->revertTable($table, $columns);
        }
    }

    private function convertTable(string $table, array $columns): void
    {
        $present = $this->presentColumns($table, $columns);
        if ($present === []) {
            return;
        }

        $before = $this->snapshot($table, $present, null);
        $maxId  = (int) $before['max_id'];
        Log::info('money-stage decimal conversion: pre-conversion snapshot', ['table' => $table] + $before);

        foreach ($present as $column) {
            $this->info(sprintf(
                '🔍 %s.%s: rows=%d, non_null=%d, would_change=%d, sum=%s',
                $table,
                $column,
                $before['rows'],
                $before[$column . '_non_null'],
                $before[$column . '_would_change'],
                $before[$column . '_sum']
            ));

            if ((int) $before[$column . '_would_change'] > 0) {
                throw new \RuntimeException(sprintf(
                    '%s.%s holds %d row(s) that DECIMAL(20,%d) would silently move (real fraction or '
                    . 'binary-float noise - both need a human, not this migration, to decide). Aborting.',
                    $table,
                    $column,
                    $before[$column . '_would_change'],
                    self::SCALE
                ));
            }
        }

        $this->withBoundedLockWait(function () use ($table, $present) {
            foreach ($present as $column) {
                $this->modifyColumn($table, $column, sprintf('DECIMAL(20,%d)', self::SCALE));
            }
        });

        $after = $this->snapshot($table, $present, $maxId);

        if ((int) $after['rows'] !== (int) $before['rows']) {
            throw new \RuntimeException(sprintf(
                '%s: row count among id<=%d changed during conversion (%d -> %d).',
                $table,
                $maxId,
                $before['rows'],
                $after['rows']
            ));
        }

        foreach ($present as $column) {
            if (0 !== bccomp((string) $after[$column . '_sum'], (string) $before[$column . '_sum'], 6)) {
                Log::error('money-stage decimal conversion: checksum mismatch', [
                    'column'   => $table . '.' . $column,
                    'expected' => $before[$column . '_sum'],
                    'actual'   => $after[$column . '_sum'],
                ]);

                throw new \RuntimeException(sprintf(
                    '%s.%s checksum mismatch after conversion (id<=%d): expected %s, got %s.',
                    $table,
                    $column,
                    $maxId,
                    $before[$column . '_sum'],
                    $after[$column . '_sum']
                ));
            }
        }

        $this->info(sprintf('✅ %s: %d column(s) converted to DECIMAL(20,%d); checksums verified on id<=%d.', $table, count($present), self::SCALE, $maxId));
    }

    private function revertTable(string $table, array $columns): void
    {
        $present = $this->presentColumns($table, $columns);
        if ($present === []) {
            return;
        }

        $this->withBoundedLockWait(function () use ($table, $present) {
            foreach ($present as $column) {
                $this->modifyColumn($table, $column, 'DOUBLE');
            }
        });

        $this->warn(sprintf('⚠️  %s reverted to DOUBLE; floating-point drift risk returns.', $table));
    }

    private function withBoundedLockWait(callable $alter): void
    {
        $previous = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS v')->v;
        DB::statement('SET SESSION lock_wait_timeout = ' . self::LOCK_WAIT_SECONDS);

        try {
            $alter();
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = ' . $previous);
        }
    }

    /** @return string[] */
    private function presentColumns(string $table, array $columns): array
    {
        if (! Schema::hasTable($table)) {
            return [];
        }

        return array_values(array_filter(
            $columns,
            fn (string $column) => Schema::hasColumn($table, $column)
        ));
    }

    /**
     * @param  int|null  $idCeiling  null on the BEFORE snapshot (captures its own
     *                               MAX(id) to freeze the row set); the same value
     *                               passed back in on the AFTER snapshot so both
     *                               reads compare the identical set of rows
     *                               regardless of concurrent inserts (HIGH-2).
     */
    private function snapshot(string $table, array $presentColumns, ?int $idCeiling): array
    {
        $where = $idCeiling === null ? '1=1' : ('id <= ' . $idCeiling);
        $selects = ['COUNT(*) AS `rows`', 'COALESCE(MAX(id), 0) AS `max_id`'];

        foreach ($presentColumns as $column) {
            $q = '`' . $column . '`';
            $selects[] = "COUNT({$q}) AS `{$column}_non_null`";
            $selects[] = "COUNT(CASE WHEN CAST(CAST({$q} AS DECIMAL(20," . self::SCALE . ")) AS DOUBLE) <> {$q} THEN 1 END) AS `{$column}_would_change`";
            $selects[] = "CAST(COALESCE(SUM(CAST({$q} AS DECIMAL(40,6))), 0) AS CHAR) AS `{$column}_sum`";
        }

        return (array) DB::selectOne('SELECT ' . implode(', ', $selects) . ' FROM `' . $table . '` WHERE ' . $where);
    }

    /**
     * Raw MODIFY COLUMN, never Schema::table(...)->change() - Laravel's
     * ->change() asks Doctrine DBAL to introspect the whole table first,
     * including every index, and DBAL cannot parse a functional index
     * (information_schema reports its COLUMN_NAME as NULL). Reads the
     * column's own current nullability/default/comment fresh from
     * information_schema.COLUMNS - never hardcoded, since one client's
     * current shape is not a safe assumption for another's.
     */
    private function modifyColumn(string $table, string $column, string $typeSql): void
    {
        $info = DB::selectOne(
            'SELECT IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        $nullable = $info->IS_NULLABLE === 'YES';
        $sql = sprintf('ALTER TABLE `%s` MODIFY COLUMN `%s` %s %s', $table, $column, $typeSql, $nullable ? 'NULL' : 'NOT NULL');

        if ($info->COLUMN_DEFAULT !== null) {
            $sql .= ' DEFAULT ' . $info->COLUMN_DEFAULT;
        } elseif ($nullable) {
            $sql .= ' DEFAULT NULL';
        }

        if ($info->COLUMN_COMMENT !== null && $info->COLUMN_COMMENT !== '') {
            $sql .= " COMMENT '" . str_replace(['\\', "'"], ['\\\\', "\\'"], $info->COLUMN_COMMENT) . "'";
        }

        DB::statement($sql);
    }

    private function info(string $message): void
    {
        if (app()->runningInConsole()) {
            echo $message . PHP_EOL;
        }
        Log::info($message);
    }

    private function warn(string $message): void
    {
        if (app()->runningInConsole()) {
            echo $message . PHP_EOL;
        }
        Log::warning($message);
    }
};
