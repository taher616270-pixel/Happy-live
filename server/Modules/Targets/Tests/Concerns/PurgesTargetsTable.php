<?php

namespace Modules\Targets\Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Clear `targets` and `target_generations` for tests that need a blank
 * ladder between cases.
 *
 * Same device as PurgesUnitTargetPolicyTables, same reason: both tables are
 * guarded against DELETE at the database by trigger
 * (2026_09_23_030000_make_targets_insert_only_by_generation), which is the
 * point of an insert-only ladder. The only honest way to clear them between
 * tests is to take the guard off and put it straight back by re-running the
 * migration that created it. The restore is in a finally block: a test that
 * dies mid-purge must not leave the tables unguarded for every test after it.
 */
trait PurgesTargetsTable
{
    protected function purgeTargetsTable(): void
    {
        try {
            foreach ([
                'targets_are_never_updated',
                'targets_are_never_deleted',
                'target_generations_are_never_updated',
                'target_generations_are_never_deleted',
            ] as $trigger) {
                DB::unprepared('DROP TRIGGER IF EXISTS `' . $trigger . '`');
            }

            if ($this->targetsForeignKeyExists()) {
                DB::statement('ALTER TABLE `targets` DROP FOREIGN KEY `fk_targets_generation_id`');
            }

            // The child row (`targets`) goes first: it is the one that would
            // otherwise still name a generation about to disappear.
            DB::table('targets')->delete();
            DB::table('target_generations')->delete();
        } finally {
            (require base_path(
                'Modules/AgencyApp/Database/Migrations/2026_09_23_030000_make_targets_insert_only_by_generation.php'
            ))->up();
        }
    }

    private function targetsForeignKeyExists(): bool
    {
        $ddl = (array) DB::selectOne('SHOW CREATE TABLE `targets`');

        return str_contains(implode("\n", array_map('strval', $ddl)), 'fk_targets_generation_id');
    }
}
