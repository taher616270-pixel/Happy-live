<?php

namespace Modules\Family\Tests\Feature\Migrations;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** the unused columns go only when every row has its values in the backup table, also when an earlier run stopped between the two */
class DropTheDeadFamilyColumnsTest extends TestCase
{
    private const DROP = '2026_10_21_090000_drop_the_dead_family_columns';

    private const BACKUP = 'family_levels_dead_columns_backup_20261021';

    private const COLUMNS = ['type', 'sort'];

    /** @var list<int> */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists(self::BACKUP);
        Schema::table('family_levels', function (Blueprint $table) {
            $table->unsignedTinyInteger('type')->nullable();
            $table->integer('sort')->default(0);
        });
    }

    protected function tearDown(): void
    {
        DB::table('family_levels')->whereIn('id', $this->made)->delete();
        $left = array_values(array_filter(self::COLUMNS, fn (string $column): bool => Schema::hasColumn('family_levels', $column)));
        if ($left !== []) {
            Schema::table('family_levels', fn (Blueprint $table) => $table->dropColumn($left));
        }
        Schema::dropIfExists(self::BACKUP);
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('Modules/Family/Database/Migrations/' . self::DROP . '.php');
    }

    private function level(int $type, int $sort): int
    {
        return $this->made[] = (int) DB::table('family_levels')->insertGetId([
            'name' => 'dead-' . uniqid(), 'exp' => random_int(100000, 999999), 'members' => 20, 'admins' => 2,
            'type' => $type, 'sort' => $sort, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** the table an earlier run created before its copy failed */
    private function backupTable(string $sortKind = 'integer'): void
    {
        Schema::create(self::BACKUP, function (Blueprint $table) use ($sortKind) {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedTinyInteger('type')->nullable();
            $table->{$sortKind}('sort')->nullable();
        });
    }

    /** @return array{0:int,1:int}|null */
    private function copyOf(int $id): ?array
    {
        $row = DB::table(self::BACKUP)->where('id', $id)->first();

        return $row === null ? null : [(int) $row->type, (int) $row->sort];
    }

    private function columnsAreThere(): bool
    {
        return Schema::hasColumns('family_levels', self::COLUMNS);
    }

    public function test_the_values_are_copied_before_the_columns_go_and_a_second_run_changes_nothing(): void
    {
        $id = $this->level(3, 7);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertFalse($this->columnsAreThere());
        $this->assertSame([3, 7], $this->copyOf($id));
    }

    public function test_an_empty_backup_left_by_a_failed_run_is_filled_before_the_columns_go(): void
    {
        $id = $this->level(3, 7);
        $this->backupTable();

        $this->migration()->up();

        $this->assertFalse($this->columnsAreThere());
        $this->assertSame([3, 7], $this->copyOf($id));
    }

    public function test_a_row_added_after_the_copy_is_copied_too_and_the_first_copy_stays_as_it_was(): void
    {
        $old = $this->level(3, 7);
        $new = $this->level(4, 8);
        $this->backupTable();
        DB::table(self::BACKUP)->insert(['id' => $old, 'type' => 1, 'sort' => 1]);

        $this->migration()->up();

        $this->assertFalse($this->columnsAreThere());
        $this->assertSame([1, 1], $this->copyOf($old), 'a copy that exists is not written over');
        $this->assertSame([4, 8], $this->copyOf($new));
    }

    public function test_a_copy_that_fails_again_leaves_the_columns_and_their_values(): void
    {
        $id = $this->level(3, 300);
        $this->backupTable('unsignedTinyInteger');   // 300 does not fit: the copy is refused every time

        try {
            $this->migration()->up();
            $this->fail('the migration must stop: the row has no copy');
        } catch (\Illuminate\Database\QueryException) {
        }

        $this->assertTrue($this->columnsAreThere());
        $this->assertSame(300, (int) DB::table('family_levels')->where('id', $id)->value('sort'));
    }

    public function test_a_row_written_while_the_copy_runs_stops_the_drop_and_the_next_run_completes_it(): void
    {
        $this->level(3, 7);
        $late = null;
        DB::listen(function (QueryExecuted $query) use (&$late) {
            if ($late === null && str_starts_with($query->sql, 'insert into `' . self::BACKUP . '`')) {
                $late = 0;
                $late = $this->level(5, 9);
            }
        });

        try {
            $this->migration()->up();
            $this->fail('the migration must stop: the late row has no copy');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString(self::BACKUP, $e->getMessage());
        }
        $this->assertIsInt($late);
        $this->assertTrue($this->columnsAreThere());

        $this->migration()->up();

        $this->assertFalse($this->columnsAreThere());
        $this->assertSame([5, 9], $this->copyOf($late));
    }

    public function test_down_puts_the_columns_back_with_their_values(): void
    {
        $id = $this->level(3, 7);
        $this->backupTable();
        $this->migration()->up();

        $this->migration()->down();

        $this->assertTrue($this->columnsAreThere());
        $row = DB::table('family_levels')->where('id', $id)->first();
        $this->assertSame([3, 7], [(int) $row->type, (int) $row->sort]);
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }
}
