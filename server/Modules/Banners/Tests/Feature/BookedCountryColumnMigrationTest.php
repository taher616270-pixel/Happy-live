<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migration 2026_11_09_200000 replaces the yes/no `country_booked` by `booked_country_id`. DDL commits in MySQL, so nothing here runs in a transaction:
 * the test puts the table in the shape the first migration of 2.0.0 left it, runs the migration, and leaves the table in its final shape.
 */
final class BookedCountryColumnMigrationTest extends TestCase
{
    private const NAME = '2026_11_09_200000_record_which_country_booked_a_banner_row';

    private function migration(): object
    {
        return require base_path('Modules/Banners/Database/Migrations/' . self::NAME . '.php');
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('home_carousel_displays')) {
            $this->markTestSkipped('needs the MySQL schema');
        }
        DB::table('home_carousels')->where('img', 'like', 'qa-booked-%')->delete();
        $this->migration()->down();
        if (Schema::hasColumn('home_carousel_displays', 'booked_country_id')) {
            DB::statement('ALTER TABLE `home_carousel_displays` DROP COLUMN `booked_country_id`');
        }
    }

    protected function tearDown(): void
    {
        DB::table('home_carousels')->where('img', 'like', 'qa-booked-%')->delete();
        $this->migration()->up();
        parent::tearDown();
    }

    public function test_the_old_mark_goes_and_a_row_that_carried_it_becomes_nobodys(): void
    {
        $banner = DB::table('home_carousels')->insertGetId(['img' => 'qa-booked-1.webp', 'type' => 'normal', 'input' => 0]);
        $row = DB::table('home_carousel_displays')->insertGetId(['home_carousel_id' => $banner, 'display_type' => 'qa_strip_a', 'duration' => 5, 'duration_unit' => 'hours', 'status' => 1, 'country_booked' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(Schema::hasColumn('home_carousel_displays', 'country_booked'));

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('home_carousel_displays', 'country_booked'), 'one column is the reference');
        $this->assertTrue(Schema::hasColumn('home_carousel_displays', 'booked_country_id'));
        $this->assertNull(DB::table('home_carousel_displays')->where('id', $row)->value('booked_country_id'), 'a row with the old mark has no country: it is nobody\'s');
        $this->assertSame(1, DB::table('home_carousel_displays')->where('id', $row)->count(), 'no row is lost');
    }

    public function test_a_second_run_changes_nothing_and_down_brings_the_old_column_back_empty(): void
    {
        $this->migration()->up();
        $this->migration()->up();
        $this->assertTrue(Schema::hasColumn('home_carousel_displays', 'booked_country_id'));

        $this->migration()->down();

        $this->assertTrue(Schema::hasColumn('home_carousel_displays', 'country_booked'));
    }
}
