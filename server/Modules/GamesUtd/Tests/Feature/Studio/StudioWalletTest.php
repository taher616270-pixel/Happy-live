<?php

namespace Modules\GamesUtd\Tests\Feature\Studio;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\GamesUtd\Services\Studio\StudioWallet;
use Tests\TestCase;

/**
 * The wallet of a provider studio: a bet never takes the balance below zero, a win needs a bet before it in the
 * session, a repeat of a win inside three seconds adds once, a win above the limits is held and never refused, the
 * calls a minute are capped, and every call is a line in f_games_utd__wave_flows.
 */
class StudioWalletTest extends TestCase
{
    use PlaysInAStudio;

    public function test_bet_takes_coins_and_is_logged_with_its_studio(): void
    {
        $u = $this->player(1000);
        $r = $this->submit($u, $this->newSession(), 100, 1);

        $this->assertTrue($r->ok);
        $this->assertSame(900, $r->balance);
        $this->assertSame(900, $this->balance($u));
        $f = $this->flows($u)->first();
        $this->assertSame([2, 1, 'applied', 100, 900, '1.2.3.4'], [(int) $f->studio, (int) $f->type, $f->status, (int) $f->credited, (int) $f->balance_after, $f->ip]);
    }

    public function test_the_studio_number_is_kept_on_the_line(): void
    {
        $u = $this->player(1000);
        $this->submit($u, $this->newSession(), 100, 1, [], 5);

        $this->assertSame(5, (int) $this->flows($u)->first()->studio);
    }

    public function test_bet_above_balance_is_refused_and_balance_never_goes_negative(): void
    {
        $u = $this->player(50);
        $r = $this->submit($u, $this->newSession(), 51, 1);

        $this->assertFalse($r->ok);
        $this->assertSame('insufficient', $r->reason);
        $this->assertSame(50, $r->balance);
        $this->assertSame(50, $this->balance($u));
        $f = $this->flows($u)->first();
        $this->assertSame(['rejected', 'insufficient'], [$f->status, $f->reason]);
        $this->assertSame(1, $this->bells($u));
    }

    public function test_bet_of_exactly_the_balance_passes_and_leaves_zero(): void
    {
        $u = $this->player(50);
        $this->assertTrue($this->submit($u, $this->newSession(), 50, 1)->ok);
        $this->assertSame(0, $this->balance($u));
    }

    /** @dataProvider badBodies */
    public function test_bad_amount_or_type_is_refused_and_logged(mixed $amount, mixed $type, string $reason): void
    {
        $u = $this->player(1000);
        $r = $this->submit($u, $this->newSession(), $amount, $type);

        $this->assertFalse($r->ok);
        $this->assertSame($reason, $r->reason);
        $this->assertSame(1000, $this->balance($u));
        $f = $this->flows($u)->first();
        $this->assertSame(['rejected', $reason], [$f->status, $f->reason]);
    }

    public static function badBodies(): array
    {
        $a = 'invalid_amount';
        $t = 'invalid_type';

        return [
            'negative' => [-5, 1, $a], 'zero' => [0, 1, $a], 'null' => [null, 1, $a], 'text' => ['abc', 1, $a], 'fraction' => [12.5, 1, $a],
            'exponent' => ['1e3', 1, $a], 'array' => [[5], 1, $a], 'true' => [true, 1, $a], 'type 0' => [10, 0, $t], 'type 3' => [10, 3, $t],
            'type null' => [10, null, $t], 'type text' => [10, 'x', $t], 'type array' => [10, [1], $t],
        ];
    }

    public function test_amounts_as_digits_are_accepted(): void
    {
        $u = $this->player(1000);
        $this->assertTrue($this->submit($u, $this->newSession(), '100', '1')->ok);
        $this->assertSame(900, $this->balance($u));
    }

    public function test_win_after_bet_is_paid(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1);
        $r = $this->submit($u, $s, 250, 2);

