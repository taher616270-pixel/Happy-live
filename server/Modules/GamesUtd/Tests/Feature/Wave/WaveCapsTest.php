<?php

namespace Modules\GamesUtd\Tests\Feature\Wave;

use Illuminate\Support\Facades\DB;

/**
 * The limits of the second studio: the excess of a win is HELD (recorded, not credited, settled by hand), never
 * dropped and never credited. The single-win tests accept held or rejected, with the same invariants: not credited,
 * fully recorded.
 */
class WaveCapsTest extends WaveContractTestCase
{
    private function heldOrRejectedSum(\App\Models\User $u): int
    {
        return (int) DB::table(self::T_FLOWS)->where('user_id', $u->id)->where('type', 2)
            ->whereIn('status', [self::ST_HELD, self::ST_REJECTED])->sum('amount');
    }

    public function test_a_single_win_above_the_limit_is_not_credited_and_is_fully_recorded(): void
    {
        $this->setCaps(1000, 1_000_000);
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();

        $this->win($t, 5000);

        $this->assertSame(900, $this->coins($u), 'a win above max_single_win was credited');
        $this->assertSame(5000, $this->heldOrRejectedSum($u), 'the whole over-limit win must be recorded, not lost');
        $this->assertSame(0, $this->flowCount($u, self::ST_APPLIED, 2));
    }

    public function test_a_win_exactly_at_the_single_limit_is_paid(): void
    {
        $this->setCaps(1000, 1_000_000);
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();

        $this->win($t, 1000)->assertOk()->assertJsonPath('data.balance', 1900);
    }

    public function test_a_win_one_coin_over_the_single_limit_is_not_paid(): void
    {
        $this->setCaps(1000, 1_000_000);
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();

        $this->win($t, 1001);

        $this->assertSame(900, $this->coins($u));
    }

    public function test_the_daily_net_win_excess_is_held_and_the_rest_is_paid(): void
    {
        // net = wins - bets. cap 1000, bet 100 then win 2000: net would be +1900, so 1100 may be paid and 900 held.
        $this->setCaps(1_000_000, 1000);
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();

        $r = $this->win($t, 2000);

        $r->assertOk()->assertJsonPath('success', true);
        $this->assertSame(1000 + 1000, $this->coins($u), 'start 1000 + net cap 1000');
        $this->assertSame($this->coins($u), $r->json('data.balance'), 'the answer must show the capped balance');
        $this->assertSame(900, (int) DB::table(self::T_FLOWS)->where('user_id', $u->id)->where('type', 2)
            ->where('status', self::ST_HELD)->sum('held'), 'the 900 above the cap must be held and recorded (the line keeps the whole 2000 asked in `amount`)');
        $this->assertSame(1100, (int) DB::table(self::T_FLOWS)->where('user_id', $u->id)->where('type', 2)->sum('credited'), 'the 1100 inside the cap is what was paid (the line is HELD because part of it was)');
    }

    public function test_once_the_daily_cap_is_reached_every_further_win_is_fully_held(): void
    {
        $this->setCaps(1_000_000, 500);
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();
        $this->win($t, 600)->assertOk(); // net exactly +500

        $this->bet($t, 100)->assertOk();
        $this->win($t, 700)->assertOk();

        // Bets 200, wins paid so far 600, plus a second win up to the net limit (100 more): the balance can never
        // pass start + limit.
        $this->assertLessThanOrEqual(1000 + 500, $this->coins($u), 'net win passed the daily cap');
        $this->assertGreaterThan(0, (int) DB::table(self::T_FLOWS)->where('user_id', $u->id)->where('status', self::ST_HELD)->sum('held'));
    }

    public function test_the_daily_cap_counts_per_player_not_for_everybody(): void
    {
        $this->setCaps(1_000_000, 500);
        $a = $this->player(1000);
        $b = $this->player(1000);
        $ta = $this->issueToken($a);
        $tb = $this->issueToken($b);
        $this->bet($ta, 100)->assertOk();
        $this->bet($tb, 100)->assertOk();
        $this->win($ta, 5000);

        $this->win($tb, 400)->assertOk()->assertJsonPath('data.balance', 1300);
    }

    public function test_the_daily_cap_resets_the_next_day(): void
    {
        $this->setCaps(1_000_000, 500);
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();
        $this->win($t, 5000);
        $before = $this->coins($u);

        $this->travelTo(now()->addDay()->startOfDay()->addMinutes(1));
        $t2 = $this->issueToken($u);
        $this->bet($t2, 100)->assertOk();
        $this->win($t2, 400)->assertOk();

        $this->assertSame($before - 100 + 400, $this->coins($u), 'yesterday\'s cap leaked into today');
    }

    public function test_losing_does_not_open_extra_room_under_the_cap_by_going_negative(): void
    {
        // The net can be negative; the limit is a ceiling on the net WIN and must not turn a negative net into
        // credit.
        $this->setCaps(1_000_000, 500);
        $u = $this->player(5000);
        $t = $this->issueToken($u);
        $this->bet($t, 1000)->assertOk();
        $this->win($t, 300)->assertOk()->assertJsonPath('data.balance', 4300);
    }
}
