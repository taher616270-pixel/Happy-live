<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * MONEY STAGE — diamond-priced catalog items: DOUBLE -> BIGINT
 *
 * o_vips.price               ->  BIGINT
 * cps.price                  ->  BIGINT
 * cp_relations.price         ->  BIGINT
 * game_seats.fees            ->  BIGINT
 * weekly_cp_winners.total_price -> BIGINT
 * user_lucky_gifts.gift_price -> BIGINT
 *
 * Why these belong together
 * ---------------------------
 * Every column is a price or fee charged in diamonds (`users.di`, BIGINT
 * since 2026_05_18_052843) or a coin total read back as an integer:
 *  - o_vips.price: Modules/Vip/Services/Api/VipService.php compares
 *    `$user->di < $total` where `$total = $vip->price * $qty` directly.
 *  - cps.price / cp_relations.price: CpserviceCo.php casts `(int) $cpRelation->price`
 *    before charging it against `di`. cp_relations.price was deliberately
 *    excluded from the existing 2026_09_14_120500_stage2_convert_cp_relations_...
 *    migration with the note "it is money" - this is that money-stage follow-up.
 *  - game_seats.fees: NewLeaderCCGameController.php decrements `di` by `fees`
 *    directly (`DB::table('users')->...->decrement('di', $fees)`).
 *  - weekly_cp_winners.total_price: read everywhere with `intval()`/`(int)`
 *    (UserWeeklyCpResource, PerviousWeeklyCpUsersDetailsResource).
 *  - user_lucky_gifts.gift_price: sibling columns on the same row (`value`,
 *    `number`, `total_win`, `app_profit_coins`) are already BIGINT after
 *    be132772 fixed the one column that was actually drifting in production;
 *    gift_price is the same coin-price domain and was left double.
 *
 * Safety, on top of the stage-2 contract already in this codebase
 * (2026_09_14_120000..120500), hardened after adversarial review (2026-09-28):
 *   1. Pre-check that aborts on any value BIGINT would move. NOTE: binary-float
 *      representation noise (e.g. -2.8e-14 on a value that was "really" a whole
 *      number) trips the same check as a genuine fraction, and this migration
 *      deliberately does not try to tell the two apart and round it away - a
 *      human reads the flagged rows and decides.
 *   2. The AFTER snapshot is bounded to `id <= :before_max_id` captured BEFORE
 *      the ALTER, on both row-count and checksum - comparing against the live
 *      table's current state produces a false "row count changed" /
 *      "checksum mismatch" from ordinary concurrent inserts landing between
 *      the two SELECTs (HIGH-2 in review), on a migration that already
 *      committed successfully.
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

    /** table => [column, ...] */
    private const TABLES = [
        'o_vips' => ['price'],
        'cps' => ['price'],
        'cp_relations' => ['price'],
        'game_seats' => ['fees'],
        'weekly_cp_winners' => ['total_price'],
        'user_lucky_gifts' => ['gift_price'],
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
                    '%s.%s holds %d row(s) that BIGINT would silently move (real fraction or binary-float '
                    . 'noise - both need a human, not this migration, to decide). Aborting.',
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

        $this->info(sprintf('✅ %s: %d column(s) converted to BIGINT; checksums verified on id<=%d.', $table, count($present), $maxId));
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
