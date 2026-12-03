<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * MONEY STAGE — stage 12, phase 2: the "غير محسوم" (undecided) columns from
 * docs/DOUBLE-COLUMNS.md section 5, resolved after a pure code-analysis pass
 * (owner review, 2026-09-30) and confirmed zero-row on every client and
 * a reference install (owner's own measurement, written up on card #6).
 *
 * request_background_images.price  ->  BIGINT
 * salary_trxs.amount               ->  DECIMAL(20,4)
 * salary_trxs.before_pay           ->  DECIMAL(20,4)
 * salary_trxs.after_pay            ->  DECIMAL(20,4)
 * charge_winners.total_charge      ->  BIGINT
 * commissions.amount               ->  DECIMAL(20,4)
 * pks.prize_value                  ->  BIGINT
 *
 * Why each unit (docs/DOUBLE-COLUMNS.md, section-5 analysis, 2026-09-30)
 * ------------------------------------------------------------------------
 * request_background_images.price: CONFIRMED coins by a live writer -
 * App\Domain\Services\RequestBackgroundImagService.php:48 calls
 * $this->userRepository->decrementCoinsById($userId, $price) directly
 * against the user's di balance.
 *
 * salary_trxs.amount: CONFIRMED USD - App\Admin\Actions\PaySalariesAction.php
 * (:62,83,96,116) and SalariesAction.php compare the value against
 * $user->salary / $agency->salary (the wallet-USD accessor also used by
 * Modules/SalaryTransaction) and call WalletHelper::adjustPaid() /
 * AgencyWalletHelper::adjustPaid() - the same USD helpers used everywhere
 * else in that domain. before_pay/after_pay have ZERO reader and ZERO
 * writer anywhere in app/ or Modules/ (not even the admin grid displays
 * them) - converted to the same type as amount on the same row for
 * consistency, per the owner's decision on card #6, not because any code
 * proves their unit directly.
 *
 * charge_winners.total_charge, commissions.amount, pks.prize_value: no live
 * writer OR reader found anywhere in app/ or Modules/ for any of the three
 * (charge_winners.total_charge and commissions.amount are read only for
 * admin-grid/banner display, pks.prize_value has one raw blade read -
 * resources/views/room_profile.blade.php:532 - with no writer at all).
 * The owner's own measurement across every client and a reference install confirmed
 * ZERO rows on all three, so there is no live-data risk either way; the
 * type below is the owner's decision on card #6, following this doc's own
 * naming convention (a column not named usd/_usd/dollar defaults to the
 * integral coins/diamonds family unless the code proves otherwise -
 * matching sibling "prize/value" columns already resolved in this same
 * inventory: o_vips.price, cps.price, weekly_cp_winners.total_price).
 *
 * Safety (same contract as every other migration in this stage, all named
 * "MONEY STAGE" so tests/Unit/Migrations/MoneyStageMigrationsAvoidSchemaChangeTest.php
 * covers this file too):
 *   1. Pre-check that aborts on any value the new type would move
 *      (would_change > 0 - a real fraction or binary-float noise, either
 *      way a human decides, not this migration).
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

    /**
     * table => [column => [driver, precision, scale]]
     * driver is 'decimal' or 'bigInteger'; precision/scale are null for bigInteger.
     */
    private const TABLES = [
        'request_background_images' => [
            'price' => ['bigInteger', null, null],
        ],
        'salary_trxs' => [
            'amount'     => ['decimal', 20, 4],
            'before_pay' => ['decimal', 20, 4],
            'after_pay'  => ['decimal', 20, 4],
        ],
        'charge_winners' => [
            'total_charge' => ['bigInteger', null, null],
        ],
        'commissions' => [
            'amount' => ['decimal', 20, 4],
        ],
        'pks' => [
            'prize_value' => ['bigInteger', null, null],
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