        $this->assertSame(['ok', 1150], [$r->reason, $r->balance]);
        $this->assertSame(1150, $this->balance($u));
    }

    public function test_win_in_a_session_with_no_bet_is_refused_and_the_staff_is_told(): void
    {
        $u = $this->player(1000);
        $r = $this->submit($u, $this->newSession(), 250, 2);

        $this->assertFalse($r->ok);
        $this->assertSame('win_without_bet', $r->reason);
        $this->assertSame(1000, $this->balance($u));
        $this->assertSame('win_without_bet', $this->flows($u)->first()->reason);
        $this->assertSame(1, $this->bells($u));
    }

    public function test_win_after_a_bet_of_another_session_is_refused(): void
    {
        $u = $this->player(1000);
        $this->submit($u, $this->newSession(), 100, 1);

        $this->assertSame('win_without_bet', $this->submit($u, $this->newSession(), 250, 2)->reason);
        $this->assertSame(900, $this->balance($u));
    }

    public function test_win_after_the_bet_window_is_refused_and_inside_it_paid(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1);
        DB::table('f_games_utd__wave_flows')->where('user_id', $u->id)->update(['created_at' => now()->subMinutes(11)]);
        $this->assertSame('win_without_bet', $this->submit($u, $s, 250, 2)->reason);

        DB::table('f_games_utd__wave_flows')->where('user_id', $u->id)->update(['created_at' => now()->subMinutes(9)]);
        $this->assertSame('ok', $this->submit($u, $s, 250, 2)->reason);
        $this->assertSame(1150, $this->balance($u));
    }

    public function test_same_win_twice_inside_three_seconds_is_paid_once_and_answered_the_same(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1);
        $first = $this->submit($u, $s, 250, 2);
        $second = $this->submit($u, $s, 250, 2);

        $this->assertTrue($second->ok);
        $this->assertSame('duplicate', $second->reason);
        $this->assertSame($first->balance, $second->balance);
        $this->assertSame(1150, $this->balance($u));
        $this->assertSame(['applied', 'applied', 'duplicate'], $this->flows($u)->pluck('status')->all());
    }

    public function test_an_equal_win_with_no_new_bet_is_held_and_with_one_it_is_paid(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1);
        $this->submit($u, $s, 250, 2);
        $this->travel(10)->seconds();

        $r = $this->submit($u, $s, 250, 2);

        $this->assertTrue($r->ok, 'the provider is answered with success and does not send it again');
        $this->assertSame(['held', 1150], [$r->reason, $r->balance]);
        $f = $this->flows($u)->last();
        $this->assertSame(['held', 'no_bet_left', 0, 250], [$f->status, $f->reason, (int) $f->credited, (int) $f->held]);
        $this->assertSame(1, $this->bells($u));

        $this->travel(10)->seconds();
        $this->submit($u, $s, 100, 1);
        $this->assertSame('ok', $this->submit($u, $s, 250, 2)->reason, 'a new bet stands behind it');
        $this->assertSame(1300, $this->balance($u));
    }

    public function test_equal_wins_close_together_with_a_bet_for_each_are_held_not_lost_and_one_more_is_a_repeat(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        foreach ([1, 2, 3] as $_) {
            $this->submit($u, $s, 100, 1);
        }

        $reasons = array_map(fn () => $this->submit($u, $s, 250, 2)->reason, range(1, 4));

        $this->assertSame(['ok', 'held', 'held', 'duplicate'], $reasons, 'three bets: one paid, two for a person to decide, the fourth has no bet');
        $this->assertSame(950, $this->balance($u));
        $this->assertSame(500, (int) $this->flows($u)->where('reason', 'no_bet_left')->sum('held'));
    }

    public function test_an_old_bet_that_lost_does_not_pay_a_repeat(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1);
        $this->travel(20)->seconds();
        $this->submit($u, $s, 100, 1);
        $this->submit($u, $s, 250, 2);
        $this->travel(1)->seconds();
        $this->submit($u, $s, 250, 2);
        $this->travel(10)->seconds();
        $this->submit($u, $s, 250, 2);

        $this->assertSame(1050, $this->balance($u), 'paid once');
    }

    public function test_free_spins_of_one_bet_are_paid_while_their_amounts_differ_and_up_to_the_most_one_bet_may_have(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1);
        foreach ([30, 40, 50] as $win) {
            $this->assertSame('ok', $this->submit($u, $s, $win, 2)->reason);
            $this->travel(5)->seconds();
        }
        $this->assertSame(1020, $this->balance($u));

        $bet = $this->flows($u)->first();
        DB::table('f_games_utd__wave_flows')->insert(array_map(fn (int $i) => [
            'studio' => 2, 'user_id' => $u->id, 'session_id' => $s, 'type' => 2, 'amount' => 1000 + $i, 'credited' => 0, 'held' => 0, 'status' => 'applied', 'created_at' => $bet->created_at,
        ], range(1, StudioWallet::WINS_PER_BET - 3)));

        $this->travel(5)->minutes();
        $r = $this->submit($u, $s, 60, 2);
        $this->assertSame(['held', 'no_bet_left'], [$r->reason, $this->flows($u)->last()->reason]);
        $this->assertSame(1020, $this->balance($u));
    }

    public function test_a_win_held_for_its_bet_adds_nothing_to_the_studios_net(): void
    {
        $caps = ['studio_hold_hour' => 1000, 'studio_block_hour' => 1200];
        $a = $this->player(1000);
        $s = $this->newSession();
        $this->submit($a, $s, 100, 1, $caps, self::STUDIO);
        $this->submit($a, $s, 600, 2, $caps, self::STUDIO);
        $this->travel(10)->seconds();
        $held = $this->submit($a, $s, 600, 2, $caps, self::STUDIO);
        $this->assertSame(['held', null], [$held->reason, $held->block]);

        $this->assertSame('ok', $this->submit($a, $s, 500, 2, $caps, self::STUDIO)->reason, '600 + 500 - 100 = 1000: the held one is not counted');
    }

    public function test_a_win_of_another_amount_or_session_inside_the_window_is_not_a_repeat(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1);
        $this->submit($u, $s, 250, 2);
        $this->submit($u, $s, 300, 2);
        $s2 = $this->newSession();
        $this->submit($u, $s2, 10, 1);
        $this->submit($u, $s2, 250, 2);

        $this->assertSame(1690, $this->balance($u));
    }

    public function test_two_equal_bets_in_a_row_are_both_taken(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1);
        $this->submit($u, $s, 100, 1);

        $this->assertSame(800, $this->balance($u));
    }

    public function test_a_win_above_the_single_limit_is_held_in_full_not_refused(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $caps = ['max_single_win' => 500];
        $this->submit($u, $s, 100, 1, $caps);
        $r = $this->submit($u, $s, 501, 2, $caps);

        $this->assertTrue($r->ok);
        $this->assertSame(['held', 900], [$r->reason, $r->balance]);
        $this->assertSame(900, $this->balance($u));
        $f = $this->flows($u)->last();
        $this->assertSame(['held', 'single_cap', 0, 501, 501], [$f->status, $f->reason, (int) $f->credited, (int) $f->held, (int) $f->amount]);
        $this->assertSame(1, $this->bells($u));
    }

    public function test_a_win_at_the_single_limit_is_paid(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1, ['max_single_win' => 500]);
        $this->assertSame('ok', $this->submit($u, $s, 500, 2, ['max_single_win' => 500])->reason);
        $this->assertSame(1400, $this->balance($u));
    }

    public function test_the_day_net_limit_holds_only_the_excess_and_a_loss_opens_no_room(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $caps = ['max_net_win_per_day' => 300];
        $this->submit($u, $s, 100, 1, $caps);                  // net -100
        $r = $this->submit($u, $s, 450, 2, $caps);             // room = 300 - (-100) = 400: 400 paid, 50 held

        $this->assertSame('held', $r->reason);
        $this->assertSame(1300, $this->balance($u));
        $f = $this->flows($u)->last();
        $this->assertSame(['held', 'day_cap', 400, 50], [$f->status, $f->reason, (int) $f->credited, (int) $f->held]);

        $again = $this->submit($u, $s, 70, 2, $caps);          // no room left: all held
        $this->assertSame('held', $again->reason);
        $this->assertSame(1300, $this->balance($u));
    }

    public function test_the_day_net_is_per_player_and_per_studio_and_starts_again_each_day(): void
    {
        $caps = ['max_net_win_per_day' => 300];
        $a = $this->player(1000);
        $b = $this->player(1000);
        $sa = $this->newSession();
        $sb = $this->newSession();
        $this->submit($a, $sa, 10, 1, $caps);
        $this->submit($a, $sa, 310, 2, $caps);                 // net 300: at the limit
        $this->submit($b, $sb, 10, 1, $caps);
        $this->assertSame('ok', $this->submit($b, $sb, 300, 2, $caps)->reason);   // another player: own day

        $this->submit($a, $sa, 20, 1, $caps, 3);               // another studio keeps its own day
        $this->assertSame('ok', $this->submit($a, $sa, 25, 2, $caps, 3)->reason);

        DB::table('f_games_utd__wave_flows')->where('user_id', $a->id)->update(['created_at' => now()->subDay()->subMinutes(5)]);
        $this->submit($a, $sa, 20, 1, $caps);
        $this->assertSame('ok', $this->submit($a, $sa, 200, 2, $caps)->reason);   // yesterday does not count
    }

    public function test_calls_a_minute_are_capped_and_the_staff_is_told(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $caps = ['rate_per_minute' => 3];
        foreach ([1, 2, 3] as $_) {
            $this->assertTrue($this->submit($u, $s, 1, 1, $caps)->ok);
        }
        $r = $this->submit($u, $s, 1, 1, $caps);

        $this->assertFalse($r->ok);
        $this->assertSame('rate_limited', $r->reason);
        $this->assertSame(997, $this->balance($u));
        $this->assertSame('rate_limited', $this->flows($u)->last()->reason);
        $this->assertSame(1, $this->bells($u));
    }

    public function test_calls_older_than_a_minute_do_not_count(): void
    {
        $u = $this->player(1000);
        $s = $this->newSession();
        $caps = ['rate_per_minute' => 2];
        $this->submit($u, $s, 1, 1, $caps);
        $this->submit($u, $s, 1, 1, $caps);
        DB::table('f_games_utd__wave_flows')->where('user_id', $u->id)->update(['created_at' => now()->subMinutes(2)]);

        $this->assertTrue($this->submit($u, $s, 1, 1, $caps)->ok);
    }

    public function test_one_bell_per_player_and_reason_in_ten_minutes(): void
    {
        $u = $this->player(10);
        $s = $this->newSession();
        foreach ([1, 2, 3] as $_) {
            $this->submit($u, $s, 99, 1);
        }

        $this->assertCount(3, $this->flows($u));
        $this->assertSame(1, $this->bells($u));
    }

    public function test_games_switch_closed_refuses_bets(): void
    {
        $u = $this->player(1000);
        $this->switchGames(false);

        $this->assertSame('insufficient', $this->submit($u, $this->newSession(), 10, 1)->reason);
        $this->assertSame(1000, $this->balance($u));
    }

    public function test_user_gone_is_user_missing(): void
    {
        $u = $this->player(10);
        DB::table('users')->where('id', $u->id)->delete();
        $s = $this->newSession();

        $this->assertSame('user_missing', $this->submit($u, $s, 1, 1)->reason);
        $this->assertSame('user_missing', $this->submit($u, $s, 1, 2)->reason);
    }

    public function test_a_long_text_in_the_amount_is_kept_cut_to_64_and_nothing_is_logged_as_an_error(): void
    {
        Log::spy();
        $u = $this->player(100);
        $this->submit($u, $this->newSession(), str_repeat('x', 500), 1);

        $this->assertSame(64, strlen((string) $this->flows($u)->first()->raw_amount));
        Log::shouldNotHaveReceived('error');
    }
}
