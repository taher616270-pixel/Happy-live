<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The period the system being LEFT was
 * actually running on, captured at the instant of the switch.
 *
 * WHY. UnitTargetSystemChange::booted() used to refuse a switch to the unit
 * system unless agency_target_period was already 'monthly', so that
 * SettleTargetSystemSwitch::settleTieredWindows() - which reads the LIVE
 * AgencyTargetPeriod::type() to close the tiered window that predates the
 * switch - could never see anything but monthly. The rule is that a switch must never require moving that setting: the level system may run weekly
 * and
 * stay weekly through a switch to units and back.
 *
 * Reading the LIVE period at settle time is wrong the instant the guard is
 * gone: by the time the settle job runs, to_system is already 'unit' and the
 * period the OUTGOING tiered window actually ran under (its real length) is
 * whatever it was BEFORE the flip - which live reads no longer distinguish
 * from "whatever the setting says right now". This column is that answer,
 * frozen at the one moment it is unambiguous: inside UnitTargetSystem::
 * switchTo()'s own transaction, before the setting row is touched.
 *
 * NULLABLE, NOT BACKFILLED. Every row written before this migration recorded
 * a switch that could only ever have happened under monthly (the guard this
 * replaces made anything else impossible) - but a null here is NOT read as
 * 'monthly' by anything: AgencyTargetPeriod::boundsForMonth()'s optional
 * override falls back to the LIVE AgencyTargetPeriod::type() when null, i.e.
 * whatever the level system's period setting says AT SETTLE TIME, monthly or
 * otherwise. For a pre-migration row that live value is very likely still
 * monthly (nothing has moved it since), but it is a fallback to "the best
 * available answer", not a stored fact - the same honesty every other
 * default in this class already keeps.
 *
 * SAME DEVICE AS 2026_09_24_010000: online DDL, bounded lock_wait_timeout.
 * unit_target_system_changes is small (one row per lifetime switch, not per
 * host), but it carries a FOREIGN KEY to unit_target_policies (2026_09_18_
 * 060000) - ADD COLUMN never touches that constraint, only ADD/DROP INDEX or
 * a type change on the referenced columns would, so the same online mode is
 * safe here too.
 */
return new class extends Migration
{
    private const COLUMN = 'from_period';
    private const LOCK_WAIT_SECONDS = 10;
    private const ONLINE = ', ALGORITHM=INPLACE, LOCK=NONE';

    public function up(): void
    {
        $this->withBoundedLockWait(function () {
            if (Schema::hasTable('unit_target_system_changes')
                && !Schema::hasColumn('unit_target_system_changes', self::COLUMN)) {
                DB::statement(
                    'ALTER TABLE `unit_target_system_changes` ADD COLUMN `' . self::COLUMN . '` VARCHAR(16) NULL'
                    . ' AFTER `from_system`' . self::ONLINE
                );
            }
        });
    }

    public function down(): void
    {
        $this->withBoundedLockWait(function () {
            if (Schema::hasTable('unit_target_system_changes')
                && Schema::hasColumn('unit_target_system_changes', self::COLUMN)) {
                DB::statement(
                    'ALTER TABLE `unit_target_system_changes` DROP COLUMN `' . self::COLUMN . '`' . self::ONLINE
                );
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
};
