<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * MONEY STAGE — stage 12, batch 5: remaining confirmed/likely DECIMAL columns
 * with no owner decision needed (docs/DOUBLE-COLUMNS.md rows 11, 19-21,
 * 25-26, 31).
 *
 * coins.usd                       -> DECIMAL(20,4)  likely - same catalog
 *   price pattern as charge_values.usd (already converted, 2026_09_29).
 * nowpayments_orders.amount_received,
 * nowpayments_orders.pay_amount,
 * nowpayments_orders.price_amount -> DECIMAL(20,8)  confirmed - crypto needs
 *   more precision than this stage's general DECIMAL(20,4): deliberate
 *   departure from the #167 default, same as docs/DOUBLE-COLUMNS.md row 19.
 *   price_amount's exact unit (crypto vs USD) was left unconfirmed in the
 *   original inventory, but it does not matter here - DECIMAL(20,8) can
 *   represent any 4-decimal USD value exactly too, so there is nothing to
 *   decide: more precision never loses data regardless of which it turns
 *   out to be.
 * realtime_projects.balance,
 * realtime_projects.used          -> DECIMAL(20,4)  likely - external
 *   provider invoice balance/usage (RealTimeProjectMonthlyCommand.php:66,78:
 *   balance - used), USD by nature.
 * request_take_salaries.amount    -> DECIMAL(20,4)  dead - CONFIRMED zero
 *   live reference anywhere in app/ or Modules/ beyond migrations: no
 *   model, no controller, no view. app/Admin/routes.php:501's own comment
 *   says so explicitly ("the dead RequestTakeSalary system is gone",
 *   2026-08-19 consolidation), re-verified 2026-10-01 (zero hits for
 *   RequestTakeSalary/request_take_salaries outside migrations and that one
 *   comment, in either app/ or Modules/). Converted for consistency with
 *   the sibling dead-table columns already done (payment_method_histories.
 *   amount, recharge_requests.*, 2026_09_28_100000) - zero live-data risk
 *   either way, same as those.
 *
 * Safety (same contract as every migration in this stage, all named
 * "MONEY STAGE" so tests/Unit/Migrations/MoneyStageMigrationsAvoidSchemaChangeTest.php
 * covers this file too):
 *   1. Pre-check that aborts on any value the new type would move
 *      (would_change > 0 - a real fraction beyond scale or binary-float
 *      noise, either way a human decides, not this migration).
 *   2. The AFTER snapshot is bounded to `id <= :before_max_id` captured
 *      BEFORE the ALTER (HIGH-2, 2026-09-28 adversarial review).
 *   3. Each ALTER runs under a bounded `lock_wait_timeout` (5s, save/restore).
 *   4. Raw `ALTER TABLE ... MODIFY COLUMN`, never
 *      `Schema::table(...)->change()` (HIGH-4, 2026-09-29): ->change() asks
 *      Doctrine DBAL to introspect the WHOLE table - every index included -
 *      before altering one column, and a functional index (present on
 *      a reference install and every client's `users`) crashes DBAL's index parser
 *      before a single column changes. The column's own current
 *      nullability/default/comment are read fresh from
 *      information_schema.COLUMNS, never hardcoded.
 *   5. A down() that restores DOUBLE.
 */
return new class extends Migration
{
    private const LOCK_WAIT_SECONDS = 5;

    /** table => [column => [precision, scale]] */
    private const TABLES = [
        'coins' => [
            'usd' => [20, 4],
        ],
        'nowpayments_orders' => [
            'amount_received' => [20, 8],
            'pay_amount' => [20, 8],
            'price_amount' => [20, 8],
        ],
        'realtime_projects' => [
            'balance' => [20, 4],
            'used' => [20, 4],
        ],
        'request_take_salaries' => [
            'amount' => [20, 4],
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
        $maxId = (int) $before['max_id'];
        Log::info('money-stage decimal conversion: pre-conversion snapshot', ['table' => $table] + $before);

        foreach ($present as $column) {
            [$precision, $scale] = $columns[$column];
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
                    '%s.%s holds %d row(s) that DECIMAL(%d,%d) would silently move (a real fraction beyond '
                    . 'scale or binary-float noise - both need a human, not this migration, to decide). Aborting.',
                    $table,
                    $column,
                    $before[$column . '_would_change'],
                    $precision,
                    $scale
                ));
            }
        }

        $this->withBoundedLockWait(function () use ($table, $present, $columns) {
            foreach ($present as $column) {
                [$precision, $scale] = $columns[$column];
                $this->modifyColumn($table, $column, sprintf('DECIMAL(%d,%d)', $precision, $scale));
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
                    'column' => $table . '.' . $column,
                    'expected' => $before[$column . '_sum'],
                    'actual' => $after[$column . '_sum'],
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
        if (!Schema::hasTable($table)) {
            return [];
        }

        return array_values(array_filter(
            array_keys($columns),
            fn (string $column) => Schema::hasColumn($table, $column)
        ));
    }

    private function snapshot(string $table, array $presentColumns, array $columns, ?int $idCeiling): array
    {
        $where = $idCeiling === null ? '1=1' : ('id <= ' . $idCeiling);
        $selects = ['COUNT(*) AS `rows`', 'COALESCE(MAX(id), 0) AS `max_id`'];

        foreach ($presentColumns as $column) {
            [$precision, $scale] = $columns[$column];
            $q = '`' . $column . '`';
            $castType = "DECIMAL({$precision},{$scale})";

            $selects[] = "COUNT({$q}) AS `{$column}_non_null`";
            $selects[] = "COUNT(CASE WHEN CAST(CAST({$q} AS {$castType}) AS DOUBLE) <> {$q} THEN 1 END) AS `{$column}_would_change`";
            $selects[] = "CAST(COALESCE(SUM(CAST({$q} AS DECIMAL(40,8))), 0) AS CHAR) AS `{$column}_sum`";
        }

        return (array) DB::selectOne('SELECT ' . implode(', ', $selects) . ' FROM `' . $table . '` WHERE ' . $where);
    }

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
