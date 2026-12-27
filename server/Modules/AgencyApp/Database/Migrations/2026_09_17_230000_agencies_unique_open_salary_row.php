<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#107 (the salary half; the core wallet name guard is in the wallet's own migration).
 *
 * ONE OPEN SALARY ROW PER (host, agency, window). HostEarningsService looks the
 * row up by (user_id, user_agency_id, period_type, period_start, is_finished = 0)
 * and creates one when none is found. Nothing but gap locks under REPEATABLE
 * READ stopped two writers reaching the same window at once
 * (users:reset-monthly-diamond and users:update-salaries both run at 00:00 on
 * the 1st, under different cache keys), and a client already has duplicates (#99).
 * Closed rows repeat legitimately - a host who changed agency, a consumed tier -
 * so the guard is over open rows only: open_key is 1 while is_finished = 0 and
 * NULL once closed, and a UNIQUE index lets NULL repeat. A row whose
 * period_start is NULL (pre-window data) is not covered, by the same rule.
 *
 * It was the base migration 2026_09_17_230000_unique_open_salary_row_and_core_wallet_name (one file for both features); every step
 * checks what is already there, so a server that ran it is left as it is.
 *
 * VERIFY BEFORE MUTATE. Existing duplicates are money rows; merging or deleting them is #99's correction, not a schema change. If any
 * exist the migration refuses, names them, and changes nothing. open_key is VIRTUAL (metadata-only on MySQL 8); every ALTER states
 * ALGORITHM=INPLACE, LOCK=NONE, and the session bound turns a long metadata-lock wait into a failed migration after LOCK_WAIT_SECONDS.
 */
return new class extends Migration
{
    private const SALARY_INDEX = 'uq_user_sallaries_open_window';
    private const LOCK_WAIT_SECONDS = 10;
    private const ONLINE = ', ALGORITHM=INPLACE, LOCK=NONE';

    public function up(): void
    {
        $this->refuseIfDuplicatesExist();

        $this->withBoundedLockWait(fn () => $this->applyGuard());
    }

    public function down(): void
    {
        $this->withBoundedLockWait(fn () => $this->removeGuard());
    }

    private function applyGuard(): void
    {
        if (Schema::hasTable('user_sallaries') && Schema::hasColumn('user_sallaries', 'period_start')) {
            if (!Schema::hasColumn('user_sallaries', 'open_key')) {
                DB::statement('ALTER TABLE `user_sallaries` ADD COLUMN `open_key` TINYINT UNSIGNED'
                    . ' GENERATED ALWAYS AS (IF(`is_finished` = 0, 1, NULL)) VIRTUAL' . self::ONLINE);
            }

            if (!$this->indexExists('user_sallaries', self::SALARY_INDEX)) {
                DB::statement('ALTER TABLE `user_sallaries` ADD UNIQUE INDEX `' . self::SALARY_INDEX . '`'
                    . ' (`user_id`, `user_agency_id`, `period_type`, `period_start`, `open_key`)' . self::ONLINE);
            }
        }
    }

    private function removeGuard(): void
    {
        if (Schema::hasTable('user_sallaries')) {
            if ($this->indexExists('user_sallaries', self::SALARY_INDEX)) {
                DB::statement('ALTER TABLE `user_sallaries` DROP INDEX `' . self::SALARY_INDEX . '`' . self::ONLINE);
            }
            if (Schema::hasColumn('user_sallaries', 'open_key')) {
                DB::statement('ALTER TABLE `user_sallaries` DROP COLUMN `open_key`' . self::ONLINE);
            }
        }
    }

    private function refuseIfDuplicatesExist(): void
    {
        if (!Schema::hasTable('user_sallaries') || !Schema::hasColumn('user_sallaries', 'period_start')
            || $this->indexExists('user_sallaries', self::SALARY_INDEX)) {
            return;
        }

        $groups = DB::select(
            'SELECT user_id, user_agency_id, period_type, period_start, COUNT(*) AS n, GROUP_CONCAT(id ORDER BY id) AS ids'
            . ' FROM user_sallaries WHERE is_finished = 0 AND period_start IS NOT NULL'
            . ' GROUP BY user_id, user_agency_id, period_type, period_start HAVING COUNT(*) > 1'
            . ' ORDER BY user_id LIMIT 20'
        );

        if ($groups) {
            throw new \RuntimeException(
                'Refusing to add the #107 unique guard: duplicates exist, and resolving them moves money.'
                . ' Nothing was changed. Resolve them first (the #99 correction), then migrate again. '
                . count($groups) . (count($groups) === 20 ? '+' : '') . ' user_sallaries window(s) with more than one open row'
                . ' (user_id/agency/period_type/period_start -> ids): '
                . implode('; ', array_map(
                    fn ($g) => "{$g->user_id}/{$g->user_agency_id}/{$g->period_type}/{$g->period_start} -> {$g->ids}",
                    $groups
                ))
            );
        }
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
