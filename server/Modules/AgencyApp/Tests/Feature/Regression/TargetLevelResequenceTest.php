<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Target level fix - level always mirrors ascending diamond order.
 *
 * Target:
 *   Modules/AgencyApp/Entities/Target.php::resequenceLevels  (+ the saved/deleted hooks)
 *
 * Business rule: the lowest-diamond target is level 1, the next is level 2, and
 * so on. resequenceLevels() renumbers every target by ascending diamonds
 * (ties broken by id) using a query-builder update (no model events, so no
 * recursion). The saved & deleted hooks call it automatically - but ONLY
 * within one generation (#154): resequencing is scoped to the row's own
 * generation_id, never across generations, because crossing would UPDATE
 * rows the insert-only guard below refuses to touch.
 *
 * EVERY FIXTURE ROW BELOW CARRIES A REAL generation_id, never null.
 * 2026_09_23_030000's BEFORE INSERT trigger refuses generation_id IS NULL
 * outright (adversarial review, 2026-09-23: TargetController::store() was
 * measured inserting exactly such an orphan, invisible to
 * Target::currentLadder() and silently priced nobody) - so "a legacy,
 * ungenerationed row" can only ever describe data that predates that
 * trigger being armed at all, never a row a test - or anything else - can
 * insert on an install where it already is. There is therefore nothing left
 * to fix up under generation_id === null once 2026_09_23_030000 has
 * successfully run: resequenceLevels(null)'s whereNull() branch is
 * unreachable from this point forward by construction, not by convention.
 *
 * These tests run against real MySQL (see RegressionTestCase) inside a transaction
 * DatabaseTransactions rolls back after every test, so `targets` and
 * `target_generations` are already empty when setUp() runs and the DELETEs
 * below are a defensive no-op, not a guard bypass - a DELETE matching zero
 * rows never fires a FOR EACH ROW trigger. Deliberately NOT replaced with
 * PurgesTargetsTable: that trait drops the triggers via DDL, and DDL
 * implicitly COMMITs in MySQL - it would end this test's transaction early
 * and leak every fixture row past teardown, which is a worse bug than the one
 * it would be working around. PurgesTargetsTable is for tests that cannot use
 * DatabaseTransactions at all (real concurrency, separate processes) - see
 * its own docblock.
 */
class TargetLevelResequenceTest extends RegressionTestCase
{
    private int $generationId;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['targets', 'target_generations'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }
        // Fully control the row set (rolled back on teardown by DatabaseTransactions).
        DB::table('targets')->delete();
        DB::table('target_generations')->delete();

        $this->generationId = TargetGeneration::create(['effective_from' => now()->subDay()])->id;
    }

    private function insertTarget(int $diamonds, int $level): int
    {
        // DB-level insert: does NOT fire the saved hook, so the wrong `level`
        // persists until an explicit resequence is triggered. generation_id
        // is real (see the class docblock) - the BEFORE INSERT trigger
        // refuses NULL outright.
        return DB::table('targets')->insertGetId([
            'generation_id' => $this->generationId,
            'diamonds'   => $diamonds,
            'level'      => $level,
            'moment'     => '0',
            'reel'       => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function levelOf(int $id): int
    {
        return (int) DB::table('targets')->where('id', $id)->value('level');
    }

    // ---- superseded by the insert-only guard (#154) ------------------------
    //
    // resequenceLevels() renumbers by UPDATE, and 2026_09_23_030000's BEFORE
    // UPDATE trigger refuses EVERY update to an existing `targets` row - not
    // only across generations, which is all the scoping added to
    // resequenceLevels() itself defends against. A pre-existing row inserted
    // with the wrong level (below the model layer, as every fixture here
    // does) can therefore never be corrected in place again: the four tests
    // this replaced asserted exactly that correction, which is now
    // structurally impossible, the same way the two tests below it already
    // were. TargetGeneration::startNew() is what took over the job instead -
    // see TargetCurrentLadderTest::test_a_new_generations_levels_are_correct_without_any_update -
    // levels are right the moment a generation's rows are INSERTED, so
    // nothing ever needs resequencing after the fact again.

    public function test_resequence_can_no_longer_correct_a_pre_existing_wrong_level(): void
    {
        // Deliberately scrambled level vs diamonds, inserted below the model
        // layer exactly as production data from before this migration is.
        $d300 = $this->insertTarget(300, 1);
        $this->insertTarget(100, 2);

        try {
            Target::resequenceLevels($this->generationId);
            $this->fail('a pre-existing target row was renumbered by an UPDATE');
        } catch (\Illuminate\Database\QueryException) {
            // expected: SIGNAL SQLSTATE '45000' from targets_are_never_updated
        }

        $this->assertSame(1, $this->levelOf($d300), 'the wrong level was left exactly as it was, not corrected.');
    }

    public function test_saved_hook_can_no_longer_renumber_pre_existing_rows_on_create(): void
    {
        // Pre-existing rows carry WRONG levels (inserted below the model layer).
        $d100 = $this->insertTarget(100, 5);

        // Creating a new target through Eloquent fires saved() => resequence,
        // which now has to UPDATE $d100's level and is refused. The INSERT
        // itself succeeds (a real generation_id is supplied) - it is the
        // resequence afterward that hits the guard.
        try {
            Target::create([
                'generation_id' => $this->generationId,
                'diamonds' => 200, 'level' => 0, 'moment' => '0', 'reel' => '0',
            ]);
            $this->fail('creating a target renumbered a pre-existing row');
        } catch (\Illuminate\Database\QueryException) {
            // expected: SIGNAL SQLSTATE '45000' from targets_are_never_updated
        }

        $this->assertSame(5, $this->levelOf($d100), 'the pre-existing row was left untouched, not renumbered.');
    }

    // Raising an existing tier's diamonds in place, or deleting one, used to
    // trigger a live resequence. Both are now an UPDATE / DELETE on an
    // existing `targets` row, which 2026_09_23_030000's BEFORE UPDATE/DELETE
    // triggers refuse outright - editing the ladder is a new generation, not
    // a mutation of the one a host may already have been priced against.

    public function test_an_existing_target_can_never_be_updated_in_place(): void
    {
        $id = $this->insertTarget(100, 1);
        $model = Target::find($id);
        $model->diamonds = 999;

        try {
            $model->save();
            $this->fail('an existing target row was updated in place');
        } catch (\Illuminate\Database\QueryException) {
            // expected: SIGNAL SQLSTATE '45000' from targets_are_never_updated
        }

        $this->assertSame(100, (int) DB::table('targets')->where('id', $id)->value('diamonds'));
    }

    public function test_an_existing_target_can_never_be_deleted(): void
    {
        $id = $this->insertTarget(100, 1);

        try {
            Target::find($id)->delete();
            $this->fail('an existing target row was deleted');
        } catch (\Illuminate\Database\QueryException) {
            // expected: SIGNAL SQLSTATE '45000' from targets_are_never_deleted
        }

        $this->assertNotNull(DB::table('targets')->where('id', $id)->first());
    }

    /** The structural guard the class docblock describes - proven directly. */
    public function test_a_target_row_can_never_be_inserted_without_a_generation(): void
    {
        try {
            DB::table('targets')->insert([
                'diamonds' => 100, 'level' => 1, 'moment' => '0', 'reel' => '0',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->fail('a target row was inserted with no generation_id');
        } catch (\Illuminate\Database\QueryException) {
            // expected: SIGNAL SQLSTATE '45000' from targets_require_a_generation
        }

        $this->assertSame(0, DB::table('targets')->where('diamonds', 100)->count());
    }
}
