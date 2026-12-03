<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * MONEY STAGE — dead tables: DOUBLE -> DECIMAL/BIGINT
 *
 * payment_method_histories.amount  ->  DECIMAL(20,4)
 * recharge_requests.type_value     ->  BIGINT
 * recharge_requests.value_usd      ->  DECIMAL(20,4)
 *
 * Why these are grouped together
 * -------------------------------
 * Zero live readers or writers found in app/ or Modules/ for any of the three:
 *  - payment_method_histories was written only by the Fawry recharge callback.
 *    Fawry is gone (tests/Feature/ApiContract/
 *    FawryGatewayRemovedTest.php) and nothing else targets this table.
 *  - recharge_requests has no model, controller, job or view anywhere in the
 *    codebase; only its own two migrations and an unrelated generic FK-index
 *    migration mention the table name.
 * Converting a column nobody reads carries the storage-precision benefit with
 * none of the "did this change a running code path" risk that live money
 * columns carry, so it is a safe first domain rather than a special case.
 *
 * Zero behaviour change either way: if the tables are confirmed permanently
 * dead in a later stage they get dropped outright: this migration only fixes
 * their type in the meantime.
 *
 * Scale: recharge_requests.type_value held a recharge tier's coin/silver
 * amount (same shape as charge_values.value, its living equivalent) ->
 * BIGINT. value_usd and payment_method_histories.amount are USD prices ->
 * DECIMAL(20,4) per the #167 reference decision.
 *
 * Safety, on top of the stage-2 contract already in this codebase
 * (2026_09_14_120000..120500), hardened after adversarial review (2026-09-28)
 * for consistency with the other migrations in this stage even though these
 * two tables have no live writer to race against:
 *   1. Pre-check that aborts on any value the new type would move.
 *   2. The AFTER snapshot is bounded to `id <= :before_max_id` captured
 *      BEFORE the ALTER (HIGH-2 in review).
 *   3. Each ALTER runs under a bounded `lock_wait_timeout` (5s, save/restore),
 *      the same pattern as
 *      2026_09_17_230000_unique_open_salary_row_and_core_wallet_name.php.
 *   4. A down() that restores DOUBLE.
 *
 * HIGH-4 (2026-09-29, found deploying to reference install): this migration used to change
 * the column through Schema::table(...)->change(), which makes Laravel ask
 * Doctrine DBAL to introspect the table first. a reference install's `users` carries a
 * FUNCTIONAL index (`idx_users_phone_last10` on `right(phone,10)`) -
 * information_schema reports its COLUMN_NAME as NULL, which DBAL's index
 * parser cannot handle at all, and it threw
 * `Index::_addColumn(): Argument #1 ($column) must be of type string, null
 * given`. This migration's own tables were never proven free of the same
 * risk on every client, so they get the same fix regardless. Replaced with
 * a raw `ALTER TABLE ... MODIFY COLUMN` that never touches DBAL or looks at
 * any index at all - only the column's own current nullability/default/
 * comment, read fresh from information_schema.COLUMNS (not hardcoded, since
 * assuming one client's current values for another is the same class of
 * mistake as assuming no client has a functional index).
 */
return new class extends Migration
{
    private const LOCK_WAIT_SECONDS = 5;

    /**
     * table => [column => [driver, precision, scale]]
     * driver is 'decimal' or 'bigInteger'.
     */
    private const TABLES = [
        'payment_method_histories' => [
            'amount' => ['decimal', 20, 4],
        ],
        'recharge_requests' => [
            'type_value' => ['bigInteger', null, null],
            'value_usd'  => ['decimal', 20, 4],
        ],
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

        $before = $this->snapshot($table, $present, $columns, null);
        $maxId  = (int) $before['max_id'];
        Log::info('money-stage decimal conversion: pre-conversion snapshot', ['table' => $table] + $before);

        foreach ($present as $column) {
            [, $precision, $scale] = $columns[$column];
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
                    '%s.%s holds %d row(s) that the new type would silently move (real fraction or '
                    . 'binary-float noise - both need a human, not this migration, to decide). Aborting.',
                    $table,
                    $column,
                    $before[$column . '_would_change']
                ));
            }
        }

        $this->withBoundedLockWait(function () use ($table, $present, $columns) {
            foreach ($present as $column) {
                [$driver, $precision, $scale] = $columns[$column];
                $typeSql = $driver === 'decimal' ? sprintf('DECIMAL(%d,%d)', $precision, $scale) : 'BIGINT';
                $this->modifyColumn($table, $column, $typeSql);
            }
        });

        $after = $this->snapshot($table, $present, $columns, $maxId);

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

        $this->info(sprintf('✅ %s: %d column(s) converted; checksums verified on id<=%d.', $table, count($present), $maxId));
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
            array_keys($columns),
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
    private function snapshot(string $table, array $presentColumns, array $columns, ?int $idCeiling): array
    {
        $where = $idCeiling === null ? '1=1' : ('id <= ' . $idCeiling);
        $selects = ['COUNT(*) AS `rows`', 'COALESCE(MAX(id), 0) AS `max_id`'];

        foreach ($presentColumns as $column) {
            [$driver, $precision, $scale] = $columns[$column];
            $q = '`' . $column . '`';
            $castType = $driver === 'decimal' ? "DECIMAL({$precision},{$scale})" : 'SIGNED';

            $selects[] = "COUNT({$q}) AS `{$column}_non_null`";
            $selects[] = "COUNT(CASE WHEN CAST(CAST({$q} AS {$castType}) AS DOUBLE) <> {$q} THEN 1 END) AS `{$column}_would_change`";
            $selects[] = "CAST(COALESCE(SUM(CAST({$q} AS DECIMAL(40,6))), 0) AS CHAR) AS `{$column}_sum`";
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
