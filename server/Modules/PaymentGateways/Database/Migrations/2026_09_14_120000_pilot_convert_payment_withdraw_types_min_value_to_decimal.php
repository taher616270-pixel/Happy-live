<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * PILOT (stage 0) — payment_withdraw_types.min_value : DOUBLE -> DECIMAL(12,2)
 *
 * This is the reference shape for the wider DOUBLE -> DECIMAL programme
 * (79 float/double columns over 40 tables, identical schema on every client).
 * It is deliberately applied first to the LOWEST-risk money column in the schema:
 *
 *   - config table, 5-7 rows on every client (largest: 7 rows / 0.02 MB)
 *   - never SUM()'d, never accumulated, never used as a ledger balance
 *   - read only as a lower-bound threshold (min withdrawal amount)
 *   - measured on all four live clients: every stored value is a whole number
 *     (50 / 20 / 10), so DECIMAL(12,2) is exactly representable and the
 *     conversion changes nothing.
 *
 * Safety contract every migration in this programme must honour:
 *   1. Prove BEFORE converting that no stored value changes. DOUBLE -> DECIMAL
 *      rounds silently; we refuse to let a type change move a money figure.
 *      (Measured counter-example that must NOT be converted blindly:
 *       charges.usd holds 0.0022222222222222 on a client -> DECIMAL(x,2) = 0.00.)
 *   2. Row-count + checksum verification AFTER converting.
 *   3. A down() that restores the previous storage type.
 *
 * Scale choice: 2. min_value is a currency threshold shown to users in whole
 * cents; there is no sub-cent semantic. Columns that DO carry sub-cent values
 * (rates, shares, per-unit prices) get DECIMAL(20,4) in later stages.
 */
return new class extends Migration
{
    private const TABLE  = 'payment_withdraw_types';
    private const COLUMN = 'min_value';
    private const SCALE  = 2;

    public function up(): void
    {
        if (! Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        $col = self::COLUMN;

        // Gate: how many rows would DECIMAL(12,2) silently alter?
        // CAST back to DOUBLE and compare against the stored double — any row
        // that does not round-trip is a value this migration would change.
        $before = DB::selectOne("
            SELECT
                COUNT(*)                                                AS total,
                COUNT(`{$col}`)                                         AS non_null,
                COUNT(CASE WHEN CAST(CAST(`{$col}` AS DECIMAL(12,2)) AS DOUBLE) <> `{$col}`
                           THEN 1 END)                                  AS would_change,
                COUNT(CASE WHEN `{$col}` < 0 THEN 1 END)                AS negatives,
                CAST(COALESCE(SUM(CAST(`{$col}` AS DECIMAL(30,10))), 0) AS CHAR) AS sum_exact
            FROM `" . self::TABLE . "`
        ");

        Log::info('pilot decimal conversion: pre-conversion snapshot', [
            'column' => self::TABLE . '.' . self::COLUMN,
        ] + (array) $before);

        $this->info(sprintf(
            '🔍 %s.%s: total=%d, non_null=%d, would_change=%d, negatives=%d, sum=%s',
            self::TABLE, self::COLUMN,
            $before->total, $before->non_null, $before->would_change, $before->negatives, $before->sum_exact
        ));

        // Refuse to round money silently. If this ever fires on a client, the
        // offending rows must be reviewed and corrected by an explicit,
        // owner-approved data migration BEFORE the type changes.
        if ((int) $before->would_change > 0) {
            throw new \RuntimeException(sprintf(
                '%s.%s holds %d row(s) that DECIMAL(12,%d) would silently round. '
                . 'Aborting: a type change must never move a money value. '
                . 'Review the rows, decide the rounding policy explicitly, then re-run.',
                self::TABLE, self::COLUMN, $before->would_change, self::SCALE
            ));
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->decimal(self::COLUMN, 12, self::SCALE)->default(0)->change();
        });

        $after = DB::selectOne("
            SELECT COUNT(*) AS total,
                   CAST(COALESCE(SUM(CAST(`{$col}` AS DECIMAL(30,10))), 0) AS CHAR) AS sum_exact
            FROM `" . self::TABLE . "`
        ");

        if ((int) $after->total !== (int) $before->total) {
            throw new \RuntimeException(self::TABLE . ' row count changed during ' . self::COLUMN . ' conversion.');
        }

        // Exact decimal string comparison — not a float compare.
        if (0 !== bccomp((string) $after->sum_exact, (string) $before->sum_exact, 10)) {
            Log::error('pilot decimal conversion: checksum mismatch', [
                'column'   => self::TABLE . '.' . self::COLUMN,
                'expected' => $before->sum_exact,
                'actual'   => $after->sum_exact,
            ]);
            throw new \RuntimeException(sprintf(
                '%s.%s checksum mismatch after conversion: expected %s, got %s.',
                self::TABLE, self::COLUMN, $before->sum_exact, $after->sum_exact
            ));
        }

        $this->info(sprintf('✅ %s.%s converted to DECIMAL(12,%d); checksum verified.',
            self::TABLE, self::COLUMN, self::SCALE));
    }

    public function down(): void
    {
        if (! Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        // DECIMAL(12,2) values all fit exactly in DOUBLE, so the revert is lossless.
        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->double(self::COLUMN)->default(0)->change();
        });

        $this->warn(sprintf('⚠️  %s.%s reverted to DOUBLE; floating-point drift risk returns.',
            self::TABLE, self::COLUMN));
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
