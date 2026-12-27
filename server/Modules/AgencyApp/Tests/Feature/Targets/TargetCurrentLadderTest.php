<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * `targets` becomes insert-only by GENERATION, not by row
 * (voice-room/meow-live-backend#154).
 *
 * WHY A GENERATION, NOT A ROW: unit_target_policies versions ONE setting, so
 * "the row in force" is a single answer. targets is a LADDER - N rows read
 * TOGETHER to bucket a diamond count into a tier - and there is no single
 * "row in force", only "the SET of rows in force". Copying UnitTargetPolicy's
 * per-row effective_from would let an edit that touches 9 of 10 tiers leave a
 * ladder split across two different "start" times, and every one of the
 * ~14 places that read the whole ladder live (RegularTarget, AgencySettings,
 * the admin grid, ...) would start seeing old and new tiers mixed with no way
 * to tell them apart. target_generations holds "when did this ladder version
 * start" exactly once per edit; every targets row of that edit points at it.
 *
 * These tests run against real MySQL (see RegressionTestCase) inside a rolled-back
 * transaction. Migrations 2026_09_23_010000/020000/030000 must already be
 * applied to the connection this suite targets.
 */
class TargetCurrentLadderTest extends RegressionTestCase
{
    use PurgesTargetsTable;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['targets', 'target_generations'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        // Defensive no-op in the normal case (see TargetLevelResequenceTest's
        // docblock for why this is safe under DatabaseTransactions and
        // PurgesTargetsTable is not used here).
        DB::table('targets')->delete();
        DB::table('target_generations')->delete();
    }

    private function baseRow(int $diamonds): array
    {
        return [
            'diamonds' => $diamonds,
            'usd' => 50,
            'agency_share' => 20,
            'db_percentage' => 10,
            'app_profit_percentage' => 20,
            'hours' => 0,
            'days' => 0,
            'moment' => '0',
            'reel' => '0',
        ];
    }

    public function test_current_ladder_is_empty_when_no_generation_has_ever_existed(): void
    {
        $this->assertTrue(Target::currentLadder()->isEmpty());
        $this->assertTrue(Target::currentLadder(Carbon::now()->addYear())->isEmpty());
    }

    public function test_current_ladder_returns_every_tier_of_the_latest_generation_ascending_by_diamonds(): void
    {
        TargetGeneration::startNew([
            $this->baseRow(500),
            $this->baseRow(100),
            $this->baseRow(300),
        ], Carbon::now()->subDay());

        $ladder = Target::currentLadder();

        $this->assertSame([100, 300, 500], $ladder->pluck('diamonds')->map(fn ($d) => (int) $d)->all());
    }

    /**
     * The retroactive-edit hole this whole migration exists to close: a
     * salary already accrued under generation 1 must keep reading generation
     * 1's numbers forever, even after generation 2 supersedes it - which is
     * exactly what T being the ACCRUAL instant (not "now") buys.
     */
    public function test_a_past_instant_still_sees_the_generation_that_was_in_force_then(): void
    {
        $accrualInstant = Carbon::parse('2026-01-10 12:00:00');

        TargetGeneration::startNew(
            [$this->baseRow(100)],
            Carbon::parse('2026-01-01 00:00:00')
        );

        TargetGeneration::startNew(
            [$this->baseRow(999)],
            Carbon::parse('2026-02-01 00:00:00')
        );

        $ladderAtAccrual = Target::currentLadder($accrualInstant);
        $ladderNow = Target::currentLadder(Carbon::parse('2026-03-01 00:00:00'));

        $this->assertSame([100], $ladderAtAccrual->pluck('diamonds')->map(fn ($d) => (int) $d)->all());
        $this->assertSame([999], $ladderNow->pluck('diamonds')->map(fn ($d) => (int) $d)->all());
    }

    public function test_current_ladder_ignores_a_generation_that_has_not_started_yet(): void
    {
        TargetGeneration::startNew([$this->baseRow(100)], Carbon::now()->subDay());
        TargetGeneration::startNew([$this->baseRow(777)], Carbon::now()->addDay());

        $this->assertSame(
            [100],
            Target::currentLadder()->pluck('diamonds')->map(fn ($d) => (int) $d)->all()
        );
    }

    public function test_an_existing_generation_can_never_be_updated_or_deleted_through_the_model(): void
    {
        $generation = TargetGeneration::startNew([$this->baseRow(100)], Carbon::now()->subDay());

        try {
            $generation->update(['effective_from' => Carbon::now()]);
            $this->fail('a target generation was updated');
        } catch (\DomainException) {
            // expected
        }

        try {
            $generation->delete();
            $this->fail('a target generation was deleted');
        } catch (\DomainException) {
            // expected
        }

        $this->assertNotNull(TargetGeneration::find($generation->id));
    }

    public function test_an_existing_generation_can_never_be_updated_or_deleted_through_the_query_builder(): void
    {
        $generation = TargetGeneration::startNew([$this->baseRow(100)], Carbon::now()->subDay());

        foreach ([
            'builder update' => fn () => TargetGeneration::query()->whereKey($generation->id)
                ->update(['effective_from' => Carbon::now()]),
            'raw delete' => fn () => DB::table('target_generations')->where('id', $generation->id)->delete(),
        ] as $case => $write) {
            try {
                $write();
                $this->fail("history was restated by a {$case}");
            } catch (QueryException) {
                // expected: SIGNAL SQLSTATE '45000' from the trigger
            }
        }

        $this->assertNotNull(DB::table('target_generations')->where('id', $generation->id)->first());
    }

    public function test_an_existing_target_row_can_never_be_updated_or_deleted_through_the_query_builder(): void
    {
        TargetGeneration::startNew([$this->baseRow(100)], Carbon::now()->subDay());
        $id = Target::currentLadder()->first()->id;

        foreach ([
            'builder update' => fn () => Target::query()->whereKey($id)->update(['diamonds' => 999]),
            'raw delete' => fn () => DB::table('targets')->where('id', $id)->delete(),
        ] as $case => $write) {
            try {
                $write();
                $this->fail("a tier row was restated by a {$case}");
            } catch (QueryException) {
                // expected: SIGNAL SQLSTATE '45000' from the trigger
            }
        }

        $row = DB::table('targets')->where('id', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame(100, (int) $row->diamonds);
    }

    /**
     * TRUNCATE is DDL: MySQL implicitly COMMITs before running it, win or
     * lose, so the fixture above survives past this test's own
     * DatabaseTransactions rollback regardless of the outcome - measured,
     * the next test class to touch `targets` inherited it as a "stray tier"
     * (the exact scenario DailyWindowIntegrityTest's setUp already defends
     * against). purgeTargetsTable() cleans it up explicitly for that reason;
     * relying on transaction rollback here would be a silent leak.
     */
    public function test_target_generations_cannot_be_truncated(): void
    {
        TargetGeneration::startNew([$this->baseRow(100)], Carbon::now()->subDay());

        try {
            try {
                DB::statement('TRUNCATE TABLE target_generations');
                $this->fail('target_generations was truncated');
            } catch (QueryException) {
                // expected: MySQL refuses to truncate a table a foreign key
                // names (targets.generation_id -> target_generations.id).
            }

            $this->assertSame(1, DB::table('target_generations')->count());
        } finally {
            $this->purgeTargetsTable();
        }
    }

    /**
     * A new generation's rows are numbered correctly at INSERT time
     * (TargetGeneration::startNew), never by a post-hoc UPDATE - the whole
     * point being that resequenceLevels() must never touch a generation's
     * rows again once they exist, or it would collide with the guard above.
     */
    public function test_a_new_generations_levels_are_correct_without_any_update(): void
    {
        $generation = TargetGeneration::startNew([
            $this->baseRow(500),
            $this->baseRow(100),
            $this->baseRow(300),
        ], Carbon::now()->subDay());

        $levels = Target::query()->where('generation_id', $generation->id)
            ->orderBy('diamonds')
            ->pluck('level')
            ->map(fn ($l) => (int) $l)
            ->all();

        $this->assertSame([1, 2, 3], $levels);
    }

    // ----------------------------------------------------- currentLadderQuery()

    /**
     * currentLadderQuery() exists because Collection (currentLadder()'s
     * return type) has no orderBy() - a caller that needs where()/orderBy()/
     * first() together on the current generation, not just where()/first()/
     * last(), needs a real query builder scoped the same way (#154 step 6).
     */
    public function test_current_ladder_query_is_chainable_with_where_and_order_by(): void
    {
        TargetGeneration::startNew([
            $this->baseRow(1000),
            $this->baseRow(2000),
            $this->baseRow(3000),
        ], Carbon::now()->subHour());

        $result = Target::currentLadderQuery()
            ->where('diamonds', '>', 1000)
            ->orderBy('diamonds', 'desc')
            ->first();

        $this->assertSame(3000, (int) $result->diamonds);
    }

    public function test_current_ladder_query_matches_no_row_when_no_generation_has_ever_existed(): void
    {
        $this->assertNull(Target::currentLadderQuery()->first());
        $this->assertNull(Target::currentLadderQuery(Carbon::now()->addYear())->first());
    }

    public function test_current_ladder_query_only_sees_the_latest_generation(): void
    {
        TargetGeneration::startNew([$this->baseRow(1000)], Carbon::now()->subHour());
        $latest = TargetGeneration::startNew([$this->baseRow(2000)], Carbon::now());

        $ids = Target::currentLadderQuery()->pluck('generation_id')->unique()->all();

        $this->assertSame([$latest->id], $ids);
    }
}
