<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Banners\Services\BannerMarketplaceService;
use Modules\Banners\Entities\HomeCarousel;
use Tests\TestCase;

/**
 * Big numbers (owner rule 2026-11-16): what a country paid for a placement holds up to 9x10^15 and is read back whole; one coin more is refused.
 * The migration 2026_11_17_100000 widens the 32 bit column; DDL commits in MySQL, so nothing here runs in a transaction: the test puts the
 * table in the old shape, runs the migration, and leaves the column wide.
 */
final class BannerRequestCoinsHoldBigNumbersTest extends TestCase
{
    private const NAME = '2026_11_17_100000_banner_request_coins_hold_big_numbers';
    private const BACKUP = 'superadmin_banner_requests_backup_20261117';
    private const HUNDRED_BILLION = 100000000000;
    private const MAX = 9000000000000000;

    private array $made = [];

    private function migration(): object
    {
        return require base_path('Modules/Banners/Database/Migrations/' . self::NAME . '.php');
    }

    private function columnType(): string
    {
        return strtolower((string) DB::selectOne("SELECT DATA_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'superadmin_banner_requests' AND COLUMN_NAME = 'coins_deducted'")->t);
    }

    private function defaultOfColumn(): string
    {
        return (string) DB::selectOne("SELECT COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'superadmin_banner_requests' AND COLUMN_NAME = 'coins_deducted'")->d;
    }

