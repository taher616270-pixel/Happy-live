<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\DailyPrize\Http\Services\DailyPrizeService;
use Tests\TestCase;

/**
 * The daily login cycle is a fixed week of 7 days, not as long as the number of prizes: the day moves on every day the user checks in, a day
 * with no prize is counted and pays nothing (the streak goes on), and after day 7 it is day 1 again.
 */
final class DailyPrizeCycleIsAFixedWeekTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function prize(int $week, int $order, int $coins): void
    {
        DB::table('daily_gifts')->insert(['type' => $week, 'order' => $order, 'gift_type' => 'coins', 'target' => (string) $coins, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function balance(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function claim(User $user)
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/receive-daily-prize');
    }

    public function test_one_prize_on_day_one_pays_once_a_week_and_the_counter_moves_through_the_other_six_days(): void
    {
        DB::table('daily_gifts')->delete();
        $this->prize(1, 1, 100);
        $user = User::factory()->create(['coin_balance' => 0, 'notification_id' => null]);
        Carbon::setTestNow(Carbon::parse('2026-11-01 10:00:00'));

        $this->claim($user)->assertOk();
        $this->assertSame(100, $this->balance($user));
        $this->assertSame(1, (int) DB::table('daily_gift_counts')->where('user_id', $user->id)->value('day_count'));

        for ($day = 2; $day <= 7; $day++) {
            Carbon::setTestNow(Carbon::now()->addHours(25));
            $this->claim($user)->assertOk();
            $this->assertSame(100, $this->balance($user), "day {$day} has no prize and pays nothing");
            $this->assertSame($day, (int) DB::table('daily_gift_counts')->where('user_id', $user->id)->value('day_count'), 'the counter moves on');
        }
        $this->assertSame(1, (int) DB::table('daily_user_gifts')->where('user_id', $user->id)->count(), 'only day 1 was recorded as received');

        Carbon::setTestNow(Carbon::now()->addHours(25));
        $this->claim($user)->assertOk();
        $this->assertSame(200, $this->balance($user), 'after day 7 the week starts again and day 1 pays');
        $this->assertSame(1, (int) DB::table('daily_gift_counts')->where('user_id', $user->id)->value('day_count'));
    }

    public function test_the_screen_goes_through_the_week_the_same_way(): void
    {
        DB::table('daily_gifts')->delete();
        $this->prize(1, 1, 100);
        $user = User::factory()->create(['coin_balance' => 0, 'notification_id' => null]);
        Carbon::setTestNow(Carbon::parse('2026-11-01 10:00:00'));
        $this->claim($user)->assertOk();
        Carbon::setTestNow(Carbon::now()->addHours(25));

        $data = $this->actingAs($user, 'sanctum')->getJson('/api/current-day')->assertOk()->json('data');

        $this->assertSame(2, $data['current_day'], 'the next day of the week is 2, not day 1 again');
        $this->assertFalse($data['is_received']);
        $this->assertEmpty($data['gift'][1]['gift'], 'and day 2 has no prize');
    }

    public function test_the_cycle_is_seven_days_and_grows_by_seven_for_each_week_the_admin_made(): void
    {
        DB::table('daily_gifts')->delete();
        $service = app(DailyPrizeService::class);
        $this->assertSame(7, $service->cycleLength(), 'no prize at all is still a week');

        $this->prize(1, 1, 100);
        $this->assertSame(7, $service->cycleLength(), 'one prize is still a week of 7 days');

        $this->prize(2, 3, 300);
        $this->assertSame(14, $service->cycleLength());
    }
}
