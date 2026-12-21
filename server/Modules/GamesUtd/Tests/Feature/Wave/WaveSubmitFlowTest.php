<?php

namespace Modules\GamesUtd\Tests\Feature\Wave;

use Illuminate\Support\Facades\DB;

/**
 * submitFlow type=1 (bet, subtract) and type=2 (win, add): validation, no negative balance, the 3 second repeat guard
 * of type=2, and a win without a bet.
 */
class WaveSubmitFlowTest extends WaveContractTestCase
{
    public function test_a_bet_subtracts_and_answers_the_new_balance(): void
    {
        $u = $this->player(1000);

        $r = $this->bet($this->issueToken($u), 100);

        $r->assertOk()->assertJsonPath('success', true)->assertJsonPath('message', 'success')
            ->assertJsonPath('data.id', $u->id)->assertJsonPath('data.balance', 900);
        $this->assertSame(900, $this->coins($u));
        $this->assertSame(1, $this->flowCount($u, self::ST_APPLIED, 1));
        $this->assertSame(100, $this->flowSum($u, self::ST_APPLIED, 1));
    }

    public function test_a_bet_larger_than_the_balance_is_refused_with_422_and_nothing_moves(): void
    {
        $u = $this->player(50);

        $r = $this->bet($this->issueToken($u), 100);

        $this->assertSame(422, $r->getStatusCode());
        $r->assertJsonPath('success', false);
        $this->assertSame(50, $this->coins($u), 'the refused bet still changed the balance');
        $this->assertGreaterThanOrEqual(0, $this->coins($u));
        $this->assertSame(0, $this->flowCount($u, self::ST_APPLIED), 'a refused bet was recorded as applied');
        $this->assertSame(1, $this->flowCount($u, self::ST_REJECTED, 1), 'the refusal must be logged in wave_flows');
    }

    public function test_betting_exactly_the_whole_balance_is_allowed_and_leaves_zero(): void
    {
        $u = $this->player(100);

        $this->bet($this->issueToken($u), 100)->assertOk()->assertJsonPath('data.balance', 0);
        $this->assertSame(0, $this->coins($u));
    }

    public function test_one_coin_over_the_balance_is_refused(): void
    {
        $u = $this->player(100);

        $this->assertSame(422, $this->bet($this->issueToken($u), 101)->getStatusCode());
        $this->assertSame(100, $this->coins($u));
    }

    public function test_a_player_with_zero_coins_can_not_bet_and_never_goes_negative(): void
    {
        $u = $this->player(0);
        $t = $this->issueToken($u);

        foreach ([1, 10, 1000] as $amount) {
            $this->assertSame(422, $this->bet($t, $amount)->getStatusCode());
        }
        $this->assertSame(0, $this->coins($u));
    }

    public function test_identical_bets_one_after_the_other_are_each_charged(): void
    {
        // The same chip twice is normal play, never a retry.
        $u = $this->player(1000);
        $t = $this->issueToken($u);

        $this->bet($t, 100)->assertOk();
        $this->bet($t, 100)->assertOk()->assertJsonPath('data.balance', 800);
        $this->assertSame(2, $this->flowCount($u, self::ST_APPLIED, 1));
    }

    public function test_a_win_after_a_bet_adds_and_answers_the_new_balance(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();

        $r = $this->win($t, 250);

        $r->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.balance', 1150);
        $this->assertSame(1150, $this->coins($u));
        $this->assertSame(250, $this->flowSum($u, self::ST_APPLIED, 2));
    }

    // Request validation.