    private function narrow(): void
    {
        DB::table('superadmin_banner_requests')->where('notes', 'like', 'qa-big-%')->delete();
        DB::statement('ALTER TABLE `superadmin_banner_requests` MODIFY `coins_deducted` INT NOT NULL DEFAULT 10');
        DB::statement('DROP TABLE IF EXISTS `' . self::BACKUP . '`');
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('superadmin_banner_requests')) {
            $this->markTestSkipped('needs the MySQL schema');
        }
        if (DB::table('superadmin_banner_requests')->where('notes', 'not like', 'qa-big-%')->exists()) {
            $this->markTestSkipped('the table holds rows that are not this test\'s; the old shape is not rebuilt over them');
        }
        $this->narrow();
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('superadmin_banner_requests')) {
            DB::table('superadmin_banner_requests')->where('notes', 'like', 'qa-big-%')->delete();
            DB::statement('DROP TABLE IF EXISTS `' . self::BACKUP . '`');
            $this->migration()->up();
        }
        foreach ($this->made as $id) {
            DB::table('home_carousels')->where('id', $id)->delete();
        }
        parent::tearDown();
    }

    private function requester(): int
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'big-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'BIG', 'type' => 'country', 'created_at' => now(), 'updated_at' => now()]);
        if (! DB::table('users')->where('id', $id)->exists()) {
            DB::table('users')->insert(['id' => $id, 'name' => 'BIG-FK', 'email' => 'big-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'uid' => (string) random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function banner(): int
    {
        $id = (int) HomeCarousel::create(['img' => 'banners/qa-big.webp', 'enable' => 1, 'type' => 'normal'])->id;
        $this->made[] = $id;

        return $id;
    }

    private function oldRow(int $coins): int
    {
        return (int) DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $this->requester(), 'home_carousel_id' => $this->banner(), 'coins_deducted' => $coins, 'status' => 'pending',
            'notes' => 'qa-big-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_column_is_32_bit_before_and_bigint_after_and_keeps_its_default(): void
    {
        $this->assertSame('int', $this->columnType(), 'the test begins on the old shape');

        $this->migration()->up();

        $this->assertSame('bigint', $this->columnType());
        $this->assertSame('10', $this->defaultOfColumn());
        $this->assertSame('NO', (string) DB::selectOne("SELECT IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'superadmin_banner_requests' AND COLUMN_NAME = 'coins_deducted'")->n, 'a request always records what was paid');
    }

    public function test_down_at_the_edge_of_32_bits(): void
    {
        $row = $this->oldRow(5);
        $this->migration()->up();

        DB::table('superadmin_banner_requests')->where('id', $row)->update(['coins_deducted' => 2147483647]);
        $this->migration()->down();
        $this->assertSame('int', $this->columnType(), '2147483647 still fits: the column narrows');
        $this->assertSame(2147483647, (int) DB::table('superadmin_banner_requests')->where('id', $row)->value('coins_deducted'));

        $this->migration()->up();
        DB::table('superadmin_banner_requests')->where('id', $row)->update(['coins_deducted' => 2147483648]);
        $this->migration()->down();
        $this->assertSame('bigint', $this->columnType(), '2147483648 does not fit: the column stays wide');
        $this->assertSame(2147483648, (int) DB::table('superadmin_banner_requests')->where('id', $row)->value('coins_deducted'));
    }

    public function test_a_row_of_the_old_shape_survives_and_is_kept_in_the_backup(): void
    {
        $row = $this->oldRow(2147483647);

        $this->migration()->up();

        $this->assertSame(2147483647, (int) DB::table('superadmin_banner_requests')->where('id', $row)->value('coins_deducted'));
        $this->assertTrue(Schema::hasTable(self::BACKUP));
        $this->assertSame(2147483647, (int) DB::table(self::BACKUP)->where('id', $row)->value('coins_deducted'));
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $row = $this->oldRow(77);
        $this->migration()->up();
        DB::table('superadmin_banner_requests')->where('id', $row)->update(['coins_deducted' => self::HUNDRED_BILLION]);

        $this->migration()->up();

        $this->assertSame('bigint', $this->columnType());
        $this->assertSame(self::HUNDRED_BILLION, (int) DB::table('superadmin_banner_requests')->where('id', $row)->value('coins_deducted'));
        $this->assertSame(77, (int) DB::table(self::BACKUP)->where('id', $row)->value('coins_deducted'), 'the backup keeps what the first run saw');
    }

    public function test_an_empty_table_makes_no_backup(): void
    {
        $this->migration()->up();

        $this->assertFalse(Schema::hasTable(self::BACKUP));
        $this->assertSame('bigint', $this->columnType());
    }

    public function test_down_narrows_only_when_every_value_fits(): void
    {
        $row = $this->oldRow(5);
        $this->migration()->up();

        $this->migration()->down();
        $this->assertSame('int', $this->columnType(), 'values that fit: the column goes back');
        $this->assertSame(5, (int) DB::table('superadmin_banner_requests')->where('id', $row)->value('coins_deducted'));

        $this->migration()->up();
        DB::table('superadmin_banner_requests')->where('id', $row)->update(['coins_deducted' => self::HUNDRED_BILLION]);
        $this->migration()->down();

        $this->assertSame('bigint', $this->columnType(), 'a value that does not fit keeps the column wide');
        $this->assertSame(self::HUNDRED_BILLION, (int) DB::table('superadmin_banner_requests')->where('id', $row)->value('coins_deducted'));
    }

    public function test_a_hundred_billion_and_the_maximum_are_filed_and_read_back_whole(): void
    {
        $this->migration()->up();
        $market = new BannerMarketplaceService();
        $by = $this->requester();

        foreach ([self::HUNDRED_BILLION, self::MAX] as $coins) {
            $id = $market->file($this->banner(), $by, 'BIG', 'qa-big-' . $coins, 1, $coins, 'country', 1);

            $this->assertSame($coins, (int) DB::table('superadmin_banner_requests')->where('id', $id)->value('coins_deducted'));
            $this->assertSame($coins, (int) \Modules\Banners\Entities\BannerRequest::findOrFail($id)->coins_deducted);
        }
    }

    public function test_one_coin_more_than_the_maximum_is_refused_and_nothing_is_filed(): void
    {
        $this->migration()->up();
        $by = $this->requester();
        $before = DB::table('superadmin_banner_requests')->count();

        foreach ([self::MAX + 1, -1] as $coins) {
            try {
                (new BannerMarketplaceService())->file($this->banner(), $by, 'BIG', 'qa-big-over', 1, $coins, 'country', 1);
                $this->fail('a payment of ' . $coins . ' was filed');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame($before, DB::table('superadmin_banner_requests')->count());
    }
}
