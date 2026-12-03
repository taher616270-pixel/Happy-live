<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * MONEY STAGE — charge ledger balances: DOUBLE -> DECIMAL(18,2)
 *
 * charges.balance_before           ->  DECIMAL(18,2)
 * charge_values.value              ->  BIGINT
 * return_charges.coins             ->  DECIMAL(18,2)
 * return_charges.charger_amount    ->  DECIMAL(18,2)
 * return_charges.receiver_amount   ->  DECIMAL(18,2)
 *
 * REVISED after adversarial review (2026-09-28): the first version of this
 * migration sent balance_before/coins/charger_amount/receiver_amount to
 * BIGINT on the claim that they mirror charges.amount, which is itself an
 * integer. That claim was wrong. `charges.amount` is `decimal(18,2)`, and
 * `UsersChargeAction::handleUserCharge()` computes it as
 * `$coins = $amount * $userCoins` (line 79, a withdrawal RATE, not
 * necessarily a whole number) and writes the unrounded result straight into
 * `charge->amount` and `charge->balance_before` (lines 233/235) - only the
 * *wallet* write goes through `(int) $coins`. So these four columns can and
 * do carry genuine fractional coin amounts today, and BIGINT would silently
 * truncate them. DECIMAL(18,2) matches the column they mirror (charges.amount)
 * instead of the wallet columns they don't.
 *
 * This migration does not touch UsersChargeAction's rounding - that is a
 * separate, code-first fix (fix the writer, then the column type can follow
 * it down to an integer type if the owner decides fractional coins should
 * never have been possible). Documented as a known gap in docs/DOUBLE-COLUMNS.md.
 *
 * charge_values.value has no such writer ambiguity - ChargeValueController's
 * grid shows it as a plain coin/silver-coin tier amount with no rate
 * multiplication anywhere in its write path - and stays BIGINT.
 *
 * charges.usd, charge_values.usd and return_charges.usd are NOT in this
 * migration: they are USD and belong to the rounding-policy-blocked group
 * (#5 / #167 - nine rows in charges.usd need an owner decision first).
 *
 * Safety, on top of the stage-2 contract already in this codebase
 * (2026_09_14_120000..120500):
 *   1. Pre-check that aborts on any value the new type would move. NOTE: a
 *      column that has ever passed through binary-float arithmetic can carry
 *      representation noise (e.g. -2.8e-14 on a value that was "really" a
 *      whole number) - CAST...AS DOUBLE round-trip flags that as
 *      "would_change" exactly like a genuine fraction, and this migration
 *      deliberately does NOT try to tell the two apart and round the noise
 *      away. If this aborts on a client, a human reads the flagged rows and
 *      decides - silently rounding money is worse than a migration that
 *      refuses to run.
 *   2. The AFTER snapshot is bounded to `id <= :before_max_id` captured
 *      BEFORE the ALTER, on both row-count and checksum - comparing against
 *      the live table's current state (HIGH-2 in review) produces a false
 *      "row count changed" / "checksum mismatch" from ordinary concurrent
 *      inserts that land between the two SELECTs, on a migration that itself
 *      already committed successfully. Concurrent UPDATEs to a row that
 *      existed before the ALTER are a narrower residual race this does not
 *      close - the measured row counts on every client keep the ALTER itself
 *      to seconds, which is what actually bounds this window; see
 *      docs/DOUBLE-COLUMNS.md.
 *   3. Each ALTER runs under a bounded `lock_wait_timeout` (5s, save/restore),
 *      the same pattern as
 *      2026_09_17_230000_unique_open_salary_row_and_core_wallet_name.php -
 *      a metadata lock stuck behind a long-running transaction fails fast
 *      with a clear MySQL error instead of queuing behind it indefinitely.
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

    /** table => [column => [driver, precision, scale]] */
    private const TABLES = [
        'charges' => [
            'balance_before' => ['decimal', 18, 2],
        ],
        'charge_values' => [
            'value' => ['bigInteger', null, null],
        ],
        'return_charges' => [
            'coins'           => ['decimal', 18, 2],
            'charger_amount'  => ['decimal', 18, 2],
            'receiver_amount' => ['decimal', 18, 2],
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
            [$driver, $precision, $scale] = $columns[$column];
            $this->info(sprintf(
                '🔍 %s.%s -> %s: rows=%d, non_null=%d, would_change=%d, sum=%s',
                $table,
                $column,
                $driver === 'decimal' ? "decimal({$precision},{$scale})" : 'bigint',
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
                '%s: row count among id<=%d changed during conversion (%d -> %d) - the ALTER itself is not '
                . 'atomic with a DELETE, so this points at something else deleting rows mid-migration.',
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

    /**
     * Bound the metadata-lock wait for one ALTER instead of queuing behind a
     * long-running transaction indefinitely. Same pattern as
     * 2026_09_17_230000_unique_open_salary_row_and_core_wallet_name.php.
     */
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

        $snapshot = (array) DB::selectOne('SELECT ' . implode(', ', $selects) . ' FROM `' . $table . '` WHERE ' . $where);

        // BEFORE snapshot freezes the ceiling every later read (including the
        // real AFTER snapshot) must use.
        if ($idCeiling === null) {
            $snapshot['max_id'] = (int) $snapshot['max_id'];
        }

        return $snapshot;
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