    /** @dataProvider badBodies */
    public function test_a_malformed_body_is_422_and_moves_nothing(array $body, string $label): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 10)->assertOk(); // so a type=2 is not refused for the wrong reason

        $r = $this->submit($t, $body);

        $this->assertSame(422, $r->getStatusCode(), $label);
        $r->assertJsonPath('success', false);
        $this->assertSame(990, $this->coins($u), "[{$label}] changed the balance");
        $this->assertSame(1, $this->flowCount($u, self::ST_APPLIED), "[{$label}] left an applied flow");
    }

    public static function badBodies(): array
    {
        return [
            'negative bet'      => [['betAmount' => -50, 'type' => 1], 'negative bet'],
            'negative win'      => [['betAmount' => -50, 'type' => 2], 'negative win (would debit through the win path)'],
            'zero'              => [['betAmount' => 0, 'type' => 1], 'zero'],
            'string amount'     => [['betAmount' => 'abc', 'type' => 1], 'string amount'],
            'fraction'          => [['betAmount' => 10.5, 'type' => 1], 'fractional amount'],
            'array amount'      => [['betAmount' => [5], 'type' => 1], 'array amount'],
            'missing amount'    => [['type' => 1], 'missing betAmount'],
            'missing type'      => [['betAmount' => 10], 'missing type'],
            'type 0'            => [['betAmount' => 10, 'type' => 0], 'type 0'],
            'type 3'            => [['betAmount' => 10, 'type' => 3], 'type 3'],
            'type string'       => [['betAmount' => 10, 'type' => 'win'], 'type string'],
            'empty body'        => [[], 'empty body'],
        ];
    }

    public function test_an_absurdly_large_amount_is_refused_without_overflow(): void
    {
        $u = $this->player(1000);

        $r = $this->win($this->issueToken($u), PHP_INT_MAX);

        $this->assertContains($r->getStatusCode(), [422], 'overflow-sized win must be refused');
        $this->assertSame(1000, $this->coins($u));
    }

    // The repeat guard of type 2: 3 seconds, same session, same amount.

    public function test_a_repeated_win_inside_three_seconds_is_counted_once(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();

        $first = $this->win($t, 300);
        $this->travel(2)->seconds();
        $second = $this->win($t, 300);

        $first->assertOk()->assertJsonPath('data.balance', 1200);
        $second->assertOk()->assertJsonPath('success', true);
        $this->assertSame($first->json(), $second->json(), 'the duplicate must answer exactly what the first call answered');
        $this->assertSame(1200, $this->coins($u), 'the retry credited a second time');
        $this->assertSame(1, $this->flowCount($u, self::ST_APPLIED, 2));
        $this->assertSame(1, $this->flowCount($u, self::ST_DUPLICATE, 2), 'the duplicate must still be logged');
    }

    public function test_the_same_win_after_a_new_bet_is_a_new_win(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();
        $this->win($t, 300)->assertOk();
        $this->travel(4)->seconds();

        $this->bet($t, 100)->assertOk();
        $this->win($t, 300)->assertOk()->assertJsonPath('data.balance', 1400);

        $this->assertSame(1400, $this->coins($u));
        $this->assertSame(2, $this->flowCount($u, self::ST_APPLIED, 2));
    }

    public function test_two_wins_with_different_amounts_are_both_counted(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();

        $this->win($t, 300)->assertOk();
        $this->win($t, 200)->assertOk();

        $this->assertSame(1400, $this->coins($u));
    }

    public function test_the_same_amount_in_two_different_games_is_not_a_duplicate(): void
    {
        $u = $this->player(1000);
        $t16 = $this->issueToken($u, '16');
        $t17 = $this->issueToken($u, '17');
        $this->bet($t16, 100)->assertOk();
        $this->bet($t17, 100)->assertOk();

        $this->win($t16, 300)->assertOk();
        $this->win($t17, 300)->assertOk();

        $this->assertSame(1400, $this->coins($u), 'sessions of different games were merged by the dedupe');
    }

    public function test_the_same_amount_for_two_different_players_is_not_a_duplicate(): void
    {
        $a = $this->player(1000);
        $b = $this->player(1000);
        $ta = $this->issueToken($a);
        $tb = $this->issueToken($b);
        $this->bet($ta, 100)->assertOk();
        $this->bet($tb, 100)->assertOk();

        $this->win($ta, 300)->assertOk();
        $this->win($tb, 300)->assertOk();

        $this->assertSame(1200, $this->coins($a));
        $this->assertSame(1200, $this->coins($b));
    }

    public function test_a_duplicate_win_is_unique_on_the_database_not_only_in_php(): void
    {
        // Two identical applied wins in one window must not both be insertable.
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();
        $this->win($t, 300)->assertOk();

        $row = (array) DB::table(self::T_FLOWS)->where('user_id', $u->id)->where('type', 2)
            ->where('status', self::ST_APPLIED)->first();
        unset($row['id']);

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table(self::T_FLOWS)->insert($row);
    }

    // A win without a bet.

    public function test_a_win_from_a_session_that_never_bet_is_refused_and_logged(): void
    {
        $u = $this->player(1000);

        $r = $this->win($this->issueToken($u), 500);

        $this->assertSame(422, $r->getStatusCode());
        $r->assertJsonPath('success', false);
        $this->assertSame(1000, $this->coins($u), 'a win with no bet paid out');
        $this->assertSame(1, $this->flowCount($u, self::ST_REJECTED, 2));
    }

    public function test_a_win_after_a_bet_in_a_different_game_session_is_refused(): void
    {
        $u = $this->player(1000);
        $this->bet($this->issueToken($u, '16'), 100)->assertOk();

        $r = $this->win($this->issueToken($u, '17'), 500);

        $this->assertSame(422, $r->getStatusCode(), 'a bet in game 16 must not authorise a win in game 17');
        $this->assertSame(900, $this->coins($u));
    }

    public function test_a_win_nine_minutes_after_the_bet_is_accepted(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();

        $this->travel(9)->minutes();

        $this->win($t, 300)->assertOk()->assertJsonPath('data.balance', 1200);
    }

    public function test_a_win_eleven_minutes_after_the_last_bet_is_refused(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u); // token life is 30 minutes, so 11 minutes is still a valid token
        $this->bet($t, 100)->assertOk();

        $this->travel(11)->minutes();
        $r = $this->win($t, 300);

        $this->assertSame(422, $r->getStatusCode(), 'win 11 minutes after the last bet must be refused');
        $this->assertSame(900, $this->coins($u));
    }

    // The lock on the player's row.

    public function test_two_bets_of_eighty_on_a_hundred_coin_balance_one_passes_one_is_refused(): void
    {
        $u = $this->player(100);
        $t = $this->issueToken($u);

        $a = $this->bet($t, 80);
        $b = $this->bet($t, 80);

        $this->assertSame(200, $a->getStatusCode());
        $this->assertSame(422, $b->getStatusCode());
        $this->assertSame(20, $this->coins($u));
        $this->assertSame(1, $this->flowCount($u, self::ST_APPLIED, 1));
    }

    /**
     * A bet reads the balance and then writes it, so the player's row must be locked. When the bet has read the row,
     * a SECOND real connection tries to change that player's coins with a 1 second lock wait: it must time out.
     */
    public function test_the_player_row_is_locked_for_the_whole_bet(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('row lock probe needs MySQL');
        }
        config(['database.connections.mysql_b' => config('database.connections.mysql')]);
        $u = $this->player(100);
        $t = $this->issueToken($u);

        $fired = false;
        $probe = null;
        DB::listen(function ($q) use (&$fired, &$probe, $u) {
            if ($fired || $q->connectionName !== 'mysql'
                || !preg_match('/from `users`.*for update/is', $q->sql)) {
                return;
            }
            $fired = true;
            $b = DB::connection('mysql_b');
            $b->statement('SET SESSION innodb_lock_wait_timeout = 1');
            try {
                $b->table('users')->where('id', $u->id)->update(['coin_balance' => DB::raw('coin_balance + 1000')]);
                $probe = 'second connection changed a row that the bet holds';
            } catch (\Illuminate\Database\QueryException $e) {
                $probe = 'locked';
            }
        });

        $this->bet($t, 80)->assertOk();

        $this->assertTrue($fired, 'the bet never selected the player row FOR UPDATE: no lock at all');
        $this->assertSame('locked', $probe, (string) $probe);
        $this->assertSame(20, $this->coins($u));
    }
}
