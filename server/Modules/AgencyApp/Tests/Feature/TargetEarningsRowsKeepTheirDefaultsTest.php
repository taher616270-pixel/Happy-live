<?php

namespace Modules\AgencyApp\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Tests\TestCase;

/**
 * 2026_11_11_110000: a schema migrated under MySQL 8 strict mode had lost
 * the DEFAULT 0 of the money columns (a ->change() without ->default())
 * and never got the bd_commission_usd rename (the column had come out of
 * that same ->change() as `db`). Every writer that leaves a money column
 * out - the quiet-window row, the agency aggregate, the unit row - must
 * insert cleanly.
 */
class TargetEarningsRowsKeepTheirDefaultsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('the column defaults under test are MySQL\'s');
        }
    }

    public function test_the_money_columns_default_to_zero_and_the_bd_column_has_its_name(): void
    {
        $this->assertTrue(Schema::hasColumn('user_target_earnings', 'bd_commission_usd'));

        $row = UserTargetEarning::query()->create([
            'user_id' => 1, 'user_agency_id' => 0, 'month' => 9, 'year' => 2026, 'period_type' => 'monthly',
        ]);
        $fresh = DB::table('user_target_earnings')->where('id', $row->id)->first();
        foreach (['earning_usd', 'agency_earning_usd', 'cut_amount', 'app_profit', 'bd_commission_usd'] as $column) {
            $this->assertSame(0, bccomp((string) $fresh->{$column}, '0', 4), "{$column} defaults to 0");
        }

        $aggregate = AgencyTargetEarning::query()->create(['agency_id' => 0, 'month' => 9, 'year' => 2026]);
        $fresh = DB::table('agency_target_earnings')->where('id', $aggregate->id)->first();
        $this->assertSame(0, bccomp((string) $fresh->earning_usd, '0', 4));
        $this->assertSame(0, bccomp((string) $fresh->cut_amount, '0', 4));
    }
}
