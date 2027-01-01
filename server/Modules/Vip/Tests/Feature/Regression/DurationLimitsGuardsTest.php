<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Exceptions\InvalidDurationException;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Modules\Mall\Services\Wear\PackEligibility;
use Modules\Mall\Services\Wear\WearService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;

/**
 * #732: a duration is free but bounded by the column. These tests hold the guards that make that safe, each one with a
 * boundary it fails on (one more day / one more second): the purchase gate, the renewal horizon, the quantity gate, a VIP level
 * that is saved and then sold by the same limit, a VIP that starts late, and the unopened pack that holds its item.
 */
class DurationLimitsGuardsTest extends RegressionTestCase
{
    public function test_one_limit_for_every_duration(): void
    {
        $this->assertSame(\App\Support\DayCount::maxDays(), \App\Support\DayCount::maxDays());
        $this->assertSame(\App\Support\DayCount::horizon(), \App\Support\DayCount::horizon());
        $this->assertSame(28974, \App\Support\DayCount::MAX_DAYS, 'fixed: a product valid yesterday is valid today');
        $this->assertSame(4294967295, \App\Support\DayCount::horizon());
    }

    public function test_the_vip_purchase_gate_judges_days_times_quantity_on_the_limit(): void
    {
        $max = \Modules\Mall\Support\PackDuration::purchaseMaxDays();

        $this->assertTrue(\Modules\Vip\Support\VipDuration::vipPurchaseFits($max, 1));
        $this->assertFalse(\Modules\Vip\Support\VipDuration::vipPurchaseFits($max + 1, 1));
        $this->assertTrue(\Modules\Vip\Support\VipDuration::vipPurchaseFits(intdiv($max, 2), 2));
        $this->assertFalse(\Modules\Vip\Support\VipDuration::vipPurchaseFits(intdiv($max, 2) + 1, 2));
        $this->assertFalse(\Modules\Vip\Support\VipDuration::vipPurchaseFits(0, 1));
        $this->assertFalse(\Modules\Vip\Support\VipDuration::vipPurchaseFits('7.5', 1));

        $level = new OVip(['expire' => $max]);
        $this->assertNull(\Modules\Vip\Support\VipDuration::vipPurchaseRefusal($level, 1));
        $this->assertNotNull(\Modules\Vip\Support\VipDuration::vipPurchaseRefusal($level, 2), 'twice the limit would be granted less than paid');
        $this->assertNotNull(\Modules\Vip\Support\VipDuration::vipPurchaseRefusal(new OVip(['expire' => 0]), 1));
    }

    public function test_a_vip_level_that_can_be_saved_can_be_bought_and_one_that_cannot_be_bought_cannot_be_saved(): void
    {
        $max = \App\Support\DayCount::maxDays();

        $level = OVip::create(['name' => 'QA-732-MAX', 'level' => 900, 'price' => 100, 'expire' => $max, 'img' => 'x.png']);
        $this->assertSame($max, (int) $level->fresh()->expire);
        // #1274: the limit on what can be SAVED is fixed; what can be SOLD is also bounded by the days the column has left today
        $this->assertNull(\Modules\Vip\Support\VipDuration::vipPurchaseRefusal($level->fresh(), 1), 'saved at the fixed limit = the for-life product: sold, one unit, to the horizon');
        $this->assertNotNull(\Modules\Vip\Support\VipDuration::vipPurchaseRefusal($level->fresh(), 2));
        $this->assertNull(\Modules\Vip\Support\VipDuration::vipPurchaseRefusal(new OVip(['expire' => \Modules\Mall\Support\PackDuration::purchaseMaxDays()]), 1));
        $this->assertSame($max, \Modules\Vip\Support\VipDuration::vipDays($level->fresh()));

        $this->expectException(InvalidDurationException::class);
        OVip::create(['name' => 'QA-732-OVER', 'level' => 901, 'price' => 100, 'expire' => $max + 1, 'img' => 'x.png']);
    }

    public function test_the_quantity_gate_is_the_limit_for_the_whole_purchase(): void
    {
        $ware = new Ware(['expire' => 7]);
        $fits = intdiv(\Modules\Mall\Support\PackDuration::purchaseMaxDays(), 7);

        $this->assertTrue(\Modules\Mall\Support\PackDuration::wareQuantityFits($ware, 1));
        $this->assertTrue(\Modules\Mall\Support\PackDuration::wareQuantityFits($ware, $fits));
        $this->assertFalse(\Modules\Mall\Support\PackDuration::wareQuantityFits($ware, $fits + 1));
        $this->assertFalse(\Modules\Mall\Support\PackDuration::wareQuantityFits($ware, 0));
        $this->assertFalse(\Modules\Mall\Support\PackDuration::wareQuantityFits(new Ware(['expire' => 0]), 1), 'a product with no duration is not sold');
    }

