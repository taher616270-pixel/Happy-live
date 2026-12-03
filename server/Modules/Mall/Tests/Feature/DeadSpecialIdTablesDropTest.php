<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * user_ware and special_id_frams: nothing reads or writes them, so the special id add-on drops them (owner 2026-10-21); a table that holds
 * rows is copied whole to <table>_backup_20261021 first.
 */
final class DeadSpecialIdTablesDropTest extends TestCase
{
    private const FILE = 'Modules/SpecialId/Database/Migrations/2026_10_21_100000_drop_the_dead_user_ware_and_special_id_frams_tables.php';

    private const TABLES = ['user_ware', 'special_id_frams'];

    protected function tearDown(): void
    {
        foreach (self::TABLES as $t) {
            Schema::dropIfExists($t);
            Schema::dropIfExists("{$t}_backup_20261021");
        }
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path(self::FILE);
    }

    private function recreate(): void
    {
        foreach (self::TABLES as $t) {
            Schema::dropIfExists($t);
            Schema::dropIfExists("{$t}_backup_20261021");
        }
        $this->migration()->down();
    }

    public function test_an_empty_table_is_dropped_without_a_backup(): void
    {
        $this->recreate();

        $this->migration()->up();

        foreach (self::TABLES as $t) {
            $this->assertFalse(Schema::hasTable($t), $t);
            $this->assertFalse(Schema::hasTable("{$t}_backup_20261021"), "{$t} had no rows");
        }
    }

    public function test_a_table_with_rows_keeps_every_row_in_its_backup(): void
    {
        $this->recreate();
        DB::table('special_id_frams')->insert([['title' => 'a', 'image' => 'x', 'color' => '#111'], ['title' => 'b', 'image' => null, 'color' => null]]);

        $this->migration()->up();

        $this->assertFalse(Schema::hasTable('special_id_frams'));
        $this->assertSame(['a', 'b'], DB::table('special_id_frams_backup_20261021')->orderBy('id')->pluck('title')->all());
        $this->assertFalse(Schema::hasTable('user_ware_backup_20261021'), 'the empty one gets none');
    }

    public function test_a_server_without_the_tables_is_fine_and_down_brings_them_back_empty(): void
    {
        foreach (self::TABLES as $t) {
            Schema::dropIfExists($t);
        }

        $this->migration()->up();
        $this->migration()->down();

        foreach (self::TABLES as $t) {
            $this->assertTrue(Schema::hasTable($t));
            $this->assertSame(0, DB::table($t)->count());
        }
    }
}
