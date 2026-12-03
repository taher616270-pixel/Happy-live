<?php

namespace Modules\DailyPrize\Tests\Feature\Regression;

use App\Facades\RedisService;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\DailyPrize\Entities\DailyGiftCount;
use Modules\DailyPrize\Http\Controllers\Api\DailyGiftController;
use Modules\DailyPrize\Http\Services\DailyPrizeService;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#316: three distinct bugs in the daily-prize
 * feature, measured from reading the code per Sleem's card.
 */
class DailyPrizeCycleAndRaceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }
    }

    /** @var array<int, int> daily_gifts ids this test inserted, for cleanup - see seedDay(). */
    private array $seededDailyGiftIds = [];

    protected function tearDown(): void
    {
        // daily_gifts is a shared, unscoped catalog table (unlike users/
        // daily_gift_counts, which are naturally isolated per test by a
        // fresh user id) - no DatabaseTransactions here (the race test needs
        // real commits visible to a second connection, same reasoning as
        // AdminAbsoluteWritesTest), so this table must be cleaned by hand or
        // rows leak into every later test run.
        if (!empty($this->seededDailyGiftIds)) {
            DB::table('daily_gifts')->whereIn('id', $this->seededDailyGiftIds)->delete();
        }

        DailyGiftCount::flushEventListeners();
        DailyGiftCount::boot();
        Carbon::setTestNow();
        DB::setDefaultConnection('mysql');
        DB::purge('race');

        parent::tearDown();
    }

    private function seedDay(int $type, int $order, string $giftType, int $target): void
    {
        $this->seededDailyGiftIds[] = DB::table('daily_gifts')->insertGetId([
            'type' => $type,
            'order' => $order,
            'gift_type' => $giftType,
            'target' => $target,
            'expire' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * RED before the fix: getDayGift(28) returns day 7's gift (target 700),
     * not day 28's (target 2800) - `if ($day == 0) $day = 7;` hardcodes the
     * wraparound to a leftover 7-day cycle instead of the real cycle length.
     */
    public function test_the_last_day_of_a_full_cycle_pays_its_own_gift_not_day_seven(): void
    {
        RedisService::shouldReceive('get')->with('daily-gift-count')->andReturn(28);

        // day = (type-1)*7 + order. Day 7 = type 1, order 7. Day 28 = type 4, order 7.
        $this->seedDay(1, 7, 'coins', 700);
        $this->seedDay(4, 7, 'coins', 2800);

        $service = new DailyPrizeService();
        $gift = $service->getDayGift(28);

        $this->assertNotNull($gift, 'day 28 must resolve to a gift');
        $this->assertSame(
            2800,
            (int) $gift->target,
            "day 28 (the last day of a 28-day cycle) must pay its OWN gift (target 2800), not day 7's (700)"
        );
    }

    /**
     * RED before the fix: the OLD code re-read eligibility via THREE
     * separate DailyGiftCount queries (getCurrentDay()'s own read,
     * getCurrentDay()'s internal isNewDay() call, and receive_daily_prize()'s
     * own final isNewDay() call in its if-condition) before ever writing
     * anything - each one a fresh, independent SELECT. Injecting a fully
     * committed concurrent claim (a separate DB connection) right as the
     * FOURTH DailyGiftCount row is retrieved - the model object
     * receive_daily_prize()'s own eligibility check is about to use, already
     * hydrated with the stale 30-hours-ago value - reproduces exactly what a
     * genuinely concurrent second request landing at that instant would
     * leave behind: the old code's own eligibility variable was already
     * fixed in memory before the concurrent commit, so it evaluates a claim
     * as "still eligible" using data that is, in the database, no longer
     * true the instant its own write runs.
     */
    public function test_two_concurrent_claims_do_not_both_grant_the_prize(): void
    {
        $this->seedDay(1, 1, 'coins', 100);

        $user = User::factory()->create(['coin_balance' => 0]);
        DB::table('users')->where('id', $user->id)->update(['new_gift' => 0]);
        Sanctum::actingAs($user);

        // Eligible: a claim from 30 hours ago.
        DailyGiftCount::create([
            'user_id' => $user->id,
            'day_count' => 7,
            'last_active' => now()->subHours(30),
        ]);

        config(['database.connections.race' => config('database.connections.mysql')]);

        $callCount = 0;
        DailyGiftCount::retrieved(function ($model) use (&$callCount, $user) {
            if ((int) $model->user_id !== $user->id) {
                return;
            }
            $callCount++;
            if ($callCount !== 4) {
                return;
            }
            DailyGiftCount::flushEventListeners();

            // The concurrent claim: fully commits on a separate connection,
            // exactly what a second, truly parallel request would have done
            // by now.
            DB::connection('race')->table('daily_gift_counts')
                ->where('user_id', $user->id)
                ->update(['day_count' => 1, 'last_active' => now(), 'updated_at' => now()]);
            DB::connection('race')->table('users')->where('id', $user->id)->increment('coin_balance', 100);
            DB::connection('race')->table('daily_user_gifts')->insert([
                'user_id' => $user->id, 'gift_type' => 'coins', 'target' => 100,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        // Under the fix, this specific injection point (the old code's own
        // 4th, redundant DailyGiftCount read) is never reached at all - only
        // 2 reads happen before the atomic claim - so this run degenerates
        // into a single ordinary claim with nothing to race against. That is
        // exactly the point: the structural window this test reproduces on
        // the old code no longer exists. The dedicated, non-vacuous proof of
        // the fix's OWN correctness is
        // test_a_claim_inside_the_24_hour_window_is_refused_by_the_atomic_claim_itself()
        // below, which does not depend on hitting any particular read count.
        app(DailyGiftController::class)->receive_daily_prize();

        $this->assertSame(
            100,
            (int) DB::table('users')->where('id', $user->id)->value('coin_balance'),
            'the prize must not be granted twice - once by the injected concurrent claim, once by this request'
        );
        $this->assertSame(1, DB::table('daily_user_gifts')->where('user_id', $user->id)->count());
    }

    /**
     * Directly proves the fix's own mechanism, independent of the old
     * code's specific read pattern: a claim that lands inside the 24h
     * window - exactly the state ANY winning concurrent claim leaves
     * behind, by whatever timing - is refused by the atomic UPDATE's own
     * WHERE clause. No injection needed here: this is true by construction
     * for any request that reaches this state, which is the actual
     * invariant the fix relies on (see receive_daily_prize()'s own
     * comment on the claim UPDATE).
     */
    public function test_a_claim_inside_the_24_hour_window_is_refused_by_the_atomic_claim_itself(): void
    {
        RedisService::shouldReceive('get')->with('daily-gift-count')->andReturn(1);
        $this->seedDay(1, 1, 'coins', 100);

        $user = User::factory()->create(['coin_balance' => 0]);
        Sanctum::actingAs($user);

        DailyGiftCount::create([
            'user_id' => $user->id,
            'day_count' => 1,
            'last_active' => now(), // a claim that "just happened"
        ]);

        app(DailyGiftController::class)->receive_daily_prize();

        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('daily_user_gifts')->where('user_id', $user->id)->count());
    }

    /**
     * Measures Sleem's third suspicion directly: DailyPrizeService::reset()
     * fires on the exact same 24h boundary
     * (last_active + 24h <= now(), via isNewDay()) as the normal day
     * advance in getCurrentDay() - so calling current-day() (which the app
     * calls before every claim, to show the calendar) wipes day_count back
     * to 1 first, and getCurrentDay() then advances it by 1 - EVERY time,
     * not just when a day was actually missed. The user can never progress
     * past day 2.
     */
    public function test_the_calendar_screen_does_not_trap_progression_near_day_one(): void
    {
        RedisService::shouldReceive('get')->with('daily-gift-count')->andReturn(3);
        $this->seedDay(1, 1, 'coins', 100);
        $this->seedDay(1, 2, 'coins', 200);
        $this->seedDay(1, 3, 'coins', 300);

        $user = User::factory()->create(['coin_balance' => 0]);
        DB::table('users')->where('id', $user->id)->update(['new_gift' => 0]);
        Sanctum::actingAs($user);

        $controller = app(DailyGiftController::class);
        $daysClaimed = [];

        for ($i = 0; $i < 3; $i++) {
            $controller->current_day(); // the app's own calendar screen, called first
            $before = (int) (DailyGiftCount::where('user_id', $user->id)->value('day_count') ?? 0);
            $controller->receive_daily_prize();
            $after = (int) DailyGiftCount::where('user_id', $user->id)->value('day_count');
            $daysClaimed[] = $after;

            Carbon::setTestNow(now()->addHours(25));
        }

        $this->assertSame([1, 2, 3], $daysClaimed);
    }
}