    public function test_a_renewal_may_end_on_the_column_limit_and_not_one_second_past_it(): void
    {
        $now = time();
        $day = 86400;
        $horizon = \App\Support\DayCount::horizon();

        $this->assertSame($horizon, \Modules\Mall\Support\PackDuration::renewedExpire($horizon - 30 * $day, 30, 30, $now));
        $this->assertNull(\Modules\Mall\Support\PackDuration::renewedExpire($horizon - 30 * $day + 1, 30, 30, $now));
        $this->assertNull(\Modules\Mall\Support\PackDuration::renewedExpire($horizon - 10 * $day, 30, 30, $now));
        // not started: the days it holds plus the days bought count together
        $this->assertNotNull(\Modules\Mall\Support\PackDuration::renewedExpire(null, 10, 30, $now));
        $this->assertNull(\Modules\Mall\Support\PackDuration::renewedExpire(null, \App\Support\DayCount::maxDays() - 10, 30, $now));
        // a permanent card stays permanent, a finished one starts again from now
        $this->assertSame(0, \Modules\Mall\Support\PackDuration::renewedExpire(0, 30, 30, $now));
        $this->assertSame($now + 30 * $day, \Modules\Mall\Support\PackDuration::renewedExpire($now - $day, 30, 30, $now));
    }

    /** #1274: the purchase gate follows the days left to the column's last second, never the fixed typed limit alone */
    public function test_the_purchase_gates_use_the_days_the_column_still_has(): void
    {
        $today = \Modules\Mall\Support\PackDuration::purchaseMaxDays();

        $this->assertSame(min(\App\Support\DayCount::MAX_DAYS, intdiv(\App\Support\DayCount::horizon() - time(), 86400)), $today);
        $this->assertLessThan(\App\Support\DayCount::MAX_DAYS, $today);
        $this->assertTrue(\Modules\Vip\Support\VipDuration::vipPurchaseFits($today, 1));
        $this->assertFalse(\Modules\Vip\Support\VipDuration::vipPurchaseFits($today + 1, 1));
        $this->assertTrue(\Modules\Vip\Support\VipDuration::vipPurchaseFits(\App\Support\DayCount::maxDays(), 1), 'the for-life product: one unit, delivered to the horizon');
        $this->assertFalse(\Modules\Vip\Support\VipDuration::vipPurchaseFits(\App\Support\DayCount::maxDays(), 2));
        $this->assertFalse(\Modules\Vip\Support\VipDuration::vipPurchaseFits(\App\Support\DayCount::maxDays() - 1, 1), 'only the product kept AT the longest duration is the for-life one');
        $this->assertStringNotContainsString('smaller quantity', \Modules\Mall\Support\PackDuration::purchaseRefusalMessage(1));
        $this->assertStringContainsString('smaller quantity', \Modules\Mall\Support\PackDuration::purchaseRefusalMessage(2));
        $this->assertNotNull(\Modules\Vip\Support\VipDuration::vipPurchaseRefusal(new OVip(['expire' => $today + 1]), 1));
        $this->assertNull(\Modules\Vip\Support\VipDuration::vipPurchaseRefusal(new OVip(['expire' => $today]), 1));

        $ware = new Ware(['type' => 5, 'get_type' => 4, 'expire' => 1]);
        $this->assertTrue(\Modules\Mall\Support\PackDuration::wareQuantityFits($ware, $today));
        $this->assertFalse(\Modules\Mall\Support\PackDuration::wareQuantityFits($ware, $today + 1));
    }

    /** #1274 (WearService::grantAttributes): a privilege granted for the longest typed duration ends at the column's last second, never past it */
    public function test_a_panel_grant_of_a_privilege_for_the_longest_duration_is_clamped_to_the_column(): void
    {
        $privilege = WearService::SWITCHED_ON_AT_GRANT[0];

        $long = WearService::grantAttributes($privilege, \App\Support\DayCount::maxDays());
        $short = WearService::grantAttributes($privilege, 30);

        $this->assertSame(\App\Support\DayCount::horizon(), $long['expire'], 'the typed limit is longer than what the column holds today');
        $this->assertEqualsWithDelta(time() + 30 * 86400, $short['expire'], 5, 'a grant that fits is not touched');
        $this->assertSame([1, 1], [$long['is_used'], $long['using']]);
    }

