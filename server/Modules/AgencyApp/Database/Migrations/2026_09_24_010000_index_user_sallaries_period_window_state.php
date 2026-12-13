<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fifth adversarial review, 2026-09-24 (urgent finding alongside the
 * targets-confirm CRITICAL): TargetController::closeOpenTieredWindowsFor
 * LadderChange()'s bulk UPDATE, scoped to (period_type, period_start,
 * is_finished) by this same review, had no supporting index -
 * EXPLAIN showed possible_keys: NULL on an ever-growing table, meaning a
 * full table scan taking an X lock on every row examined under REPEATABLE
 * READ, synchronously, inside an admin HTTP request, while the scheduled
 * sweep takes its own per-row lockForUpdate() locks on the same table
 * through a completely different lock (Cache::lock() only guards two admin
 * actions racing each other, never the cron-triggered sweep) - a real
 * deadlock window on a money table.
 *
 * Same device as 2026_09_17_230000 (uq_user_sallaries_open_window): plain
 * index, online DDL (ALGORITHM=INPLACE, LOCK=NONE so a fallback to a table
 * copy is refused rather than silently taken), bounded lock_wait_timeout so
 * a migration stuck behind a long-running query fails fast and can be
 * re-run rather than queuing every later query on the table for up to the
 * default one-year timeout.
 */
return new class extends Migration
{
    private const INDEX = 'idx_user_sallaries_period_window_state';
    private const LOCK_WAIT_SECONDS = 10;
    private const ONLINE = ', ALGORITHM=INPLACE, LOCK=NONE';

    public function up(): void
    {
        $this->withBoundedLockWait(function () {
            if (Schema::hasTable('user_sallaries')
                && Schema::hasColumn('user_sallaries', 'period_type')
                && Schema::hasColumn('user_sallaries', 'period_start')
                && Schema::hasColumn('user_sallaries', 'is_finished')
                && !$this->indexExists('user_sallaries', self::INDEX)) {
                DB::statement('ALTER TABLE `user_sallaries` ADD INDEX `' . self::INDEX . '`'
                    . ' (`period_type`, `period_start`, `is_finished`)' . self::ONLINE);
            }
        });
    }

    public function down(): void
    {
        $this->withBoundedLockWait(function () {
            if (Schema::hasTable('user_sallaries') && $this->indexExists('user_sallaries', self::INDEX)) {
                DB::statement('ALTER TABLE `user_sallaries` DROP INDEX `' . self::INDEX . '`' . self::ONLINE);
            }
        });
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

    private function indexExists(string $table, string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }
};
