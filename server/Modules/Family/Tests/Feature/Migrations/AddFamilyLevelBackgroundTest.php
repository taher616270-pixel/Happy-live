<?php

namespace Modules\Family\Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** the background column comes with every level row backed up first; a second run adds nothing and keeps the first copy; down takes only the column */
class AddFamilyLevelBackgroundTest extends TestCase
{
    private const FILE = '2026_11_16_120000_add_the_family_level_background';

    private const BACKUP = 'f_families__levels_backup_20261116';

    /** @var list<int> */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->migration()->down();   // the state before this migration: no bg_img column
        $this->assertFalse(Schema::hasColumn('family_levels', 'bg_img'));
    }

    protected function tearDown(): void
    {
        if ($this->made !== []) {
            if (Schema::hasTable(self::BACKUP)) {
                DB::table(self::BACKUP)->whereIn('id', $this->made)->delete();
            }
            DB::table('family_levels')->whereIn('id', $this->made)->delete();
        }
        $this->migration()->up();   // leave the schema as the suite expects it
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('Modules/Family/Database/Migrations/' . self::FILE . '.php');
    }

    private function level(string $name, int $exp): int
    {
        return $this->made[] = (int) DB::table('family_levels')->insertGetId([
            'name' => $name, 'img' => 'levels/' . $name . '.png', 'exp' => $exp, 'members' => 20, 'admins' => 2, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_up_backs_up_every_row_then_adds_the_column_and_a_second_run_adds_no_duplicate(): void
    {
        $a = $this->level('bga', 9_000_000_000_000_000);
        $b = $this->level('bgb', 5);

        $this->migration()->up();

        $this->assertTrue(Schema::hasColumn('family_levels', 'bg_img'));
        $rows = DB::table(self::BACKUP)->whereIn('id', [$a, $b])->orderBy('id')->get();
        $this->assertSame([$a, $b], $rows->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['bga', 'bgb'], $rows->pluck('name')->all());
        $this->assertSame(['levels/bga.png', 'levels/bgb.png'], $rows->pluck('img')->all());
        $this->assertSame([9_000_000_000_000_000, 5], $rows->pluck('exp')->map(fn ($e) => (int) $e)->all());

        DB::table('family_levels')->where('id', $a)->update(['exp' => 77, 'bg_img' => 'levels/bga-bg.png']);
        $c = $this->level('bgc', 8);

        $this->migration()->up();

        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $a)->count(), 'no duplicate row');
        $this->assertSame(9_000_000_000_000_000, (int) DB::table(self::BACKUP)->where('id', $a)->value('exp'), 'the first copy is kept as it was');
        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $c)->count(), 'a level made after the first run is copied by the second');
        $this->assertSame('levels/bga-bg.png', DB::table('family_levels')->where('id', $a)->value('bg_img'), 'the second run does not touch the column');
    }

    public function test_down_takes_the_column_and_leaves_the_backup(): void
    {
        $a = $this->level('bgd', 3);
        $this->migration()->up();

        $this->migration()->down();

        $this->assertFalse(Schema::hasColumn('family_levels', 'bg_img'));
        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $a)->count());
        $this->assertSame(1, DB::table('family_levels')->where('id', $a)->count());
    }
}
