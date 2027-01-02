<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * unit_target_system_changes remembers WHICH policy version was pricing units
 * at the moment the app was switched between the two target systems.
 *
 * Two things at once, both wanted:
 *
 * 1. THE AUDIT IS INCOMPLETE WITHOUT IT. "Switched to units at 14:03" does not
 *    say what a unit was worth at 14:03, and the unit engine will be asked exactly that
 *    about every payment made after the flip.
 *
 * 2. IT IS WHAT STOPS A TRUNCATE. The BEFORE UPDATE / BEFORE DELETE triggers
 *    from 2026_09_18_050000 do not fire on TRUNCATE TABLE - measured, it wiped
 *    the history silently and left a live empty table, with inForceAt() then
 *    answering null. MySQL refuses to truncate
 *    a table named by a foreign key, even when the referencing table is empty,
 *    so this constraint closes that door on 5.7, 8 and MariaDB alike. DROP
 *    TABLE is still possible, and has to be: migrate:fresh and a client rebuild
 *    both need it, and a DROP is not a silent edit of live history.
 *
 *    WHAT IS STILL TRUNCATABLE: this table itself. Nothing references
 *    unit_target_system_changes, so TRUNCATE on IT succeeds and takes the
 *    switch history with it - the policy history, which is what prices money,
 *    is the side that is protected. Closing this one too would mean a third
 *    table existing only to be pointed at, which is a cost with no reader;
 *    stated here so the next person knows it is a decision and not an
 *    oversight. The payout rows will reference the policy table as well,
 *    which only strengthens the side that already holds.
 *
 * ON DELETE / ON UPDATE are left RESTRICT (the default): a policy version is
 * never deleted and its id never changes, and if either were ever attempted the
 * right answer is to refuse, not to cascade into the audit.
 */
return new class extends Migration
{
    private const TABLE = 'unit_target_system_changes';

    private const PARENT = 'unit_target_policies';

    private const FOREIGN_KEY = 'fk_unit_target_system_changes_policy';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasTable(self::PARENT)) {
            throw new RuntimeException(
                self::TABLE . ' / ' . self::PARENT . ' are missing: 2026_09_18_040000 has not run, and this '
                . 'migration must not record itself as applied over a table that is not there.'
            );
        }

        if (! Schema::hasColumn(self::TABLE, 'policy_id')) {
            DB::statement('ALTER TABLE `' . self::TABLE . '` ADD COLUMN `policy_id` BIGINT UNSIGNED NULL');
        }

        if (! $this->foreignKeyExists()) {
            DB::statement(
                'ALTER TABLE `' . self::TABLE . '` ADD CONSTRAINT `' . self::FOREIGN_KEY . '` '
                . 'FOREIGN KEY (`policy_id`) REFERENCES `' . self::PARENT . '` (`id`)'
            );
        }

        // Verify, do not assume: the guarantee above is the constraint being
        // there, so a migration that recorded itself as run without it would be
        // a TRUNCATE nobody knows is possible.
        if (! $this->foreignKeyExists()) {
            throw new RuntimeException(
                'The ' . self::FOREIGN_KEY . ' constraint was not created; the policy history is still truncatable.'
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        if ($this->foreignKeyExists()) {
            DB::statement('ALTER TABLE `' . self::TABLE . '` DROP FOREIGN KEY `' . self::FOREIGN_KEY . '`');
        }

        if (Schema::hasColumn(self::TABLE, 'policy_id')) {
            DB::statement('ALTER TABLE `' . self::TABLE . '` DROP COLUMN `policy_id`');
        }
    }

    /**
     * SHOW CREATE TABLE, not information_schema.table_constraints: that view
     * opens EVERY schema on the server, so one unrelated broken database (a
     * leftover `#mysql50#...` directory, which a real machine has) makes the
     * check die with a 1102 that has nothing to do with this table. SHOW works
     * on the current database only.
     */
    private function foreignKeyExists(): bool
    {
        $ddl = (array) DB::selectOne('SHOW CREATE TABLE `' . self::TABLE . '`');

        return str_contains(implode("\n", array_map('strval', $ddl)), self::FOREIGN_KEY);
    }
};
