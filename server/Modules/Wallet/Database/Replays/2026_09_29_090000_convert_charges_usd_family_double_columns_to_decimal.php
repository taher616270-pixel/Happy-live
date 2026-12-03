<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * MONEY STAGE — the charges.usd family: DOUBLE -> DECIMAL(30,14)
 *
 * charges.usd            ->  DECIMAL(30,14)
 * charge_values.usd      ->  DECIMAL(30,14)
 * coin_logs.paid_usd     ->  DECIMAL(30,14)
 * return_charges.usd     ->  DECIMAL(30,14)
 *
 * Owner decision on #5 (2026-09-29): "do the right thing" - NO rounding of
 * any historical money value, ever. Convert to DECIMAL with enough scale to
 * hold every existing value exactly; the pre-check still aborts if any value
 * would move. This replaces the earlier #167 assumption that scale 4 would
 * cover charges.usd - it does not.
 *
 * Measurement (read-only, MAX_EXECUTION_TIME=10000, 2026-09-29) on a reference install and four
 * production databases (one skipped, handed over). For each: the minimum scale s such that
 * `CAST(CAST(col AS DECIMAL(30,s)) AS DOUBLE) = col` for every row
 * (id<=max_id at measurement time), and the max integer-digit count.
 *
 * Result: the worst case needed scale 14 (one client); the others needed scale 3 or
 * less; the widest value had 11 integer digits.
 *
 * That client is the reason for scale 14: most of its charges.usd rows are
 * repeating-fraction values (e.g. `5.3333333333333`, `10.666666666667`,
 * `26.666666666667` - divisions like 16/3 stored as DOUBLE). These do NOT
 * round-trip at scale 0 through 13 (measured: 54 rows still change at s=11,
 * 39 at s=12, 1 at s=13) and first reach zero changed rows at s=14. This is
 * a materially different (and larger) finding than the #167 pilot's 9-row
 * `0.025`/`0.0022222222222222` examples on two other clients - those needed only
 * scale 2-4. Chosen: DECIMAL(30,14) - 14 covers the measured worst case
 * (one client) with 16 integer digits of headroom over the measured worst case
 * (11 digits). Monotonic: any value that round-trips at scale 14 also
 * round-trips at scale 15+, so this margin never re-introduces rounding.
 *
 * charge_values.usd, coin_logs.paid_usd and return_charges.usd had little or
 * no data on the clients measured (charge_values.usd: 0 rows everywhere;
 * return_charges.usd: a handful of integer rows; coin_logs.paid_usd: needing scale
 * 2 at most) - nothing close to that client's case was observed, but all four columns carry the same USD amount
 * across the charge/return/recharge lifecycle (return_charges.usd and
 * charge_values.usd both originate from charges.usd; see
 * ReturnChargeAction.php and ChargeValueController), so they get the same
 * DECIMAL(30,14) rather than a narrower type that a future charge carrying a
 * repeating-fraction value would silently fail to fit.
 *
 * Safety, same contract as 2026_09_28_100000..100300 in this branch:
 *   1. Pre-check that aborts on any value the new type would move (still
 *      binary-float noise vs genuine fraction is not distinguished - a human
 *      reads flagged rows).
 *   2. The AFTER snapshot is bounded to `id <= :before_max_id` captured
 *      BEFORE the ALTER.
 *   3. Each ALTER runs under a bounded `lock_wait_timeout` (5s, save/restore).
 *   4. A down() that restores DOUBLE.
 *
 * `charges` is a high-write-volume table (every recharge), but the measured
 * row counts on every client (largest table in this whole stage: ~62k rows,
 * user_lucky_gifts on one client) are small enough that the ALTER itself takes
 * seconds, not minutes - no gh-ost/maintenance window needed, just run it in
 * a quiet period. See docs/DOUBLE-COLUMNS.md.
 *
 * HIGH-4 (2026-09-29, found deploying to reference install): this migration used to change
 * the column through Schema::table(...)->change(), which makes Laravel ask
 * Doctrine DBAL to introspect the table first. a reference install's `users` carries a
 * FUNCTIONAL index (`idx_users_phone_last10` on `right(phone,10)`) -
 * information_schema reports its COLUMN_NAME as NULL, which DBAL's index
 * parser cannot handle at all, and it threw
 * `Index::_addColumn(): Argument #1 ($column) must be of type string, null
 * given` before a single column changed. `charges` itself was never proven
 * free of the same risk on every client, so this migration gets the same
 * fix regardless. Replaced with a raw `ALTER TABLE ... MODIFY COLUMN` that
 * never touches DBAL or looks at any index at all - only the column's own
 * current nullability/default/comment, read fresh from
 * information_schema.COLUMNS (not hardcoded, since assuming one client's
 * current values for another is the same class of mistake as assuming no
 * client has a functional index).
 */
return new class extends Migration
{
    private const SCALE = 14;
    private const PRECISION = 30;
    private const LOCK_WAIT_SECONDS = 5;

    /** table => [column, ...] */
    private const TABLES = [
        'charges' => ['usd'],
        'charge_values' => ['usd'],
        'coin_logs' => ['paid_usd'],
        'return_charges' => ['usd'],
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
                    '%s.%s holds %d row(s) that DECIMAL(%d,%d) would silently move (real fraction or '
                    . 'binary-float noise - both need a human, not this migration, to decide). Aborting.',
                    $table,
                    $column,
                    $before[$column . '_would_change'],
                    self::PRECISION,
                    self::SCALE
                ));
            }
        }

        $this->withBoundedLockWait(function () use ($table, $present) {
            foreach ($present as $column) {
                $this->modifyColumn($table, $column, sprintf('DECIMAL(%d,%d)', self::PRECISION, self::SCALE));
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
            // Compared at the column's own scale (14), not the usual 6: a sum
            // checksum coarser than the data it is checking could hide the
            // exact class of drift this migration exists to catch.
            if (0 !== bccomp((string) $after[$column . '_sum'], (string) $before[$column . '_sum'], self::SCALE)) {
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

        $this->info(sprintf(
            '✅ %s: %d column(s) converted to DECIMAL(%d,%d); checksums verified on id<=%d.',
            $table,
            count($present),
            self::PRECISION,
            self::SCALE,
            $maxId
        ));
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
     *                               regardless of concurrent inserts.
     */
    private function snapshot(string $table, array $presentColumns, ?int $idCeiling): array
    {
        $where = $idCeiling === null ? '1=1' : ('id <= ' . $idCeiling);
        $selects = ['COUNT(*) AS `rows`', 'COALESCE(MAX(id), 0) AS `max_id`'];

        foreach ($presentColumns as $column) {
            $q = '`' . $column . '`';
            $selects[] = "COUNT({$q}) AS `{$column}_non_null`";
            $selects[] = "COUNT(CASE WHEN CAST(CAST({$q} AS DECIMAL(" . self::PRECISION . ',' . self::SCALE . ")) AS DOUBLE) <> {$q} THEN 1 END) AS `{$column}_would_change`";
            $selects[] = "CAST(COALESCE(SUM(CAST({$q} AS DECIMAL(50," . self::SCALE . "))), 0) AS CHAR) AS `{$column}_sum`";
        }

        return (array) DB::selectOne('SELECT ' . implode(', ', $selects) . ' FROM `' . $table . '` WHERE ' . $where);
    }

    /**
     * Raw MODIFY COLUMN, never Schema::table(...)->change() - see HIGH-4
     * above. Reads the column's own current nullability/default/comment
     * fresh from information_schema.COLUMNS - never hardcoded.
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
