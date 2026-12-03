<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use App\Facades\RedisService;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\DailyPrize\Entities\DailyGiftCount;
use Modules\DailyPrize\Http\Controllers\Api\DailyGiftController;
use Tests\TestCase;

/**
 * The check-in streak (#316): a user who claims every day goes 1, 2, 3 ... A streak breaks only after a gap of more than 48 hours
 * since the last claim (one missed day is forgiven); the claim after a break pays day 1. Opening the screen never moves the streak.
 */
final class DailyPrizeStreakGraceTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function aUserWithADailyCycle(int $days = 5): User
    {
        RedisService::shouldReceive('get')->with('daily-gift-count')->andReturn($days);
        for ($d = 1; $d <= $days; $d++) {
            DB::table('daily_gifts')->insert(['type' => 1, 'order' => $d, 'gift_type' => 'coins', 'target' => $d * 100, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        $user = User::factory()->create(['coin_balance' => 0]);
        DB::table('users')->where('id', $user->id)->update(['new_gift' => 0]);
        Sanctum::actingAs($user);

        return $user;
    }

    private function claim(User $user): int
    {
        $controller = app(DailyGiftController::class);
        $controller->current_day();
        $controller->receive_daily_prize();

        return (int) DailyGiftCount::where('user_id', $user->id)->value('day_count');
    }

    public function test_a_user_who_claims_every_day_goes_one_two_three(): void
    {
        $user = $this->aUserWithADailyCycle();
        $days = [];
        for ($i = 0; $i < 3; $i++) {
            $days[] = $this->claim($user);
            Carbon::setTestNow(now()->addHours(25));
        }

        $this->assertSame([1, 2, 3], $days);
        $this->assertEquals(100 + 200 + 300, DB::table('users')->where('id', $user->id)->value('coin_balance'));
    }

    public function test_one_missed_day_is_forgiven_the_streak_goes_on(): void
    {
        $user = $this->aUserWithADailyCycle();
        $this->claim($user);
        Carbon::setTestNow(now()->addHours(25));
        $this->claim($user);

        Carbon::setTestNow(now()->addHours(47));

        $this->assertSame(3, $this->claim($user));
    }

    public function test_after_more_than_two_days_the_streak_restarts_and_pays_day_one(): void
    {
        $user = $this->aUserWithADailyCycle();
        $this->claim($user);
        Carbon::setTestNow(now()->addHours(25));
        $this->claim($user);
        $this->assertEquals(300, DB::table('users')->where('id', $user->id)->value('coin_balance'));

        Carbon::setTestNow(now()->addHours(49));

        $this->assertSame(1, $this->claim($user));
        $this->assertEquals(400, DB::table('users')->where('id', $user->id)->value('coin_balance'), 'the restart pays the gift of day 1 (100)');
    }

    public function test_the_calendar_of_a_broken_streak_shows_day_one(): void
    {
        $user = $this->aUserWithADailyCycle();
        $this->claim($user);
        Carbon::setTestNow(now()->addHours(60));

        $data = app(DailyGiftController::class)->current_day()->getData(true)['data'];

        $this->assertSame(1, $data['total_days']);
        $this->assertFalse($data['is_received']);
    }

    public function test_the_streak_reset_reads_the_row_under_its_lock_and_leaves_a_fresh_claim_alone(): void
    {
        $user = $this->aUserWithADailyCycle();
        $this->claim($user);
        Carbon::setTestNow(now()->addHours(60));

        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = strtolower($q->sql);
        });
        $this->assertTrue(app(\Modules\DailyPrize\Http\Services\DailyPrizeService::class)->reset($user->id));

        $locked = array_filter($queries, fn ($sql) => str_contains($sql, 'daily_gift_counts') && str_contains($sql, 'for update'));
        $this->assertNotEmpty($locked, 'the row is read FOR UPDATE: a claim cannot commit between the read and the write');

        // a claim that just committed is judged on the row as it is now, not on a stale copy: nothing is wiped
        $this->claim($user);
        $before = DB::table('daily_gift_counts')->where('user_id', $user->id)->value('last_active');
        $this->assertNotNull($before);
        $this->assertFalse(app(\Modules\DailyPrize\Http\Services\DailyPrizeService::class)->reset($user->id));
        $this->assertSame($before, DB::table('daily_gift_counts')->where('user_id', $user->id)->value('last_active'));
    }
}
