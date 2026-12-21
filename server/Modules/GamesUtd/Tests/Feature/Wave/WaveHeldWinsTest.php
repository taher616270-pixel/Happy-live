<?php

namespace Modules\GamesUtd\Tests\Feature\Wave;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\StudioFlow;
use Modules\GamesUtd\Services\Studio\HeldWins;

/**
 * A held win is settled by a person: pay it (once, with the ledger key `held-<line id>`) or leave it unpaid. The line
 * stays as the record and says who and when, and settling it does not count it again in the studio's net.
 */
class WaveHeldWinsTest extends WaveContractTestCase
{
    private function heldOf(User $u, int $win = 900): StudioFlow
    {
        $this->setCaps(500, 1_000_000);                    // a single win above 500 is held in full
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();
        $this->win($t, $win)->assertOk()->assertJsonPath('success', true);

        return StudioFlow::where('user_id', $u->id)->where('status', StudioFlow::HELD)->firstOrFail();
    }

    public function test_paying_a_held_win_adds_its_coins_once_and_records_who_and_when(): void
    {
        $u = $this->player(1000);
        $flow = $this->heldOf($u);
        $this->assertSame(900, $this->coins($u));

        $this->assertSame(HeldWins::RELEASED, app(HeldWins::class)->release($flow->id, 77));

        $this->assertSame(1800, $this->coins($u));
        $flow->refresh();
        $this->assertSame([StudioFlow::RELEASED, 77, 900, 0, 900], [$flow->status, (int) $flow->resolved_by, (int) $flow->held, (int) $flow->credited, (int) $flow->amount], 'the line keeps what the call was');
        $this->assertNotNull($flow->resolved_at);
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $u->id)->where('idempotency_key', 'held-' . $flow->id)->count());
    }

    public function test_a_second_press_pays_nothing_more(): void
    {
        $u = $this->player(1000);
        $flow = $this->heldOf($u);
        $held = app(HeldWins::class);

        $held->release($flow->id, 77);

        $this->assertSame(HeldWins::NOT_HELD, $held->release($flow->id, 78));
        $this->assertSame(HeldWins::NOT_HELD, $held->decline($flow->id, 78));
        $this->assertSame(1800, $this->coins($u));
        $this->assertSame(77, (int) $flow->refresh()->resolved_by, 'the first one stays on the line');
    }

    public function test_even_a_second_pass_that_got_by_the_status_cannot_pay_twice_the_ledger_key_holds(): void
    {
        $u = $this->player(1000);
        $flow = $this->heldOf($u);
        $held = app(HeldWins::class);
        $held->release($flow->id, 77);

        DB::table(self::T_FLOWS)->where('id', $flow->id)->update(['status' => StudioFlow::HELD, 'resolved_by' => null, 'resolved_at' => null]);
        $this->assertSame(HeldWins::RELEASED, $held->release($flow->id, 78));

        $this->assertSame(1800, $this->coins($u), 'the same key again credits nothing');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $u->id)->where('idempotency_key', 'held-' . $flow->id)->count());
    }

    public function test_leaving_a_win_unpaid_moves_no_coin_and_keeps_the_note_and_the_person(): void
    {
        $u = $this->player(1000);
        $flow = $this->heldOf($u);

        $this->assertSame(HeldWins::DECLINED, app(HeldWins::class)->decline($flow->id, 77, '  not a real win  '));

        $this->assertSame(900, $this->coins($u));
        $flow->refresh();
        $this->assertSame([StudioFlow::DECLINED, 77, 'not a real win', 900], [$flow->status, (int) $flow->resolved_by, $flow->note, (int) $flow->held]);
        $this->assertNotNull($flow->resolved_at);
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->where('idempotency_key', 'held-' . $flow->id)->count());
        $this->assertSame(HeldWins::NOT_HELD, app(HeldWins::class)->release($flow->id, 77), 'a declined win cannot be paid afterwards');
    }

    public function test_only_a_held_line_can_be_settled(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 100)->assertOk();
        $this->win($t, 200)->assertOk();
        $applied = StudioFlow::where('user_id', $u->id)->where('type', 2)->firstOrFail();
        $bet = StudioFlow::where('user_id', $u->id)->where('type', 1)->firstOrFail();
        $this->win($t, 200)->assertOk();                                   // a repeat inside 3 seconds: a `duplicate` line
        $dup = StudioFlow::where('user_id', $u->id)->where('status', StudioFlow::DUPLICATE)->firstOrFail();
        $this->bet($t, 999_999)->assertStatus(422);                        // a refusal
        $refused = StudioFlow::where('user_id', $u->id)->where('status', StudioFlow::REJECTED)->firstOrFail();

        foreach ([$applied, $bet, $dup, $refused] as $line) {
            $this->assertSame(HeldWins::NOT_HELD, app(HeldWins::class)->release($line->id, 77), $line->status);
            $this->assertSame(HeldWins::NOT_HELD, app(HeldWins::class)->decline($line->id, 77), $line->status);
        }
        $this->assertSame(HeldWins::NOT_HELD, app(HeldWins::class)->release(99_999_999, 77));
        $this->assertSame(1100, $this->coins($u));
    }

    public function test_a_player_who_is_gone_is_not_paid_and_the_line_stays_held(): void
    {
        $u = $this->player(1000);
        $flow = $this->heldOf($u);
        DB::table('users')->where('id', $u->id)->delete();

        $this->assertSame(HeldWins::USER_MISSING, app(HeldWins::class)->release($flow->id, 77));

        $this->assertSame(StudioFlow::HELD, $flow->refresh()->status);
    }

    /** A held win counted in the studio's net when it was made: settling it must not count it again. */
    public function test_settling_a_held_win_does_not_count_it_a_second_time_in_the_studio_net(): void
    {
        foreach (['release', 'decline'] as $how) {
            // The player's day limit is 500: of a win of 900 he is paid 600 (500 + his bet) and 300 are held, and he
            // adds at most 500 to the studio's net.
            $this->setStudio(['studio_hold_hour' => 700]);
            $this->setCaps(1_000_000, 500);
            $a = $this->player(1000);
            $ta = $this->issueToken($a);
            $this->bet($ta, 100)->assertOk();
            $this->win($ta, 900)->assertOk();
            $flow = StudioFlow::where('user_id', $a->id)->where('status', StudioFlow::HELD)->firstOrFail();
            $counted = function () use ($flow): int {
                $row = DB::table(self::T_FLOWS)->where('id', $flow->id)->whereIn('status', StudioFlow::COUNTED)->first(['credited', 'held']);

                return $row === null ? -1 : (int) $row->credited + (int) $row->held;
            };
            $before = $counted();

            // B: net 500 - 200 = 300 of 700, 400 of space: a win of 300 is paid in full
            $b = $this->player(1000);
            $tb = $this->issueToken($b);
            $this->bet($tb, 100)->assertOk();
            $this->win($tb, 300)->assertOk();
            $this->assertSame(1200, $this->coins($b), "{$how}: 400 of space before, paid in full");

            $how === 'release' ? app(HeldWins::class)->release($flow->id, 77) : app(HeldWins::class)->decline($flow->id, 77);
            $this->assertSame($before, $counted(), "{$how}: the line still asks what it asked, and is still counted once");

            // C: A (500, his cap) + B (300) = 800, bets 300: net 500 of 700, 200 of space: 200 paid, 100 held. The same after a release or a decline.
            $c = $this->player(1000);
            $tc = $this->issueToken($c);
            $this->bet($tc, 100)->assertOk();
            $this->win($tc, 300)->assertOk();
            $this->assertSame(900 + 200, $this->coins($c), "{$how}: 200 of space is left, settling did not change it");
            $this->assertSame(100, (int) StudioFlow::where('user_id', $c->id)->where('status', StudioFlow::HELD)->value('held'), $how);
            DB::table(self::T_FLOWS)->whereIn('user_id', [$a->id, $b->id, $c->id])->delete();
        }
    }
    /**
     * The ledger row of a payment: a transfer from the games account, so the games' profit and the free-coin reports
     * stay right.
     */
    public function test_a_payment_is_written_in_the_ledger_as_a_transfer_from_the_games_account(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('f_wallet__coin_ledger')) {
            $this->markTestSkipped('the coin ledger table is not in this database');
        }
        $u = $this->player(1000);
        $flow = $this->heldOf($u);

        app(HeldWins::class)->release($flow->id, 77);

        $row = DB::table('f_wallet__coin_ledger')->where('user_id', $u->id)->where('idempotency_key', 'held-' . $flow->id)->first();
        $this->assertNotNull($row, 'no ledger row for the payment');
        $this->assertSame(['transfer', 900, 77], [$row->class, (int) $row->amount, (int) $row->actor_admin_id]);
        $this->assertStringContainsString('games', (string) $row->counterparty_ref . '|' . $row->feature);
        $this->assertNotSame('mint_free', $row->class);
    }

    /** The line's row is locked while it is settled (MySQL only), so two admins at once settle it once. */
    public function test_the_line_is_locked_while_it_is_settled(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('row lock probe needs MySQL');
        }
        config(['database.connections.mysql_b' => config('database.connections.mysql')]);
        $u = $this->player(1000);
        $flow = $this->heldOf($u);

        $fired = false;
        $probe = null;
        DB::listen(function ($q) use (&$fired, &$probe, $flow) {
            if ($fired || $q->connectionName !== 'mysql' || ! preg_match('/from `f_games_utd__wave_flows`.*for update/is', $q->sql)) {
                return;
            }
            $fired = true;
            $b = DB::connection('mysql_b');
            $b->statement('SET SESSION innodb_lock_wait_timeout = 1');
            try {
                $b->table('f_games_utd__wave_flows')->where('id', $flow->id)->update(['note' => 'second connection']);
                $probe = 'second connection changed the line that is being settled';
            } catch (\Illuminate\Database\QueryException) {
                $probe = 'locked';
            }
        });

        app(HeldWins::class)->release($flow->id, 77);

        $this->assertTrue($fired, 'the settling never selected the line FOR UPDATE');
        $this->assertSame('locked', $probe, (string) $probe);
        $this->assertSame(1800, $this->coins($u));
    }

    public function test_the_player_is_told_once_that_the_win_was_added_or_was_not(): void
    {
        $inbox = fn (User $u): array => DB::table('official_messages')->where('user_id', $u->id)->where('notification_type', 'games_utd')->orderBy('id')->pluck('content')->all();
        $held = app(HeldWins::class);

        $paid = $this->player(1000);
        $flow = $this->heldOf($paid, 1900);
        $held->release($flow->id, 77);
        $held->release($flow->id, 77);
        $this->assertCount(1, $inbox($paid));
        $this->assertStringContainsString('1,900', $inbox($paid)[0]);

        $unpaid = $this->player(1000);
        $flow = $this->heldOf($unpaid, 1900);
        $held->decline($flow->id, 77, 'a note for the staff');
        $held->decline($flow->id, 77);
        $this->assertCount(1, $inbox($unpaid));
        $this->assertStringNotContainsString('a note for the staff', $inbox($unpaid)[0]);
        $this->assertNotSame($inbox($paid)[0], $inbox($unpaid)[0]);
    }
}
