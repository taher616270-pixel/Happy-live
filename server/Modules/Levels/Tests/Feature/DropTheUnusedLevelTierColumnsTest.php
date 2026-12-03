<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * level_tiers.created_by and updated_by are dropped (nothing fills or reads them); the id and the values of every row that holds one are saved to a file
 * first, and `down` puts the columns back with those values on the rows that are still there. DDL commits in MySQL, so this test does not run inside a
 * transaction: it puts the columns back with down() and empties them, runs up(), and leaves the database the way the migrations leave it (the columns gone).
 */
final class DropTheUnusedLevelTierColumnsTest extends TestCase
{
    private const MIGRATION = 'Database/Migrations/2026_11_04_120000_remove_created_by_and_updated_by_from_level_tiers.php';

    private const TYPE = 99;

    private string $storage;

    private string $backups;

    private function migration(): object
    {
        return require module_path('Levels', self::MIGRATION);
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->storage = $this->app->storagePath();
        $this->backups = sys_get_temp_dir() . '/level_tiers_audit_columns_' . uniqid();
        $this->app->useStoragePath($this->backups);

        DB::table('level_tiers')->where('type', self::TYPE)->delete();
        $this->migration()->down();
        DB::table('level_tiers')->update(['created_by' => null, 'updated_by' => null]);
    }

    protected function tearDown(): void
    {
        if (isset($this->backups)) {
            File::deleteDirectory($this->backups);
            DB::table('level_tiers')->where('type', self::TYPE)->delete();
            $this->migration()->up();
            $this->app->useStoragePath($this->storage);
            File::deleteDirectory($this->backups);
        }
        parent::tearDown();
    }

    private function tier(int $level, array $columns = []): int
    {
        return DB::table('level_tiers')->insertGetId($columns + ['type' => self::TYPE, 'level' => $level, 'exp' => $level * 10, 'img' => 'qa-drop-' . $level . '.png']);
    }

    /** @return list<string> the files the migration saved */
    private function files(): array
    {
        return File::glob($this->backups . '/app/backups/level-tiers-created-by-updated-by-*.json');
    }

    public function test_the_rows_that_hold_a_value_are_saved_to_a_file_and_then_the_columns_go(): void
    {
        $both = $this->tier(1, ['created_by' => 9, 'updated_by' => 11]);
        $one = $this->tier(2, ['created_by' => 5]);
        $none = $this->tier(3);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('level_tiers', 'created_by'));
        $this->assertFalse(Schema::hasColumn('level_tiers', 'updated_by'));
        $this->assertCount(1, $this->files());
        $this->assertEquals(
            [['id' => $both, 'created_by' => 9, 'updated_by' => 11], ['id' => $one, 'created_by' => 5, 'updated_by' => null]],
            json_decode(File::get($this->files()[0]), true),
            'the rows with a value, with both columns; the row with none is not in the file',
        );
        $this->assertSame(['qa-drop-1.png', 'qa-drop-2.png', 'qa-drop-3.png'], DB::table('level_tiers')->whereIn('id', [$both, $one, $none])->orderBy('level')->pluck('img')->all(), 'the live columns of the rows are untouched');
    }

    public function test_a_table_with_no_value_in_them_writes_no_file_and_up_runs_twice(): void
    {
        $this->tier(1);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('level_tiers', 'created_by'));
        $this->assertFalse(Schema::hasColumn('level_tiers', 'updated_by'));
        $this->assertSame([], $this->files(), 'nothing to save, no file');

        $this->migration()->up();
        $this->assertSame([], $this->files());
        $this->assertFalse(Schema::hasColumn('level_tiers', 'created_by'));
    }

    public function test_a_server_that_lost_one_of_the_columns_by_hand_keeps_what_it_has(): void
    {
        $row = $this->tier(1, ['created_by' => 4, 'updated_by' => 8]);
        Schema::table('level_tiers', fn ($table) => $table->dropColumn('updated_by'));

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('level_tiers', 'created_by'));
        $this->assertEquals([['id' => $row, 'created_by' => 4]], json_decode(File::get($this->files()[0]), true), 'only the column that was there');
    }

    public function test_down_puts_the_columns_back_empty_and_the_saved_values_on_the_rows_that_are_still_there(): void
    {
        $kept = $this->tier(1, ['created_by' => 9, 'updated_by' => 11]);
        $gone = $this->tier(2, ['created_by' => 5]);
        $this->migration()->up();
        $after = $this->tier(3);
        DB::table('level_tiers')->where('id', $gone)->delete();

        $this->migration()->down();

        $this->assertTrue(Schema::hasColumn('level_tiers', 'created_by'));
        $this->assertTrue(Schema::hasColumn('level_tiers', 'updated_by'));
        $row = DB::table('level_tiers')->where('id', $kept)->first();
        $this->assertSame([9, 11], [(int) $row->created_by, (int) $row->updated_by]);
        $this->assertFalse(DB::table('level_tiers')->where('id', $gone)->exists(), 'a row that was deleted is not brought back');
        $row = DB::table('level_tiers')->where('id', $after)->first();
        $this->assertSame([null, null], [$row->created_by, $row->updated_by], 'a row made after the drop has them empty');

        $this->migration()->down();
        $this->assertTrue(Schema::hasColumn('level_tiers', 'created_by'), 'down runs twice');
    }

    public function test_a_file_that_cannot_be_written_stops_the_migration_before_a_column_goes(): void
    {
        $this->tier(1, ['created_by' => 9]);
        File::ensureDirectoryExists($this->backups . '/app');
        File::put($this->backups . '/app/backups', 'a file where the folder of the backups should be');

        $stopped = false;
        try {
            $this->migration()->up();
        } catch (\Throwable) {
            $stopped = true;
        }

        $this->assertTrue($stopped, 'the migration went on without saving the values');
        $this->assertTrue(Schema::hasColumn('level_tiers', 'created_by'), 'nothing was dropped');
        $this->assertTrue(Schema::hasColumn('level_tiers', 'updated_by'));
        $this->assertSame(9, (int) DB::table('level_tiers')->where('type', self::TYPE)->value('created_by'));
    }
}
