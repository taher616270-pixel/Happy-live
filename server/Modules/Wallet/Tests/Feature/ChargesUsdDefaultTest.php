<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `charges.usd` has the default 0: a charge written without a price is a free one (strict mode answered 1364 on a database built from scratch, where the
 * column came without it). The migration gives the default back where it is missing and touches no stored value.
 * DDL commits by itself, so the test cleans up what it wrote.
 */
class ChargesUsdDefaultTest extends TestCase
{
    private function row(): array
    {
        return ['charger_id' => 1, 'charger_type' => 'admin', 'user_id' => 1, 'user_type' => 'user', 'amount' => 5, 'created_at' => now(), 'updated_at' => now()];
    }

    private function default(): mixed
    {
        return DB::selectOne("SELECT COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'charges' AND COLUMN_NAME = 'usd'")->d;
    }

    private function migration(): object
    {
        return require base_path('Modules/Wallet/Database/Migrations/2026_11_26_100000_charges_usd_defaults_to_zero.php');
    }

    public function test_a_charge_without_usd_writes_zero_and_the_migration_restores_a_missing_default_without_touching_values(): void
    {
        $this->assertSame('strict', DB::selectOne("SELECT IF(@@SESSION.sql_mode LIKE '%STRICT_%', 'strict', 'loose') AS m")->m, 'the test needs strict mode, as the clients have');
        $kept = DB::table('charges')->insertGetId($this->row() + ['usd' => '12.50000000000000']);
        $made = [];
        try {
            DB::statement('ALTER TABLE `charges` ALTER COLUMN `usd` DROP DEFAULT');
            $this->assertNull($this->default());
            try {
                DB::table('charges')->insert($this->row());
                $this->fail('the broken shape did not fail: the test builds nothing');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertStringContainsString("doesn't have a default value", $e->getMessage());
            }

            $this->migration()->up();
            $this->migration()->up();

            $this->assertEquals(0, $this->default());
            $made[] = $id = DB::table('charges')->insertGetId($this->row());
            $this->assertEquals(0, DB::table('charges')->where('id', $id)->value('usd'));
            $this->assertEquals('12.5', rtrim(rtrim((string) DB::table('charges')->where('id', $kept)->value('usd'), '0'), '.') ?: '0');
            $this->assertSame('NO', DB::selectOne("SELECT IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'charges' AND COLUMN_NAME = 'usd'")->n);
        } finally {
            if ($this->default() === null) {
                $this->migration()->up();
            }
            DB::table('charges')->whereIn('id', array_merge($made, [$kept]))->delete();
        }
    }

    public function test_a_column_that_has_a_default_is_left_alone(): void
    {
        DB::statement('ALTER TABLE `charges` ALTER COLUMN `usd` SET DEFAULT 7');
        try {
            $this->migration()->up();
            $this->assertEquals(7, $this->default());
        } finally {
            DB::statement('ALTER TABLE `charges` ALTER COLUMN `usd` SET DEFAULT 0');
        }
    }
}
