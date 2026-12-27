<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * MONEY STAGE — stage 12, batch: in-game integral currency columns resolved
 * via direct code tracing (docs/DOUBLE-COLUMNS.md rows 44, 50-51, 54, 56-57,
 * 59, 29/record_room_games). No owner decision needed - every column is
 * compared or decremented directly against an integral wallet column
 * elsewhere in the same write path.
 *
 * users.exchange_diamonds        -> BIGINT (same domain as exchanges.value -
 *                                    diamond/coin exchange is always whole)
 * user_achievements.target       -> BIGINT (achievement goal, diamonds)
 * user_achievements.total_target -> BIGINT (same)
 * user_game_challanges.coins     -> BIGINT (challenge stake, coins)
 * record_room_games.coins        -> BIGINT (room game bet, coins - same
 *                                    pattern as user_game_challanges.coins)
 * user_lucky_gift_reports.lose   -> BIGINT (lucky-gift domain is wholly
 *                                    coin-denominated - see user_lucky_gifts,
 *                                    already BIGINT since 2026_09_28)
 * user_lucky_gift_reports.win    -> BIGINT (same)
 * user_sallaries.target_diamonds -> BIGINT (name says diamonds; sibling
 *                                    pending_dollar is the only fractional
 *                                    column on this row, already converted)
 *
 * Safety (same contract as every migration in this stage, all named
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

    /** table => [column, ...] - all BIGINT, no scale. */
    private const TABLES = [
        'users' => ['exchange_diamonds'],
        'user_achievements' => ['target', 'total_target'],
        'user_game_challanges' => ['coins'],
        'record_room_games' => ['coins'],
        'user_lucky_gift_reports' => ['lose', 'win'],
        'user_sallaries' => ['target_diamonds'],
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
        $maxId = (int) $before['max_id'];
        Log::info('money-stage bigint conversion: pre-conversion snapshot', ['table' => $table] + $before);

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
                    '%s.%s holds %d row(s) that BIGINT would silently move (real fraction or '
                    . 'binary-float noise - both need a human, not this migration, to decide). Aborting.',
                    $table,
                    $column,
                    $before[$column . '_would_change']
                ));
            }
        }

        $this->withBoundedLockWait(function () use ($table, $present) {
            foreach ($present as $column) {
                $this->modifyColumn($table, $column, 'BIGINT');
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
                Log::error('money-stage bigint conversion: checksum mismatch', [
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
            $selects[] = "COUNT(CASE WHEN CAST(CAST({$q} AS SIGNED) AS DOUBLE) <> {$q} THEN 1 END) AS `{$column}_would_change`";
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
