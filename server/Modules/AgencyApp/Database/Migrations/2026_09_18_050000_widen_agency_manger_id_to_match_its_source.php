<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#100 (review follow-up, LOW).
 *
 * 2026_09_18_030000 made agencies.agency_manger_id a mirror of
 * agencies.app_owner_id - same value, same meaning, guarded by
 * chk_agencies_manager_is_owner. The two columns still have different widths:
 * app_owner_id is BIGINT(20) UNSIGNED, like users.id, while agency_manger_id
 * is INT(10) UNSIGNED. 2026_09_01_010000 widened ~50 user-id columns and
 * deliberately left this one narrow, documented in its own header, because the
 * column was ambiguous and believed dead at the time. #100 settled what it
 * means, so it now follows its source.
 *
 * Nothing is broken today - users.id is far below 4294967295 on every server -
 * but a mirror that cannot hold every value of the column it mirrors is a
 * future out-of-range write on the owner-transfer path, in the one place the
 * CHECK cannot help: the INSERT would be rejected outright, not silently
 * misrouted.
 *
 * ShippingAgency is not a second table - it is bound to `agencies` too
 * ($table = 'agencies', HostAgencyScope-less twin of Agency) - so this one
 * ALTER covers both models. agency_dash_manger_id is left at INT: it is a
 * different, still-unsettled column (Admin/PreviewAdmin read it as an
 * admin_users id) and widening it is not part of #100.
 *
 * Algorithm: widening INT to BIGINT is a full table rebuild on both engines
 * (measured on MariaDB 10.4: "ALGORITHM=INPLACE is not supported. Reason:
 * Cannot change column type. Try ALGORITHM=COPY"), so the online attempt is
 * made first and the COPY rebuild is the fallback rather than the other way
 * round. agencies holds 28 rows across every client and 2 on the QA database,
 * so the rebuild is instant; the bounded lock wait is there for the same
 * reason as in 2026_09_18_030000 - so a long transaction on the table queues
 * this for ten seconds and fails, instead of for the default year.
 *
 * chk_agencies_manager_is_owner survives MODIFY COLUMN and is not dropped:
 * measured on MariaDB 10.4 (the constraint is still in SHOW CREATE TABLE after
 * the ALTER), and widening keeps the `<=>` comparison it guards valid on MySQL
 * 8 as well, so neither engine has a reason to reject it.
 *
 * Idempotent: it does nothing if the column is already bigint. down() narrows
 * back only if no stored value would overflow INT UNSIGNED, the same rule
 * 2026_09_01_010000 applies.
 */
return new class extends Migration
{
    private const INT_UNSIGNED_MAX = 4294967295;

    private const LOCK_WAIT_SECONDS = 10;

    public function up(): void
    {
        if (! $this->columnExists() || $this->columnType() === 'bigint') {
            return;
        }

        $this->modifyColumn('BIGINT UNSIGNED');
    }

    public function down(): void
    {
        if (! $this->columnExists() || $this->columnType() !== 'bigint') {
            return;
        }

        $max = DB::table('agencies')->max('agency_manger_id');

        if ($max !== null && $max > self::INT_UNSIGNED_MAX) {
            Log::warning('widen_agency_manger_id_to_match_its_source: skipping down(), values exceed int range', [
                'max_value' => $max,
            ]);

            return;
        }

        $this->modifyColumn('INT UNSIGNED');
    }

    private function columnExists(): bool
    {
        return Schema::hasTable('agencies') && Schema::hasColumn('agencies', 'agency_manger_id');
    }

    private function columnType(): ?string
    {
        $row = DB::selectOne(
            'SELECT DATA_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['agencies', 'agency_manger_id']
        );

        return $row ? strtolower($row->DATA_TYPE) : null;
    }

    /**
     * MODIFY COLUMN restates every attribute MySQL would otherwise drop:
     * agency_manger_id is NULL-able and its vacant value is NULL, never 0.
     */
    private function modifyColumn(string $type): void
    {
        $ddl = 'ALTER TABLE `agencies` MODIFY COLUMN `agency_manger_id` ' . $type . ' NULL DEFAULT NULL';

        $this->withBoundedLockWait(function () use ($ddl) {
            try {
                DB::statement($ddl . ', ALGORITHM=INPLACE, LOCK=NONE');
            } catch (\Throwable $e) {
                DB::statement($ddl . ', ALGORITHM=COPY');
            }
        });
    }

    private function withBoundedLockWait(callable $work): void
    {
        $previous = DB::selectOne('SELECT @@session.lock_wait_timeout AS t')->t;

        DB::statement('SET SESSION lock_wait_timeout = ' . self::LOCK_WAIT_SECONDS);

        try {
            $work();
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = ' . (int) $previous);
        }
    }
};
