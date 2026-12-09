<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The RAW diamond counter a row was last priced from, before either offset
 * (TargetLadderDiamondOffset, UnitTargetDiamondOffset) subtracted anything -
 * distinct from achieved_diamond, which HostEarningsService::netDiamondsForWindow()
 * already nets those offsets out of.
 *
 * WHY BOTH FIGURES EXIST (owner's non-negotiable rule: money already paid
 * never gets erased). floorUnlessDiamondsFell() used to compare achieved_diamond
 * (net) against achieved_diamond (net) to decide "did this host's diamonds
 * really fall, or is a policy just repricing the same facts" - and an offset
 * that consumes a window's diamonds down to zero reads there exactly like a
 * genuine drop to zero. That let a ladder edit / system switch / reopen walk
 * an already-paid sallary straight to 0.00, the same shape a prior review
 * flagged as "a refund that posted to the wallet" and was actually this.
 *
 * The floor now compares raw_diamond_received to raw_diamond_received: an
 * offset never touches the raw counter (see netDiamondsForWindow's own
 * docblock), so only a genuine drop in the raw figure ever unlocks the floor.
 *
 * BACKFILLED IN THIS SAME MIGRATION (adversarial review, 2026-09-24). A row
 * left NULL is not neutral: floorUnlessDiamondsFell() only takes the raw path
 * when getOriginal('raw_diamond_received') is non-null - a NULL row falls
 * back to the OLD achieved_diamond-vs-achieved_diamond comparison this column
 * exists to replace, for exactly the one pass that finds it NULL. Measured
 * 2026-09-24: about $2,254 across the five client tables (mostly one client: 3 open,
 * period_type=unit, 6 live offset rows) sits behind that reopened fallback right now. Backfilling from
 * achieved_diamond is safe in the direction that matters: achieved_diamond is
 * NET of both offsets, so it is always <= the true historical raw figure,
 * which only makes the very next pass's floor MORE conservative (a lower
 * previousRaw is more likely to read as "fell", correctly unlocking the
 * floor instead of protecting a stale one) - it can never manufacture a
 * false "diamonds rose" reading that hides a real drop. Includes closed rows
 * on purpose: reopenableClosedRow() can bring any of them back open on the
 * very next pass, at which point a still-NULL raw baseline would hit the
 * same unguarded fallback this migration closes off everywhere else.
 *
 * Batched (500 rows/statement, no single transaction spanning the whole
 * table): today's largest table is 146 rows and this finishes in one
 * iteration, but the loop, not the row count, is what keeps a future
 * client's growth from turning this into one multi-minute lock holder ahead
 * of the every-ten-minutes payroll sweep's own lockForUpdate() pass.
 *
 * ALGORITHM=COPY, LOCK=SHARED — MEASURED, not the first guess. `user_sallaries`
 * carries a VIRTUAL generated column (`open_key`, from
 * 2026_09_17_230000_unique_open_salary_row_and_core_wallet_name, live on all
 * five client tables). MySQL 8.0.46 refuses BOTH ALGORITHM=INSTANT and
 * ALGORITHM=INPLACE for ANY add/drop column on a table that has one — error
 * 1846, "INPLACE ADD or DROP of virtual columns cannot be combined with
 * other ALTER TABLE actions", reproduced directly against a real copy of
 * this table's schema for both algorithms and for both ADD and DROP. COPY is
 * not a fallback here, it is the only algorithm MySQL will run, and COPY
 * refuses LOCK=NONE outright ("COPY algorithm requires a lock. Try
 * LOCK=SHARED") — reads still proceed during the copy, writes queue for its
 * duration. Bounding lock_wait_timeout still matters: it is what a migration
 * stuck waiting to even START the copy fails fast on, same device as the
 * sibling index migration in this batch. The copy itself, on a 65-131KB /
 * ≤146-row table, is milliseconds — the size this migration cannot promise
 * to stay under forever, which is exactly why this is spelled out instead of
 * left to a bare ALTER TABLE picking an algorithm silently, the way the
 * original draft of this file did.
 */
return new class extends Migration
{
    private const COLUMN = 'raw_diamond_received';
    private const LOCK_WAIT_SECONDS = 10;
    private const BATCH = 500;
    private const COPY_LOCKED = ', ALGORITHM=COPY, LOCK=SHARED';

    public function up(): void
    {
        if (!Schema::hasTable('user_sallaries')) {
            return;
        }

        if (!Schema::hasColumn('user_sallaries', self::COLUMN)) {
            $this->withBoundedLockWait(function () {
                DB::statement(
                    'ALTER TABLE `user_sallaries` ADD COLUMN `' . self::COLUMN . '` BIGINT UNSIGNED NULL AFTER `achieved_diamond`' . self::COPY_LOCKED
                );
            });
        }

        $this->backfill();
    }

    public function down(): void
    {
        if (!Schema::hasColumn('user_sallaries', self::COLUMN)) {
            return;
        }

        $this->withBoundedLockWait(function () {
            DB::statement('ALTER TABLE `user_sallaries` DROP COLUMN `' . self::COLUMN . '`' . self::COPY_LOCKED);
        });
    }

    /**
     * achieved_diamond is bigint unsigned NOT NULL, so every backfilled value
     * is well-typed - never propagates a NULL into the column it is meant to
     * give a baseline to. Loops until a batch changes fewer rows than
     * requested, so a second run of this migration (up() called twice) finds
     * zero NULL rows and does one no-op statement.
     */
    private function backfill(): void
    {
        do {
            $affected = DB::table('user_sallaries')
                ->whereNull(self::COLUMN)
                ->orderBy('id')
                ->limit(self::BATCH)
                ->update([self::COLUMN => DB::raw('`achieved_diamond`')]);
        } while ($affected === self::BATCH);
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
};
