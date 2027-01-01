<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;

/**
 * voice-room/meow-live-backend#420, last point of the review: activation clamps
 * a VIP to the 3650-day ceiling (for the admin and for old data), so a PURCHASE
 * whose days x qty passes it would take the whole price and hand back less.
 * Those purchases are refused before any coin moves; every purchase that is
 * accepted is granted in full - compared here on the users_vips row itself.
 */
class VipPurchaseNeverGrantsLessThanPaidTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\NeedsTables;

    private const START = 10000000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needsTheWallet();

        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();

        \App\Facades\RedisService::swap(new class {
            public function __call($method, $arguments)
            {
                return null;
            }
        });

        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function vip(int $days, int $price = 1000): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'name' => 'QA-420D-VIP', 'level' => ((int) DB::table('o_vips')->max('level')) + 1,
            'price' => $price, 'expire' => $days, 'img' => 'qa/vip.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    /** @return array<string, array{0: string, 1: array}> */
    private function routes(): array
    {
        return [
            'buyVip' => ['/api/vips/buyVip', ['type' => 0]],
        ];
    }

    public function test_a_purchase_that_would_pass_the_ceiling_is_refused_and_the_balance_is_untouched(): void
    {
        foreach ($this->routes() as $label => [$url, $extra]) {
            $buyer = $this->makeUser(['coin_balance' => self::START, 'type_user' => 0]);
            Sanctum::actingAs($buyer);
            $vipId = $this->vip(intdiv(\App\Support\DayCount::maxDays(), 2) + 1); // x 2 is past what the column can hold

            $response = $this->postJson($url, array_merge(['vip_id' => $vipId, 'qty' => 2], $extra));

            $this->assertSame(405, $response->getStatusCode(), "{$label}: " . substr((string) $response->getContent(), 0, 300));
            $this->assertSame(self::START, $this->balance($buyer->id), "{$label}: nothing may be charged for a purchase that is refused");
            $this->assertSame(0, DB::table('users_vips')->where('user_id', $buyer->id)->count(), "{$label}: no VIP row");
            $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count(), "{$label}: no ledger line either");
        }
    }

    /** #1274: the typed limit is fixed (28974) but a pack ends at the column's last second, which is nearer every day: what is sold today is what can be delivered today */
    public function test_the_longest_purchase_of_today_is_granted_in_full_and_the_fixed_limit_is_refused_before_any_coin_moves(): void
    {
        $today = \Modules\Mall\Support\PackDuration::purchaseMaxDays();
        $this->assertLessThan(\App\Support\DayCount::maxDays(), $today, 'the horizon is already nearer than the fixed limit: this is the case the gate exists for');

        foreach ($this->routes() as $label => [$url, $extra]) {
            $buyer = $this->makeUser(['coin_balance' => self::START, 'type_user' => 0]);
            Sanctum::actingAs($buyer);

            // one unit that passes the horizon is refused unless it is the for-life product (see the next test); two units of anything long are refused
            $response = $this->postJson($url, array_merge(['vip_id' => $this->vip($today + 1), 'qty' => 1], $extra))->assertStatus(405);
            $this->assertStringNotContainsString('smaller quantity', (string) $response->getContent(), 'a single unit cannot be fixed by buying fewer');
            $this->assertSame(self::START, $this->balance($buyer->id), "{$label}: refused, nothing charged");
            $response = $this->postJson($url, array_merge(['vip_id' => $this->vip($today), 'qty' => 2], $extra))->assertStatus(405);
            $this->assertStringContainsString('smaller quantity', (string) $response->getContent());
            $this->assertSame(self::START, $this->balance($buyer->id), "{$label}: two units past the horizon, nothing charged");

            $this->postJson($url, array_merge(['vip_id' => $this->vip($today), 'qty' => 1], $extra))->assertStatus(201);
            $row = UserVip::where('user_id', $buyer->id)->firstOrFail();
            VipCommon::handleVipActivation($row->fresh());

            $granted = ((int) DB::table('users_vips')->where('id', $row->id)->value('expire') - time()) / 86400;
            $this->assertGreaterThanOrEqual($today - 0.01, $granted, "{$label}: the longest purchase of today is delivered in full, not clamped short");
        }
    }

    /** #1274 (owner): the for-life product (kept at the longest duration) is sold ONE unit at a time and delivered to the column's last second */
    public function test_the_for_life_vip_sells_one_unit_to_the_horizon_and_two_units_are_refused_without_a_charge(): void
    {
        $max = \App\Support\DayCount::maxDays();

        foreach ($this->routes() as $label => [$url, $extra]) {
            $buyer = $this->makeUser(['coin_balance' => self::START, 'type_user' => 0]);
            Sanctum::actingAs($buyer);
            $vipId = $this->vip($max);

            $this->postJson($url, array_merge(['vip_id' => $vipId, 'qty' => 2], $extra))->assertStatus(405);
            $this->assertSame(self::START, $this->balance($buyer->id), "{$label}: two units, nothing charged");

            $this->postJson($url, array_merge(['vip_id' => $vipId, 'qty' => 1], $extra))->assertStatus(201);
            $this->assertSame(self::START - 1000, $this->balance($buyer->id), "{$label}: charged once");
            $row = UserVip::where('user_id', $buyer->id)->firstOrFail();
            VipCommon::handleVipActivation($row->fresh());

            $this->assertSame(\App\Support\DayCount::horizon(), (int) DB::table('users_vips')->where('id', $row->id)->value('expire'), "{$label}: delivered to the last second the column holds");
        }
    }

    public function test_every_accepted_purchase_is_granted_the_days_it_paid_for(): void
    {
        foreach ($this->routes() as $label => [$url, $extra]) {
            foreach ([[30, 1], [30, 12], [365, 10]] as [$perUnit, $qty]) { // 365 x 10 = exactly the ceiling
                $buyer = $this->makeUser(['coin_balance' => self::START, 'type_user' => 0]);
                Sanctum::actingAs($buyer);
                $vipId = $this->vip($perUnit);

                $this->postJson($url, array_merge(['vip_id' => $vipId, 'qty' => $qty], $extra))->assertStatus(201);

                $row = UserVip::where('user_id', $buyer->id)->firstOrFail();
                $paid = $perUnit * $qty;
                $this->assertSame($paid, (int) $row->days * (int) $row->qty, "{$label} {$perUnit}x{$qty}: the row records what was bought");
                $this->assertSame(1000 * $qty, self::START - $this->balance($buyer->id), "{$label} {$perUnit}x{$qty}: charged price x qty");

                VipCommon::handleVipActivation($row->fresh());

                $granted = ((int) DB::table('users_vips')->where('id', $row->id)->value('expire') - time()) / 86400;
                $this->assertEqualsWithDelta($paid, $granted, 0.01, "{$label} {$perUnit}x{$qty}: granted days must equal paid days");
            }
        }
    }

    public function test_the_admin_and_old_rows_are_still_clamped_not_refused(): void
    {
        $buyer = $this->makeUser();
        // #1274: the typed-days limit is fixed, the clock is not - a grant made today ends at the column's last second if that is sooner
        $max = min(\App\Support\DayCount::maxDays(), intdiv(\App\Support\DayCount::horizon() - time(), 86400));
        $vipId = $this->vip(365);
        $row = UserVip::create([
            'type' => 0, 'sender_id' => 0, 'user_id' => $buyer->id, 'vip_id' => $vipId, 'expire' => null, 'days' => $max, 'qty' => 12,
            'price' => 1000, 'total' => 12000, 'is_used' => 0, 'using' => 0, 'num_used' => 0,
        ]);

        VipCommon::handleVipActivation($row->fresh());

        $granted = ((int) DB::table('users_vips')->where('id', $row->id)->value('expire') - time()) / 86400;
        $this->assertGreaterThan($max - 2, $granted);
        $this->assertLessThanOrEqual($max + 2, $granted);
    }
}
