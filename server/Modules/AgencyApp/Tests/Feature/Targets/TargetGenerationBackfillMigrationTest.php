<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Entities\TargetGeneration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Tests\TestCase;

/**
 * 2026_09_23_020000_add_generation_id_to_targets_table now backfills every
 * pre-existing `targets` row itself (voice-room/meow-live-backend#154,
 * adversarial review 2026-09-23 - see that migration's docblock for why the
 * previous split between "migration" and a separate
 * `appgo:backfill-target-generation` command could never actually be
 * deployed). These tests exercise the corrected migration directly against a
 * schema shaped like a real pre-existing install: `targets` rows with
 * generation_id NULL, guard triggers lifted the way an install genuinely is
 * before 2026_09_23_030000 arms them.
 *
 * NOT DatabaseTransactions, same reason as BackfillTargetGenerationCommandTest:
 * DDL/trigger drops implicitly COMMIT in MySQL, so a wrapping transaction
 * could not roll any of this back. Cleanup is explicit in tearDown.
 */
class TargetGenerationBackfillMigrationTest extends TestCase
{
    use PurgesTargetsTable;

    protected function setUp(): void
    {
        parent::setUp();
        $this->purgeTargetsTable();
        $this->liftGuards();
    }

    protected function tearDown(): void
    {
        // A dropped target_generations table (the atomicity test) must exist
        // again before the guard migration's up() (called by purge) can run.
        if (!Schema::hasTable('target_generations')) {
            (require base_path(
                'Modules/AgencyApp/Database/Migrations/2026_09_23_010000_create_target_generations_table.php'
            ))->up();
            // that migration makes the table as it was in September; the columns later migrations added to it go back too, or the next
            // test class on this database (the levels page reads coin_rate of the generation) hits "Unknown column"
            (require base_path(
                'Modules/Targets/Database/Migrations/2026_11_18_200000_target_prices_keep_the_coin_price_they_were_split_at.php'
            ))->up();
        }

        $this->assertTrue(Schema::hasColumn('target_generations', 'coin_rate'), 'the table this class leaves behind has every column the schema gave it');
        $this->liftGuards();
        DB::table('targets')->delete();
        $this->purgeTargetsTable();
        parent::tearDown();
    }

    private function liftGuards(): void
    {
        foreach ([
            'targets_are_never_updated', 'targets_are_never_deleted', 'targets_require_a_generation',
            'target_generations_are_never_updated', 'target_generations_are_never_deleted',
        ] as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS `' . $trigger . '`');
        }
        if ($this->targetsFkExists()) {
            DB::statement('ALTER TABLE `targets` DROP FOREIGN KEY `fk_targets_generation_id`');
        }
    }

    private function targetsFkExists(): bool
    {
        $ddl = (array) DB::selectOne('SHOW CREATE TABLE `targets`');

        return str_contains(implode("\n", array_map('strval', $ddl)), 'fk_targets_generation_id');
    }

    private function insertLegacyRow(int $diamonds): int
    {
        return DB::table('targets')->insertGetId([
            'diamonds' => $diamonds, 'level' => 1, 'usd' => 40, 'agency_share' => 20,
            'db_percentage' => 10, 'app_profit_percentage' => 30, 'hours' => 0, 'days' => 0,
            'moment' => '0', 'reel' => '0', 'generation_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function runMigration020000(): void
    {
        (require base_path(
            'Modules/AgencyApp/Database/Migrations/2026_09_23_020000_add_generation_id_to_targets_table.php'
        ))->up();
    }

    public function test_it_assigns_one_generation_to_every_preexisting_null_row(): void
    {
        $a = $this->insertLegacyRow(1000);
        $b = $this->insertLegacyRow(2000);

        $this->runMigration020000();

        $this->assertSame(1, TargetGeneration::query()->count(), 'exactly one generation for the whole pre-existing ladder');
        $generation = TargetGeneration::first();
        $this->assertSame('1970-01-01 00:00:00', $generation->effective_from->format('Y-m-d H:i:s'));

        $this->assertSame($generation->id, DB::table('targets')->where('id', $a)->value('generation_id'));
        $this->assertSame($generation->id, DB::table('targets')->where('id', $b)->value('generation_id'));
        $this->assertSame(0, DB::table('targets')->whereNull('generation_id')->count());
    }

    public function test_the_guard_migration_passes_immediately_after_020000_with_no_separate_command(): void
    {
        $this->insertLegacyRow(1000);

        $this->runMigration020000();

        (require base_path(
            'Modules/AgencyApp/Database/Migrations/2026_09_23_030000_make_targets_insert_only_by_generation.php'
        ))->up();

        $this->assertTrue(true, 'the guard migration armed itself with zero extra steps');
    }

    public function test_running_it_twice_creates_no_second_generation(): void
    {
        $this->insertLegacyRow(1000);
        $this->runMigration020000();
        $before = TargetGeneration::query()->count();

        $this->runMigration020000();

        $this->assertSame($before, TargetGeneration::query()->count());
        $this->assertSame(0, DB::table('targets')->whereNull('generation_id')->count());
    }

    public function test_with_no_legacy_rows_it_creates_no_generation(): void
    {
        $this->runMigration020000();

        $this->assertSame(0, TargetGeneration::query()->count());
    }

    /**
     * PROOF: the DDL (ALTER TABLE, already committed by the time this runs)
     * and the backfill write are separate units. Forcing the write to fail
     * (target_generations missing) must leave every targets row exactly as
     * it was - never some rows assigned and some still NULL.
     */
    public function test_a_failed_backfill_write_leaves_no_row_partially_assigned(): void
    {
        $a = $this->insertLegacyRow(1000);
        $b = $this->insertLegacyRow(2000);

        Schema::dropIfExists('target_generations');

        try {
            $this->runMigration020000();
            $this->fail('expected the missing target_generations table to make the backfill write throw');
        } catch (\Throwable $e) {
            // expected - insertGetId against a table that does not exist.
        }

        $this->assertNull(DB::table('targets')->where('id', $a)->value('generation_id'));
        $this->assertNull(DB::table('targets')->where('id', $b)->value('generation_id'));
    }
}
