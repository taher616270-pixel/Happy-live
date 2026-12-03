<?php

namespace Modules\DailyPrize\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Facades\RedisService;
use App\Models\User;
use App\Support\FeatureCalls;
use Modules\DailyPrize\Entities\DailyGift;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\DailyPrize\Http\Services\DailyPrizeService;

/**
 * Money guards for Modules/DailyPrize — the "one prize per 24 hours" streak
 * (Modules/DailyPrize/Http/Controllers/Api/DailyGiftController.php and
 *  Modules/DailyPrize/Http/Services/DailyPrizeService.php).
 *
 * The prize is real coins credited straight to users.coin_balance, and the ONLY thing
 * rationing it is daily_gift_counts.last_active: receive_daily_prize() refuses
 * when isNewDay() is false. Anything that clears last_active hands out the
 * prize again. The module had zero test coverage.
 *
 * `dailyGiftsCount()` reads Redis; these tests swap the RedisService facade so
 * the guard runs offline and the cycle length is fixed at 28 days.
 */
class DailyPrizeClaimWindowTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['daily_gifts', 'daily_gift_counts', 'daily_user_gifts'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        RedisService::swap(new class {
            public function get($key)
            {
                return $key === 'daily-gift-count' ? 28 : null;
            }

            public function update($key, $value) {}

            public function __call($name, $arguments)
            {
                return null;
            }
        });
    }

    private function makeClaimer(int $balance = 0): User
    {
        return $this->makeUser(['coin_balance' => $balance, 'notification_id' => null]);
    }

    /** day = (type - 1) * 7 + order, which is how getDayGift() addresses them. */
    private function makeGift(int $type, int $order, int $coins): int
    {
        return DB::table('daily_gifts')->insertGetId([
            'type'       => $type,
            'order'      => $order,
            'gift_type'  => 'coins',
            'target'     => (string) $coins,
            'expire'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedFirstWeek(): void
    {
        $this->makeGift(1, 1, 100);
        $this->makeGift(1, 2, 200);
        $this->makeGift(1, 3, 300);
    }

    private function balanceOf(int $userId): float
    {
        return (float) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function claim(User $user)
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/receive-daily-prize');
    }

    private function openScreen(User $user)
    {
        return $this->actingAs($user, 'sanctum')->getJson('/api/current-day');
    }

    // ---------------------------------------------------------------- happy path

    public function test_the_first_claim_credits_the_day_one_prize(): void
    {
        $this->seedFirstWeek();
        $user = $this->makeClaimer(0);

        $this->claim($user)->assertOk();

        $this->assertSame(100.0, $this->balanceOf($user->id), 'Day 1 of the streak pays the day-1 prize.');
        $this->assertSame(1, (int) DB::table('daily_user_gifts')->where('user_id', $user->id)->count());
    }

    public function test_claiming_twice_in_a_row_pays_only_once(): void
    {
        $this->seedFirstWeek();
        $user = $this->makeClaimer(0);

        $this->claim($user);
        $this->claim($user);

        $this->assertSame(
            100.0,
            $this->balanceOf($user->id),
            'The 24-hour window must refuse the immediate second claim.'
        );
        $this->assertSame(
            1,
            (int) DB::table('daily_user_gifts')->where('user_id', $user->id)->count(),
            'Only one prize may be recorded inside one 24-hour window.'
        );
    }

    public function test_the_streak_advances_to_the_next_prize_after_the_window_passes(): void
    {
        $this->seedFirstWeek();
        $user = $this->makeClaimer(0);

        $this->claim($user);

        DB::table('daily_gift_counts')->where('user_id', $user->id)
            ->update(['last_active' => now()->subHours(25)]);

        $this->claim($user);

        $this->assertSame(
            300.0,
            $this->balanceOf($user->id),
            'A day later the streak pays day 2 (100 + 200), not day 1 again.'
        );
        $this->assertSame(2, (int) DB::table('daily_gift_counts')->where('user_id', $user->id)->value('day_count'));
    }

    // ------------------------------------------------- the gate that never closes

    /**
     * BUG (open): DailyGiftController::current_day() opens with
     *
     *     (new DailyPrizeService())->reset(
     *         Carbon::createFromTimestamp($user->real_online_time), $user->id
     *     );
     *
     * and `users` has no `real_online_time` column — it has `online` and
     * `online_time`. The attribute is therefore always null,
     * Carbon::createFromTimestamp(null) is 1970-01-01, and reset()'s
     * "has this user been away for a day?" test (lastActive + 24h < now + 5min)
     * is true for every user on every request.
     *
     * reset() then sets day_count = 1 and last_active = NULL — and last_active
     * is the entire 24-hour ration. Opening the prize screen therefore re-arms
     * the claim button.
     *
     * FAILS until the reset reads a column that exists.
     */
    public function test_the_reset_does_not_read_a_column_off_the_user_at_all(): void
    {
        // Fixed 2026-09-07. The controller used to hand reset() a Carbon built
        // from $user->real_online_time - a column `users` does not have. The
        // attribute was null, Carbon read 1970, and "has this user been away a
        // day?" was true on every request.
        //
        // The streak's clock is now the streak's own last_active: the field
        // reset() clears, and the field the claim guard compares against. There
        // is no user column in the path to get wrong.
        $this->assertFalse(
            Schema::hasColumn('users', 'real_online_time'),
            'A real_online_time column now exists. If the reset is meant to read it, '
            . 'say so deliberately - it used to read it while it did not exist.'
        );

        $controller = file_get_contents(
            base_path('Modules/DailyPrize/Http/Controllers/Api/DailyGiftController.php')
        );

        $this->assertStringNotContainsString(
            'real_online_time',
            $controller,
            'The daily prize is reading a phantom column off the user again.'
        );
    }

    /**
     * Same defect at the service level, called exactly the way the controller
     * calls it: a user who claimed one minute ago must keep their claim stamp.
     */
    public function test_opening_the_screen_does_not_clear_a_fresh_claim_stamp(): void
    {
        $this->seedFirstWeek();
        $user = $this->makeClaimer(0);

        $this->claim($user);
        $stampBefore = DB::table('daily_gift_counts')->where('user_id', $user->id)->value('last_active');
        $this->assertNotNull($stampBefore, 'Sanity: claiming records the 24-hour stamp.');

        // Verbatim from DailyGiftController::current_day().
        (new DailyPrizeService())->reset($user->id);

        $this->assertNotNull(
            DB::table('daily_gift_counts')->where('user_id', $user->id)->value('last_active'),
            'reset() cleared last_active for a user who claimed seconds ago. '
            . 'last_active is the whole 24-hour ration; clearing it re-arms the prize.'
        );
    }

    /**
     * The money statement of the same bug: claim, open the prize screen, claim
     * again. Two prizes inside one minute, from public endpoints, repeatable
     * without limit.
     */
    public function test_reopening_the_prize_screen_does_not_hand_out_a_second_prize(): void
    {
        $this->seedFirstWeek();
        $user = $this->makeClaimer(0);

        $this->claim($user);
        $afterFirst = $this->balanceOf($user->id);

        $this->openScreen($user);
        $this->claim($user);

        $this->assertSame(
            $afterFirst,
            $this->balanceOf($user->id),
            'GET /api/current-day followed by a second POST /api/receive-daily-prize paid a second '
            . 'prize inside the same 24-hour window. current_day() resets the streak from a '
            . 'non-existent column, which nulls last_active and re-arms the claim.'
        );
        $this->assertSame(
            1,
            (int) DB::table('daily_user_gifts')->where('user_id', $user->id)->count(),
            'Only one prize may be recorded per 24-hour window, no matter how often the screen is opened.'
        );
    }

    // ------------------------------------------------------------------ integrity

    /**
     * BUG (open): receive_daily_prize() reads the claim stamp, credits the
     * prize and only then writes the stamp back with updateOrCreate() — no
     * transaction, no row lock — and daily_gift_counts has no UNIQUE(user_id).
     * Two claims fired together both see "no stamp yet", both pay, and the
     * table ends up with two rows for one user (after which getCurrentDay()'s
     * ->first() and the controller's ->orderByDesc('id')->first() disagree
     * about which one is the streak).
     *
     * FAILS until the user column is unique.
     */
    public function test_a_user_can_only_have_one_daily_streak_row(): void
    {
        $user = $this->makeClaimer(0);

        DB::table('daily_gift_counts')->insert([
            'user_id' => $user->id, 'day_count' => 1, 'last_active' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $rejected = false;
        try {
            DB::table('daily_gift_counts')->insert([
                'user_id' => $user->id, 'day_count' => 1, 'last_active' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            $rejected = true;
        }

        $this->assertTrue(
            $rejected,
            'daily_gift_counts accepts two streak rows for one user. receive_daily_prize() '
            . 'checks the stamp and writes it with updateOrCreate() outside any transaction, so two '
            . 'concurrent claims both pay and both insert.'
        );
    }

    /**
     * A medal is not a prize (owner 2026-11-11). A gift row of type `achievement` that an old server still holds has no kind to pay it: the claim
     * counts the day without a prize (no 500, nothing recorded as received), the screen does not show it, and the feature asks the medals nothing.
     */
    public function test_an_old_medal_gift_row_is_counted_without_a_prize_and_never_asks_the_medals(): void
    {
        DB::table('daily_gifts')->insert(['type' => 1, 'order' => 1, 'gift_type' => 'achievement', 'target' => '9', 'expire' => 30, 'created_at' => now(), 'updated_at' => now()]);
        $saved = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        $asked = [];
        FeatureCalls::register('medals.find', 'qa_medals', function () use (&$asked) {
            $asked[] = 'medals.find';

            return ['id' => 9, 'name' => 'Star', 'image' => 'x.png'];
        });
        $user = $this->makeClaimer(0);

        try {
            $response = $this->claim($user);
            $screen = $this->openScreen($user);
        } finally {
            (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $saved);
            $this->assertSame([], $asked, 'no medals.* call');
        }

        $response->assertOk();
        $this->assertSame(0, DB::table('daily_user_gifts')->where('user_id', $user->id)->count(), 'nothing recorded as received');
        $this->assertSame(1, (int) DB::table('daily_gift_counts')->where('user_id', $user->id)->value('day_count'), 'the day is counted');
        $this->assertFalse(method_exists(DailyGift::class, 'medal'));
        $screen->assertOk();
    }
}
