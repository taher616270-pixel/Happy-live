<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Features\MigrationScanner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Owner decision 2026-11-06: home_carousels.owner_id is dropped, the rows that hold a value copied first to home_carousels_backup_20261106.
 * DDL commits in MySQL, so nothing here runs in a transaction: the column is put back with down(), up() runs, and tearDown leaves the
 * database the way the migrations leave it (column gone, no backup table).
 */
final class DropTheBannerOwnerColumnTest extends TestCase
{
    private const NAME = '2026_11_06_300000_drop_the_dead_banner_owner_column';
    private const BACKUP = 'home_carousels_backup_20261106';

    private function migration(): object
    {
        return require base_path('Modules/Banners/Database/Migrations/' . self::NAME . '.php');
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Schema::dropIfExists(self::BACKUP);
        DB::table('home_carousels')->where('img', 'like', 'qa-owner-%')->delete();
    }

    protected function tearDown(): void
    {
        DB::table('home_carousels')->where('img', 'like', 'qa-owner-%')->delete();
        $this->migration()->up();
        Schema::dropIfExists(self::BACKUP);
        parent::tearDown();
    }

    private function row(string $name, ?int $owner): int
    {
        return DB::table('home_carousels')->insertGetId(['img' => "qa-owner-{$name}.webp", 'type' => 'normal', 'input' => 0, 'owner_id' => $owner]);
    }

    public function test_a_column_with_values_copies_only_the_rows_that_hold_one_then_goes(): void
    {
        $this->migration()->down();
        $this->assertTrue(Schema::hasColumn('home_carousels', 'owner_id'));
        $held = $this->row('held', 77);
        $other = $this->row('other', 5);
        $zero = $this->row('zero', 0);
        $null = $this->row('null', null);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('home_carousels', 'owner_id'));
        $this->assertSame([$held => 77, $other => 5], DB::table(self::BACKUP)->orderBy('id')->pluck('owner_id', 'id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(0, DB::table(self::BACKUP)->whereIn('id', [$zero, $null])->count(), '0 and null hold nothing');
        $this->assertSame('qa-owner-held.webp', DB::table('home_carousels')->where('id', $held)->value('img'), 'the row itself is untouched');
    }

    public function test_an_empty_column_goes_with_no_backup_table(): void
    {
        $this->migration()->down();
        $this->row('zero', 0);
        $this->row('null', null);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('home_carousels', 'owner_id'));
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }

    public function test_a_server_without_the_column_has_nothing_to_do(): void
    {
        $this->migration()->up();
        $this->assertFalse(Schema::hasColumn('home_carousels', 'owner_id'));

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('home_carousels', 'owner_id'));
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }

    public function test_two_runs_in_a_row_leave_the_same_backup(): void
    {
        $this->migration()->down();
        $held = $this->row('held', 91);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('home_carousels', 'owner_id'));
        $this->assertSame([$held => 91], DB::table(self::BACKUP)->pluck('owner_id', 'id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_the_column_stays_while_a_value_is_not_in_the_backup(): void
    {
        $this->migration()->down();
        $held = $this->row('held', 40);
        // a backup that already exists with another value for the same id: insertOrIgnore keeps it, the count does not match
        Schema::create(self::BACKUP, function ($t) {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('owner_id')->nullable();
        });
        DB::table(self::BACKUP)->insert(['id' => $held, 'owner_id' => 1]);

        $this->migration()->up();

        $this->assertTrue(Schema::hasColumn('home_carousels', 'owner_id'), 'the value is not safe: the column stays');
        $this->assertSame(40, (int) DB::table('home_carousels')->where('id', $held)->value('owner_id'));
    }

    public function test_the_drop_needs_the_legacy_list_and_is_on_it(): void
    {
        $source = (string) file_get_contents(base_path('Modules/Banners/Database/Migrations/' . self::NAME . '.php'));
        $this->assertNotNull(MigrationScanner::destructive(MigrationScanner::upSource($source)), 'the installer refuses a drop that is not on the list');

        $manifest = json_decode((string) file_get_contents(base_path('Modules/Banners/feature.json')), true);
        $this->assertContains(self::NAME . '.php', $manifest['slots']['data']['legacy_migrations']);
        $this->assertContains(self::BACKUP, array_column($manifest['slots']['data']['alters'], 'table'));
    }
}