    public function test_a_grant_that_would_end_past_the_column_is_clamped_to_its_last_second(): void
    {
        $max = \App\Support\DayCount::maxDays();
        $horizon = \App\Support\DayCount::horizon();

        Carbon::setTestNow(Carbon::createFromTimestamp($horizon - 100 * 86400));
        try {
            $this->assertSame($horizon, WearService::startingAttributes($max, false, 100)['expire'], 'ends on the last second the column holds, never past it');
            $this->assertSame($horizon - 86400, WearService::startingAttributes(99, false, 100)['expire'], 'a grant that fits is not touched');
            $this->assertSame($horizon, WearService::startingAttributes(100, false, 100)['expire'], 'exactly on the limit');
            $this->assertSame($horizon, WearService::startingAttributes(101, false, 100)['expire'], 'one day past it');
        } finally {
            Carbon::setTestNow();
        }
    }

    /** #1274: whatever the date, the longest duration anyone may type ends at the column's last second at the latest and never past it */
    public function test_the_longest_grant_stays_inside_the_column_on_every_date_from_now_to_the_last_year(): void
    {
        foreach (['2026-10-15', '2040-06-01', '2075-01-01', '2105-12-31'] as $date) {
            Carbon::setTestNow(Carbon::parse($date . ' 12:00:00', 'UTC'));
            try {
                $left = intdiv(\App\Support\DayCount::horizon() - now()->getTimestamp(), 86400);
                $end = WearService::startingAttributes(\App\Support\DayCount::maxDays(), false, 100)['expire'];

                $this->assertLessThanOrEqual(\App\Support\DayCount::horizon(), $end, "{$date}: the end passed the column");
                $this->assertSame(min(now()->getTimestamp() + \App\Support\DayCount::maxDays() * 86400, \App\Support\DayCount::horizon()), $end, "{$date}");
                $this->assertSame(\App\Support\DayCount::maxDays() > $left, $end === \App\Support\DayCount::horizon(), "{$date}: clamped exactly when the days typed do not fit");
            } finally {
                Carbon::setTestNow();
            }
        }
    }

    /** the review example: 3000 days bought, started 1700 days later - the old signed-INT wall of 2038 cut 580 paid days off */
    public function test_a_vip_that_starts_late_is_granted_every_paid_day(): void
    {
        $user = $this->makeUser();
        $level = OVip::create(['name' => 'QA-732-LATE', 'level' => 902, 'price' => 100, 'expire' => 3000, 'img' => 'x.png']);
        $row = UserVip::create([
            'type' => 0, 'sender_id' => 0, 'user_id' => $user->id, 'vip_id' => $level->id, 'expire' => null, 'days' => 3000, 'qty' => 1,
            'price' => 100, 'total' => 100, 'is_used' => 0, 'using' => 0, 'num_used' => 0,
        ]);

        $start = Carbon::now()->addDays(1700);
        Carbon::setTestNow($start);
        try {
            VipCommon::handleVipActivation($row->fresh());
        } finally {
            Carbon::setTestNow();
        }

        $expire = (int) DB::table('users_vips')->where('id', $row->id)->value('expire');
        $this->assertGreaterThan(2147483647, $expire, 'past the old 2038 wall');
        $this->assertEqualsWithDelta($start->timestamp + 3000 * 86400, $expire, 5, 'every paid day is granted');
    }

    /** owner decision (2026-10-09): a bought special id that was never opened stays held for its owner with no time limit; it goes back to the store after it is activated and its time is over */
    public function test_an_unopened_special_id_pack_holds_its_number_however_old_it_is_and_lets_go_when_its_time_is_over(): void
    {
        $user = $this->makeUser();
        $old = now()->subYears(40);
        $id = (int) DB::table('packs')->insertGetId([
            'user_id' => $user->id, 'type' => 25, 'get_type' => 4, 'target_id' => 0, 'num' => 1, 'days' => 30, 'expire' => null,
            'is_used' => 0, 'using' => 0, 'created_at' => $old, 'updated_at' => $old,
        ]);

        $this->assertTrue(Pack::stillHeld()->where('packs.id', $id)->exists(), 'forty years in the bag, still held');
        $pack = Pack::findOrFail($id);
        $this->assertTrue(PackEligibility::holdsItem($pack, true), 'it can be put on');
        $this->assertFalse(PackEligibility::holdsItem($pack, false), 'but it is not worn until it is opened');

        DB::table('packs')->where('id', $id)->update(['is_used' => 1, 'using' => 1, 'expire' => time() - 86400]);
        $this->assertFalse(Pack::stillHeld()->where('packs.id', $id)->exists(), 'activated and over: the number is back in the store');
    }
}
