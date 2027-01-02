<?php

namespace Modules\Targets\Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Clear the unit target's insert-only tables, for the tests that cannot roll
 * their fixtures back.
 *
 * WHY THIS IS NEEDED AT ALL. A test that drives real concurrency has to COMMIT
 * its fixtures - twenty separate OS processes cannot see an open transaction -
 * so DatabaseTransactions is not available to it, and a policy version it
 * leaves behind is a row the next test finds in a table it expects to be empty
 * (measured: 13 failures in UnitTargetPolicyTest when the whole directory runs
 * in one process).
 *
 * WHY IT LOOKS LIKE THIS. unit_target_policies refuses DELETE at the database,
 * by trigger (2026_09_18_050000), which is the point of an insert-only history.
 * The only honest way to clear it is to take the guard off and put it straight
 * back by re-running the migration that created it. Dropping and creating a
 * trigger is DDL and implicitly commits any open transaction, so a class that
 * uses DatabaseTransactions must call this before the wrapping transaction
 * opens (see SetsUpUnitTargetPolicyCases::setUpTraits()), never from inside a
 * case. The restore is in a finally block: a test that dies half way through
 * must not leave the table unguarded for every test after it.
 */
trait PurgesUnitTargetPolicyTables
{
    protected function purgeUnitTargetPolicyTables(): void
    {
        try {
            foreach (['unit_target_policies_are_never_updated', 'unit_target_policies_are_never_deleted'] as $trigger) {
                DB::unprepared('DROP TRIGGER IF EXISTS `' . $trigger . '`');
            }

            // The audit rows name a policy by foreign key, so they go first.
            DB::table('unit_target_system_changes')->delete();
            DB::table('unit_target_policies')->delete();
        } finally {
            (require base_path('Modules/Targets/Database/Migrations/2026_09_18_050000_make_unit_target_policy_versions_immutable_in_the_database.php'))->up();
        }
    }
}
