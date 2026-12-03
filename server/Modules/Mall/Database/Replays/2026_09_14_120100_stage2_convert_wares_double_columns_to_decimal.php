<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * STAGE 2 (non-financial) — wares: DOUBLE -> DECIMAL
 *
 * wares.top  ->  DECIMAL(8,2)  [NOT NULL, DEFAULT 20]
 * wares.left  ->  DECIMAL(8,2)  [NOT NULL, DEFAULT 15]
 * wares.right  ->  DECIMAL(8,2)  [NOT NULL, DEFAULT 15]
 * wares.bottom  ->  DECIMAL(8,2)  [NOT NULL, DEFAULT 15]
 *
 * Why this table is in stage 2 and not in a money stage
 * -----------------------------------------------------
 * Sprite-sheet padding offsets for a store item preview frame (top/left/right/
 * bottom). Pure presentation geometry: rendered by the client, never summed,
 * never compared for equality, never money.
 * Measured on all installed servers: 181-470 rows each, every value a whole
 * number in 0..50, and 0 rows that DECIMAL(8,2) would move.
 *
 * Stage 2 exists to rehearse the conversion procedure at real row counts with
 * zero financial exposure, before the same shape is pointed at balances and
 * ledgers. It follows the stage-0 pilot contract exactly:
 *   1. Prove BEFORE converting that no stored value changes, and abort if any
 *      would. DOUBLE -> DECIMAL rounds silently, and we measured rows on live
 *      clients where that is destructive (on one client charges.usd 0.0022222222222222
 *      -> 0.00, money gone; on another charges.usd 0.025 -> 0.03, money created).
 *   2. Row-count + exact-decimal checksum verification AFTER converting.
 *   3. A down() that restores DOUBLE.
 *
 * Every column is changed in ONE ALTER so the table is copied once, not once
 * per column. Largest measured table here on the largest client is well under
 * 1 MB, so the expected lock is single-digit milliseconds.
 *
 * NOT EXECUTED anywhere. Written for review.
 */
return new class extends Migration
{
    private const TABLE = 'wares';

    /**
     * column => [precision, scale, nullable, default]
     *
     * nullable/default mirror the CURRENT live definition exactly, verified against
     * information_schema on the clients. A ->change() rewrites the whole column
     * definition, so omitting them would silently drop a NOT NULL or a DEFAULT.
     */
    private const COLUMNS = [
        'top' => [8, 2, false, 20],
        'left' => [8, 2, false, 15],
        'right' => [8, 2, false, 15],
        'bottom' => [8, 2, false, 15],
    ];

    public function up(): void
    {
        $present = $this->presentColumns();

        if ($present === []) {
            return;
        }

        $before = $this->snapshot($present);

        Log::info('stage2 decimal conversion: pre-conversion snapshot', ['table' => self::TABLE] + $before);

        foreach ($present as $column) {
            [$precision, $scale] = self::COLUMNS[$column];

            $this->info(sprintf(
                '🔍 %s.%s: rows=%d, non_null=%d, would_change=%d, sum=%s',
                self::TABLE,
                $column,
                $before['rows'],
                $before[$column . '_non_null'],
                $before[$column . '_would_change'],
                $before[$column . '_sum']
            ));

            // Refuse to let a type change move a stored value. If this fires on a
            // client, the rows must be reviewed and an explicit, approved rounding
            // policy applied BEFORE the type changes.
            if ((int) $before[$column . '_would_change'] > 0) {
                throw new \RuntimeException(sprintf(
                    '%s.%s holds %d row(s) that DECIMAL(%d,%d) would silently round. '
                    . 'Aborting: a type change must never move a stored value.',
                    self::TABLE,
                    $column,
                    $before[$column . '_would_change'],
                    $precision,
                    $scale
                ));
            }
        }

        Schema::table(self::TABLE, function (Blueprint $table) use ($present) {
            foreach ($present as $column) {
                [$precision, $scale, $nullable, $default] = self::COLUMNS[$column];
                $this->applyModifiers(
                    $table->decimal($column, $precision, $scale),
                    $nullable,
                    $default
                )->change();
            }
        });

        $after = $this->snapshot($present);

        if ((int) $after['rows'] !== (int) $before['rows']) {
            throw new \RuntimeException(self::TABLE . ' row count changed during conversion.');
        }

        foreach ($present as $column) {
            // Exact decimal string comparison — never a float compare.
            if (0 !== bccomp((string) $after[$column . '_sum'], (string) $before[$column . '_sum'], 6)) {
                Log::error('stage2 decimal conversion: checksum mismatch', [
                    'column'   => self::TABLE . '.' . $column,
                    'expected' => $before[$column . '_sum'],
                    'actual'   => $after[$column . '_sum'],
                ]);

                throw new \RuntimeException(sprintf(
                    '%s.%s checksum mismatch after conversion: expected %s, got %s.',
                    self::TABLE,
                    $column,
                    $before[$column . '_sum'],
                    $after[$column . '_sum']
                ));
            }
        }

        $this->info(sprintf(
            '✅ %s: %d column(s) converted to DECIMAL; checksums verified.',
            self::TABLE,
            count($present)
        ));
    }

    public function down(): void
    {
        $present = $this->presentColumns();

        if ($present === []) {
            return;
        }

        // Every value that fits these DECIMAL scales also fits exactly in DOUBLE,
        // so the revert is lossless.
        Schema::table(self::TABLE, function (Blueprint $table) use ($present) {
            foreach ($present as $column) {
                [, , $nullable, $default] = self::COLUMNS[$column];
                $this->applyModifiers($table->double($column), $nullable, $default)->change();
            }
        });

        $this->warn(sprintf('⚠️  %s reverted to DOUBLE; floating-point drift risk returns.', self::TABLE));
    }

    /** @return string[] */
    private function presentColumns(): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return [];
        }

        return array_values(array_filter(
            array_keys(self::COLUMNS),
            fn (string $column) => Schema::hasColumn(self::TABLE, $column)
        ));
    }

    /**
     * Row count plus, per column: the non-null count, how many rows a
     * DECIMAL(p,s) cast would move, and an exact-decimal checksum.
     *
     * @param  string[]  $columns
     */
    private function snapshot(array $columns): array
    {
        $selects = ['COUNT(*) AS `rows`'];

        foreach ($columns as $column) {
            [$precision, $scale] = self::COLUMNS[$column];
            $q = '`' . $column . '`';

            $selects[] = "COUNT({$q}) AS `{$column}_non_null`";

            // Cast to DECIMAL and back: a row that does not round-trip is a row
            // this migration would change.
            $selects[] = "COUNT(CASE WHEN CAST(CAST({$q} AS DECIMAL({$precision},{$scale})) AS DOUBLE) <> {$q} THEN 1 END) AS `{$column}_would_change`";

            $selects[] = "CAST(COALESCE(SUM(CAST({$q} AS DECIMAL(40,6))), 0) AS CHAR) AS `{$column}_sum`";
        }

        return (array) DB::selectOne('SELECT ' . implode(', ', $selects) . ' FROM `' . self::TABLE . '`');
    }

    /**
     * Re-apply the column's existing nullability and default. ->change() replaces the
     * full definition, so anything not restated here is dropped.
     */
    private function applyModifiers(
        \Illuminate\Database\Schema\ColumnDefinition $column,
        bool $nullable,
        float|int|null $default
    ): \Illuminate\Database\Schema\ColumnDefinition {
        $column->nullable($nullable);

        if ($default !== null) {
            $column->default($default);
        }

        return $column;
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
