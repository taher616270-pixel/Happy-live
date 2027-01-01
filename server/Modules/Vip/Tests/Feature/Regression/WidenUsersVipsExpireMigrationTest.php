<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\OVip;

/**
 * #732 / #758: migration 2026_10_09_170000 widens users_vips.expire from a signed INT (2038-01-19) to INT UNSIGNED (2106-02-07).
 * It must keep every stored value, be safe to run twice, and STOP on a negative end instead of letting a lenient engine turn it into
 * 0 (a VIP that never ends). The table is put back to the unsigned shape after each case (DDL commits, so nothing is left to roll back).
 */
class WidenUsersVipsExpireMigrationTest extends RegressionTestCase
{
    private const FILE = __DIR__ . '/../../../../../Modules/Vip/Database/Migrations/2026_10_09_170000_widen_users_vips_expire_to_unsigned.php';

    private array $ids = [];
    private ?string $savedSqlMode = null;

    protected function tearDown(): void
    {
        if ($this->savedSqlMode !== null) {
            DB::statement('SET SESSION sql_mode = ?', [$this->savedSqlMode]);
        }
        if ($this->ids !== []) {
            DB::table('users_vips')->whereIn('id', $this->ids)->delete();
        }
        DB::statement('ALTER TABLE `users_vips` MODIFY `expire` INT UNSIGNED NULL DEFAULT NULL');

        parent::tearDown();
    }

    private function columnType(): string
    {
        return strtolower((string) DB::selectOne(
            'SELECT COLUMN_TYPE AS ct FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['users_vips', 'expire']
        )->ct);
    }

    private function row(?int $expire): int
    {
        $user = $this->makeUser();
        $vip = OVip::create(['name' => 'QA-758-' . uniqid(), 'level' => random_int(1000, 9999), 'price' => 1, 'expire' => 30, 'img' => 'x.png']);
        $id = (int) DB::table('users_vips')->insertGetId([
            'type' => 0, 'sender_id' => 0, 'user_id' => $user->id, 'vip_id' => $vip->id, 'expire' => $expire, 'days' => 30, 'qty' => 1,
            'price' => 1, 'total' => 1, 'is_used' => 0, 'using' => 0, 'num_used' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->ids[] = $id;

        return $id;
    }

    private function migrate(): void
    {
        (require self::FILE)->up();
    }

    public function test_after_the_migration_the_column_takes_a_date_past_2038_and_old_values_are_unchanged(): void
    {
        DB::statement('ALTER TABLE `users_vips` MODIFY `expire` INT NULL DEFAULT NULL');
        $this->assertStringNotContainsString('unsigned', $this->columnType());
        $soon = $this->row(1900000000);
        $none = $this->row(null);
        $forever = $this->row(0);
        $edge = $this->row(2147483647);

        $this->migrate();

        $this->assertStringContainsString('unsigned', $this->columnType());
        $this->assertSame(1900000000, (int) DB::table('users_vips')->where('id', $soon)->value('expire'));
        $this->assertNull(DB::table('users_vips')->where('id', $none)->value('expire'));
        $this->assertSame(0, (int) DB::table('users_vips')->where('id', $forever)->value('expire'));
        $this->assertSame(2147483647, (int) DB::table('users_vips')->where('id', $edge)->value('expire'));

        $late = $this->row(4294967295);
        $this->assertSame(4294967295, (int) DB::table('users_vips')->where('id', $late)->value('expire'), 'past the old 2038 wall, to the last second of 2106');

        $this->migrate();   // twice is the same
        $this->assertStringContainsString('unsigned', $this->columnType());
        $this->assertSame(1900000000, (int) DB::table('users_vips')->where('id', $soon)->value('expire'));
    }

    public function test_a_negative_end_stops_the_migration_and_is_not_turned_into_zero(): void
    {
        // Non-strict on purpose: here a stored -5 would be turned into 0 (a permanent VIP) by the ALTER,
        // so only the migration's own check can stop it.
        $this->savedSqlMode = (string) DB::selectOne('SELECT @@sql_mode AS m')->m;
        DB::statement("SET SESSION sql_mode = ''");

        DB::statement('ALTER TABLE `users_vips` MODIFY `expire` INT NULL DEFAULT NULL');
        $bad = $this->row(-5);

        try {
            $this->migrate();
            $this->fail('the migration went on with a negative end');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('expire < 0', $e->getMessage());
        }

        $this->assertStringNotContainsString('unsigned', $this->columnType(), 'the column was left as it was');
        $this->assertSame(-5, (int) DB::table('users_vips')->where('id', $bad)->value('expire'), 'the value is not 0');
    }

    public function test_a_negative_end_is_refused_by_the_widened_column_under_strict_mode(): void
    {
        $mode = (string) DB::selectOne('SELECT @@sql_mode AS m')->m;
        if (stripos($mode, 'STRICT') === false) {
            $this->markTestSkipped('the connection is not strict');
        }

        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->row(-1);
    }
}
