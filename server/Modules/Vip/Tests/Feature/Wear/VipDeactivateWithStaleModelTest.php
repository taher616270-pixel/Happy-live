<?php

namespace Modules\Vip\Tests\Feature\Wear;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Tests\TestCase;

/**
 * The deterministic form of the VipMainSwitchRaceTest flake (#651): deactivateVip() was handed a UserVip read BEFORE a concurrent
 * activation committed (is_used 0 in memory, 1 in the table). update(['is_used' => 0]) on that model writes nothing (no dirty
 * attribute), so the VIP row stays ON while its items are taken off: "VIP on but not all of its items are".
 */
class VipDeactivateWithStaleModelTest extends TestCase
{
    use DatabaseTransactions;

    public function test_deactivating_a_vip_whose_model_is_stale_still_switches_the_row_off(): void
    {
        $user = (int) DB::table('users')->insertGetId(['name' => 'VDSM', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $level = (int) \Modules\Vip\Entities\OVip::create(['name' => 'QA-VDSM-' . uniqid(), 'level' => (int) DB::table('o_vips')->max('level') + random_int(1, 40), 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png'])->id;
        $vipId = (int) DB::table('users_vips')->insertGetId([
            'user_id' => $user, 'vip_id' => $level, 'expire' => time() + 864000, 'dash_user_id' => 0, 'is_used' => 0, 'num_used' => 1, 'using' => 1,
            'days' => 10, 'qty' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $stale = UserVip::findOrFail($vipId);                                   // read before the other process commits
        DB::table('users_vips')->where('id', $vipId)->update(['is_used' => 1]);   // the activation that won the race

        VipCommon::deactivateVip($stale);

        $this->assertSame(0, (int) DB::table('users_vips')->where('id', $vipId)->value('is_used'), 'the off switch must reach the table even if the model in hand was read before the VIP was switched on');
    }
}
