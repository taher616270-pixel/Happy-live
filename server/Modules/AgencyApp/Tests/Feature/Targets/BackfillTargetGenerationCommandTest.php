<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Entities\TargetGeneration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * appgo:backfill-target-generation (voice-room/meow-live-backend#154).
 *
 * UPDATED, adversarial review 2026-09-23: this command is no longer a
 * required deploy step - 2026_09_23_020000 now backfills every pre-existing
 * `targets` row to one generation itself, in the same migration that adds
 * the column (see that migration's docblock for why the previous split
 * between "migration" and "separate command" could not actually be deployed
 * at all). This command remains as a manual --apply fallback for the case
 * its own docblock now expects to be empty on every deploy - a `targets` row
 * that somehow ends up with generation_id NULL outside of that migration -
 * so these tests keep proving it still does exactly what it claims.
 *
 * NOT DatabaseTransactions. This command's entire reason to exist is the
 * window BEFORE 2026_09_23_030000's guard is armed - on this suite's own
 * connection that migration has already run, so the fixtures below (a bare
 * `targets` row with generation_id NULL) would be refused outright by the
 * BEFORE INSERT trigger the moment they were written. setUp() lifts the
 * three `targets` triggers for the DURATION OF EACH TEST and tearDown()
 * restores them by re-running the guard migration's own up() - the same
 * device PurgesTargetsTable uses, just held open across one test's body
 * instead of collapsed into a single purge-and-restore call, because this
 * suite needs to WRITE while unguarded, not just clear rows. DDL implicitly
 * COMMITs in MySQL, so DatabaseTransactions could not roll this back anyway;
 * cleanup here is an explicit DELETE in tearDown instead.
 */
class BackfillTargetGenerationCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['targets', 'target_generations'] as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn('targets', 'generation_id')) {
                $this->markTestSkipped('required table/column missing in the test DB.');
            }
        }

        foreach ([
            'targets_are_never_updated', 'targets_are_never_deleted', 'targets_require_a_generation',
            'target_generations_are_never_updated', 'target_generations_are_never_deleted',
        ] as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS `' . $trigger . '`');
        }
        if ($this->targetsForeignKeyExists()) {
            DB::statement('ALTER TABLE `targets` DROP FOREIGN KEY `fk_targets_generation_id`');
        }

        DB::table('targets')->delete();
        DB::table('target_generations')->delete();
    }

    protected function tearDown(): void
    {
        // Idempotent regardless of whether THIS test left the guard armed
        // (test_the_guard_migration_only_succeeds_after_this_command_runs
        // deliberately re-arms it mid-test) or not: drop unconditionally
        // first, so the DELETEs below never race a trigger that may or may
        // not still be there.
        foreach ([
            'targets_are_never_updated', 'targets_are_never_deleted', 'targets_require_a_generation',
            'target_generations_are_never_updated', 'target_generations_are_never_deleted',
        ] as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS `' . $trigger . '`');
        }
        if ($this->targetsForeignKeyExists()) {
            DB::statement('ALTER TABLE `targets` DROP FOREIGN KEY `fk_targets_generation_id`');
        }

        DB::table('targets')->delete();
        DB::table('target_generations')->delete();

        (require base_path(
            'Modules/AgencyApp/Database/Migrations/2026_09_23_030000_make_targets_insert_only_by_generation.php'
        ))->up();

        parent::tearDown();
    }

    private function targetsForeignKeyExists(): bool
    {
        $ddl = (array) DB::selectOne('SHOW CREATE TABLE `targets`');

        return str_contains(implode("\n", array_map('strval', $ddl)), 'fk_targets_generation_id');
    }

    private function insertLegacyRow(int $diamonds): int
    {
        return DB::table('targets')->insertGetId([
            'diamonds' => $diamonds, 'level' => 1, 'usd' => 40, 'agency_share' => 20,
            'db_percentage' => 10, 'app_profit_percentage' => 30, 'hours' => 0, 'days' => 0,
            'moment' => '0', 'reel' => '0', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_dry_run_reports_candidates_and_writes_nothing(): void
    {
        $id = $this->insertLegacyRow(1000);

        $this->artisan('appgo:backfill-target-generation')->assertExitCode(0);

        $this->assertNull(DB::table('targets')->where('id', $id)->value('generation_id'));
        $this->assertSame(0, TargetGeneration::query()->count());
    }

    public function test_apply_assigns_one_generation_to_every_null_row(): void
    {
        $a = $this->insertLegacyRow(1000);
        $b = $this->insertLegacyRow(2000);

        $this->artisan('appgo:backfill-target-generation', ['--apply' => true])->assertExitCode(0);

        $this->assertSame(1, TargetGeneration::query()->count(), 'exactly one generation for the whole pre-existing ladder');
        $generation = TargetGeneration::first();
        $this->assertSame('1970-01-01 00:00:00', $generation->effective_from->format('Y-m-d H:i:s'), 'a documented, conventional sentinel - not a real date');

        $this->assertSame($generation->id, DB::table('targets')->where('id', $a)->value('generation_id'));
        $this->assertSame($generation->id, DB::table('targets')->where('id', $b)->value('generation_id'));
        $this->assertSame(0, DB::table('targets')->whereNull('generation_id')->count());
    }

    public function test_a_second_apply_run_finds_nothing_left_to_do(): void
    {
        $this->insertLegacyRow(1000);
        $this->artisan('appgo:backfill-target-generation', ['--apply' => true])->assertExitCode(0);
        $before = TargetGeneration::query()->count();

        $this->artisan('appgo:backfill-target-generation', ['--apply' => true])->assertExitCode(0);

        $this->assertSame($before, TargetGeneration::query()->count(), 'idempotent: no second generation is created');
        $this->assertSame(0, DB::table('targets')->whereNull('generation_id')->count());
    }

    public function test_with_no_legacy_rows_it_is_a_no_op(): void
    {
        $this->artisan('appgo:backfill-target-generation', ['--apply' => true])->assertExitCode(0);

        $this->assertSame(0, TargetGeneration::query()->count());
    }

    /** The guard migration's own precondition - proven end to end, not just read. */
    public function test_the_guard_migration_only_succeeds_after_this_command_runs(): void
    {
        $this->insertLegacyRow(1000);

        try {
            (require base_path(
                'Modules/AgencyApp/Database/Migrations/2026_09_23_030000_make_targets_insert_only_by_generation.php'
            ))->up();
            $this->fail('the guard migration armed itself while a row had no generation_id');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('appgo:backfill-target-generation', $e->getMessage());
        }

        $this->artisan('appgo:backfill-target-generation', ['--apply' => true])->assertExitCode(0);

        // Does not throw now - re-armed here so tearDown's own up() call
        // (idempotent: DROP TRIGGER IF EXISTS / CREATE OR REPLACE-shaped)
        // finds it already in the state it wants.
        (require base_path(
            'Modules/AgencyApp/Database/Migrations/2026_09_23_030000_make_targets_insert_only_by_generation.php'
        ))->up();

        $this->assertTrue(true);
    }
}
