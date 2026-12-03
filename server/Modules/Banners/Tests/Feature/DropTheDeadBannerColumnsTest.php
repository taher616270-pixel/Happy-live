<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Owner decision 2026-10-21: the dead columns of the banners tables are dropped, their values copied to <table>_backup_20261021 first when
 * the table has rows. DDL commits in MySQL, so this test does not run inside a transaction: it puts the dead columns back with down(), runs
 * up(), and leaves the database the way the migrations leave it (columns gone, no backup table).
 */
final class DropTheDeadBannerColumnsTest extends TestCase
{
    private const HC = 'home_carousels_backup_20261021';
    private const BN = 'banners_backup_20261021';

    private function migration(): object
    {
        return require base_path('Modules/Banners/Database/Migrations/2026_10_21_100000_drop_the_dead_banner_columns.php');
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Schema::dropIfExists(self::HC);
        Schema::dropIfExists(self::BN);
        DB::table('home_carousels')->where('img', 'like', 'qa-drop-%')->delete();
        DB::table('banners')->where('image_url', 'like', 'qa-drop-%')->delete();
    }

    protected function tearDown(): void
    {
        DB::table('home_carousels')->where('img', 'like', 'qa-drop-%')->delete();
        DB::table('banners')->where('image_url', 'like', 'qa-drop-%')->delete();
        $this->migration()->up();
        Schema::dropIfExists(self::HC);
        Schema::dropIfExists(self::BN);
        parent::tearDown();
    }

    public function test_empty_tables_lose_the_columns_with_no_backup_and_up_runs_twice(): void
    {
        $this->migration()->down();
        $this->assertTrue(Schema::hasColumn('home_carousels', 'display_at'));
        $this->assertTrue(Schema::hasColumn('banners', 'sort'));
        DB::table('home_carousels')->delete();
        DB::table('banners')->delete();

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('home_carousels', 'display_at'));
        $this->assertFalse(Schema::hasColumn('banners', 'created_by'));
        $this->assertFalse(Schema::hasTable(self::HC));
        $this->assertFalse(Schema::hasTable(self::BN));

        $this->migration()->up();
        $this->assertFalse(Schema::hasColumn('banners', 'sort'));
    }

    public function test_rows_are_copied_with_their_dead_values_before_the_columns_go(): void
    {
        $this->migration()->down();
        $carousel = DB::table('home_carousels')->insertGetId(['img' => 'qa-drop-1.webp', 'type' => 'normal', 'input' => 0, 'display_at' => '["live"]', 'display_live' => 1, 'contents' => 'old text', 'duration' => 7]);
        $banner = DB::table('banners')->insertGetId(['image_url' => 'qa-drop-2.webp', 'is_active' => 1, 'sort' => 4, 'created_by' => 9, 'updated_by' => 11]);

        $this->migration()->up();

        $hc = DB::table(self::HC)->where('id', $carousel)->first();
        $this->assertSame('["live"]', $hc->display_at);
        $this->assertSame(1, (int) $hc->display_live);
        $this->assertSame('old text', $hc->contents);
        $this->assertSame(7, (int) $hc->duration);
        $bn = DB::table(self::BN)->where('id', $banner)->first();
        $this->assertSame([4, 9, 11], [(int) $bn->sort, (int) $bn->created_by, (int) $bn->updated_by]);
        $this->assertFalse(Schema::hasColumn('home_carousels', 'duration'));
        $this->assertSame('qa-drop-2.webp', DB::table('banners')->where('id', $banner)->value('image_url'), 'the live columns of the row are untouched');
    }

    public function test_the_room_placement_value_is_kept_while_a_row_holds_it(): void
    {
        $this->migration()->down();
        $carousel = DB::table('home_carousels')->insertGetId(['img' => 'qa-drop-3.webp', 'type' => 'normal', 'input' => 0]);
        DB::table('home_carousel_displays')->insert(['home_carousel_id' => $carousel, 'display_type' => 'room', 'duration' => 0, 'duration_unit' => 'lifetime']);

        $this->migration()->up();

        $this->assertStringContainsString("'room'", (string) DB::selectOne("SHOW COLUMNS FROM home_carousel_displays WHERE Field = 'display_type'")->Type, 'a row uses it: the value stays');

        DB::table('home_carousel_displays')->where('home_carousel_id', $carousel)->delete();
        $this->migration()->up();
        $this->assertStringNotContainsString("'room'", (string) DB::selectOne("SHOW COLUMNS FROM home_carousel_displays WHERE Field = 'display_type'")->Type);
    }
}
