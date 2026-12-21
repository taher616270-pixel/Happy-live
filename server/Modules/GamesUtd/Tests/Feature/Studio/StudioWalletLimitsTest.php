<?php

namespace Modules\GamesUtd\Tests\Feature\Studio;

use App\Models\AdminNotification;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Services\Studio\StudioWallet;
use Tests\TestCase;

/** The limits of one studio over an hour and a day, the point where it is stopped, and the full hold. */
class StudioWalletLimitsTest extends TestCase
{
    use PlaysInAStudio;

    public function test_the_studio_hour_limit_holds_what_is_over_across_different_players(): void
    {
        $bell = (int) AdminNotification::max('id');
        [[$a, $b, $c], [, $pb, $pc]] = $this->threePlayersWin(['studio_hold_hour' => 1000]);

        $this->assertSame(['ok', 1700], [$a->reason, $a->balance]);
        $this->assertSame(['held', 1300], [$b->reason, $b->balance], 'room was 400: 400 paid, 400 held');
        $this->assertSame(['held', 900], [$c->reason, $c->balance], 'no room left: all held');
        $f = $this->flows($pb)->last();
        $this->assertSame(['held', 'studio_hour_cap', 400, 400], [$f->status, $f->reason, (int) $f->credited, (int) $f->held]);
        $this->assertSame('studio_hour_cap', $this->flows($pc)->last()->reason);
        $this->assertSame(1, AdminNotification::where('id', '>', $bell)->get()->filter(fn ($n) => ($n->data['reason'] ?? null) === 'studio_hour_cap')->count(), 'one bell for the whole studio, not one per player');
    }

    public function test_the_studio_day_limit_holds_what_is_over_across_different_players(): void
    {
        [[$a, $b, $c], [, $pb]] = $this->threePlayersWin(['studio_hold_day' => 1000]);

        $this->assertSame('ok', $a->reason);
        $this->assertSame(['held', 1300], [$b->reason, $b->balance]);
        $this->assertSame(['held', 900], [$c->reason, $c->balance]);
        $this->assertSame('studio_day_cap', $this->flows($pb)->last()->reason);
    }

    public function test_the_hour_forgets_what_is_older_than_an_hour_and_the_day_does_not(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(10));
        $a = $this->player(1000);
        $sa = $this->newSession();
        $this->submit($a, $sa, 100, 1, ['studio_hold_hour' => 1000], self::STUDIO);
        $this->assertSame('ok', $this->submit($a, $sa, 1100, 2, ['studio_hold_hour' => 1000], self::STUDIO)->reason);

        $this->travelTo(now()->startOfDay()->addHours(11)->addMinutes(30));
        $b = $this->player(1000);
        $sb = $this->newSession();
        $this->submit($b, $sb, 100, 1, ['studio_hold_hour' => 1000], self::STUDIO);
        $this->assertSame('ok', $this->submit($b, $sb, 1100, 2, ['studio_hold_hour' => 1000], self::STUDIO)->reason, 'the first win is 90 minutes old: not in the hour');

        $c = $this->player(1000);
        $sc = $this->newSession();
        $this->submit($c, $sc, 100, 1, ['studio_hold_day' => 1000], self::STUDIO);
        $held = $this->submit($c, $sc, 500, 2, ['studio_hold_day' => 1000], self::STUDIO);
        $this->assertSame('held', $held->reason, 'the day still holds both earlier wins');
        $this->assertSame('studio_day_cap', $this->flows($c)->last()->reason);
    }

    public function test_a_win_that_takes_the_studio_past_its_stopping_limit_says_so_and_is_still_held_not_refused(): void
    {
        $caps = ['studio_hold_hour' => 500, 'studio_block_hour' => 1000];
        $a = $this->player(1000);
        $sa = $this->newSession();
        $this->submit($a, $sa, 100, 1, $caps, self::STUDIO);
        $first = $this->submit($a, $sa, 900, 2, $caps, self::STUDIO);
        $this->assertNull($first->block, 'asked 900, bet 100: net 800, under 1000');
        $this->assertSame(['held', 'studio_hour_cap', 600, 300], [$first->reason, $this->flows($a)->last()->reason, (int) $this->flows($a)->last()->credited, (int) $this->flows($a)->last()->held]);

        $b = $this->player(1000);
        $sb = $this->newSession();
        $this->submit($b, $sb, 100, 1, $caps, self::STUDIO);
        $second = $this->submit($b, $sb, 700, 2, $caps, self::STUDIO);

        $this->assertSame(StudioWallet::STUDIO_HOUR_BLOCK, $second->block);
        $this->assertTrue($second->ok, 'the provider is answered with success, the win is held');
        $this->assertSame(900, $second->balance);
        $this->assertSame([0, 700], [(int) $this->flows($b)->last()->credited, (int) $this->flows($b)->last()->held]);
    }

    public function test_the_day_has_its_own_stopping_limit(): void
    {
        $caps = ['studio_hold_day' => 500, 'studio_block_day' => 1000];
        $a = $this->player(1000);
        $sa = $this->newSession();
        $this->submit($a, $sa, 100, 1, $caps, self::STUDIO);

        $this->assertSame(StudioWallet::STUDIO_DAY_BLOCK, $this->submit($a, $sa, 1200, 2, $caps, self::STUDIO)->block);
    }

    public function test_a_repeat_a_refusal_and_a_bet_ask_nothing_of_the_studio(): void
    {
        $caps = ['studio_hold_hour' => 1000];
        $a = $this->player(1000);
        $s = $this->newSession();
        $this->submit($a, $s, 100, 1, $caps, self::STUDIO);
        $this->submit($a, $s, 400, 2, $caps, self::STUDIO);
        $this->assertSame('duplicate', $this->submit($a, $s, 400, 2, $caps, self::STUDIO)->reason);
        $this->submit($a, $s, 5000, 1, $caps, self::STUDIO);          // refused: more than the balance
        $this->assertSame('ok', $this->submit($a, $s, 600, 2, $caps, self::STUDIO)->reason, '400 + 600 - 100 = 900 of 1000: the repeat did not count');
    }

    /**
     * The studio's row is locked for the length of a win (MySQL only), so two players winning at once cannot both
     * read the same totals.
     */
    public function test_the_studios_row_is_locked_while_a_win_counts(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('row lock probe needs MySQL');
        }
        config(['database.connections.mysql_b' => config('database.connections.mysql')]);
        DB::table('f_games_utd__studios')->where('provider_code', 'qa-lock')->delete();
        DB::table('f_games_utd__studios')->insert(['provider_code' => 'qa-lock', 'number' => 4101, 'enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1, [], 4101);

        $fired = false;
        $probe = null;
        DB::listen(function ($q) use (&$fired, &$probe) {
            if ($fired || $q->connectionName !== 'mysql' || ! preg_match('/from `f_games_utd__studios`.*for update/is', $q->sql)) {
                return;
            }
            $fired = true;
            $b = DB::connection('mysql_b');
            $b->statement('SET SESSION innodb_lock_wait_timeout = 1');
            try {
                $b->table('f_games_utd__studios')->where('provider_code', 'qa-lock')->update(['updated_at' => now()]);
                $probe = 'second connection changed the studio row that the win holds';
            } catch (\Illuminate\Database\QueryException) {
                $probe = 'locked';
            }
        });

        try {
            $this->submit($u, $s, 50, 2, [], 4101);
        } finally {
            DB::table('f_games_utd__studios')->where('provider_code', 'qa-lock')->delete();
        }

        $this->assertTrue($fired, 'the win never selected the studio row FOR UPDATE: no lock at all');
        $this->assertSame('locked', $probe, (string) $probe);
    }

    public function test_a_huge_forged_win_above_the_single_limit_is_held_and_does_not_stop_the_studio(): void
    {
        $caps = ['studio_hold_hour' => 500, 'studio_block_hour' => 1000, 'studio_hold_day' => 500, 'studio_block_day' => 1000];
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 1, 1, $caps, self::STUDIO);

        $r = $this->submit($u, $s, 9_000_002, 2, $caps, self::STUDIO);

        $this->assertTrue($r->ok);
        $this->assertSame('held', $r->reason);
        $this->assertNull($r->block, 'one forged call of a huge amount must not close the studio for everybody');
        $f = $this->flows($u)->last();
        $this->assertSame(['held', 'single_cap', 0, 9_000_002], [$f->status, $f->reason, (int) $f->credited, (int) $f->held]);
        $this->assertSame(999, $this->balance($u));
    }

    public function test_after_such_a_win_an_honest_win_is_paid_and_does_not_stop_the_studio_by_the_day(): void
    {
        $caps = ['studio_hold_hour' => 500, 'studio_block_hour' => 1000, 'studio_hold_day' => 500, 'studio_block_day' => 1000];
        $a = $this->player(1000);
        $sa = $this->newSession();
        $this->submit($a, $sa, 1, 1, $caps, self::STUDIO);
        $this->submit($a, $sa, 30_000_002, 2, $caps, self::STUDIO);
        $b = $this->player(1000);
        $sb = $this->newSession();
        $this->submit($b, $sb, 100, 1, $caps, self::STUDIO);

        $r = $this->submit($b, $sb, 200, 2, $caps, self::STUDIO);

        $this->assertSame(['ok', 1100], [$r->reason, $r->balance], 'the huge held win is not in the day\'s net');
        $this->assertNull($r->block);
    }

    /** One account adds at most its own day limit to the studio's net, so it cannot reach the block alone. */
    public function test_one_player_adds_at_most_his_day_cap_to_the_studios_net(): void
    {
        $caps = ['max_net_win_per_day' => 100, 'studio_hold_hour' => 50, 'studio_block_hour' => 250];
        $out = [];
        foreach ([1, 2, 3] as $_) {
            $u = $this->player(1000);
            $s = $this->newSession();
            $this->submit($u, $s, 1, 1, $caps, self::STUDIO);
            $out[] = $this->submit($u, $s, 1200, 2, $caps, self::STUDIO);
        }

        $this->assertNull($out[0]->block, 'asked 1200 but counted 100: net 99');
        $this->assertNull($out[1]->block, 'net 198');
        $this->assertSame(StudioWallet::STUDIO_HOUR_BLOCK, $out[2]->block, 'the third account takes it to 297, past 250');
    }

    public function test_one_account_sending_many_wins_just_under_the_single_limit_never_reaches_the_block_alone(): void
    {
        $caps = ['max_net_win_per_day' => 3_000_000, 'studio_hold_hour' => 3_000_000, 'studio_block_hour' => 9_000_000, 'studio_hold_day' => 10_000_000, 'studio_block_day' => 30_000_000];
        $u = $this->player(10);
        $s = $this->newSession();
        $this->submit($u, $s, 1, 1, $caps, self::STUDIO);

        for ($i = 0; $i < 14; $i++) {
            $this->assertNull($this->submit($u, $s, 999_999 - $i, 2, $caps, self::STUDIO)->block, 'call ' . ($i + 1));
        }

        $this->assertLessThanOrEqual(10 + 3_000_000, $this->balance($u), 'and he was paid at most his own cap');
    }

    public function test_in_full_hold_every_win_is_held_and_one_above_the_single_limit_keeps_its_reason(): void
    {
        $caps = ['full_hold' => true];
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1, $caps, self::STUDIO);

        $small = $this->submit($u, $s, 5, 2, $caps, self::STUDIO);
        $huge = $this->submit($u, $s, 1_000_001, 2, $caps, self::STUDIO);

        $this->assertSame(['held', 900], [$small->reason, $small->balance]);
        $this->assertSame(['held', 900], [$huge->reason, $huge->balance]);
        $this->assertNull($small->block, 'the state is on already: nothing to announce again');
        $lines = $this->flows($u)->where('type', 2)->values();
        $this->assertSame(['studio_full_hold', 0, 5], [$lines[0]->reason, (int) $lines[0]->credited, (int) $lines[0]->held]);
        $this->assertSame(['single_cap', 0, 1_000_001], [$lines[1]->reason, (int) $lines[1]->credited, (int) $lines[1]->held]);
    }

    public function test_after_a_lift_only_what_is_asked_from_then_on_counts_for_the_block(): void
    {
        $caps = ['studio_hold_hour' => 500, 'studio_block_hour' => 1000];
        $a = $this->player(1000);
        $sa = $this->newSession();
        $this->submit($a, $sa, 100, 1, $caps, self::STUDIO);
        $this->assertSame(StudioWallet::STUDIO_HOUR_BLOCK, $this->submit($a, $sa, 1500, 2, $caps, self::STUDIO)->block);

        $this->travel(5)->seconds();
        $lifted = now()->getTimestamp();
        $b = $this->player(1000);
        $sb = $this->newSession();
        $this->submit($b, $sb, 100, 1, $caps + ['full_hold_lifted_at' => $lifted], self::STUDIO);

        $this->assertNull($this->submit($b, $sb, 200, 2, $caps + ['full_hold_lifted_at' => $lifted], self::STUDIO)->block, 'the 1500 asked before the lift are the past');
    }

    /**
     * The state of the full hold is asked AFTER the studio's row is locked, so a change that committed meanwhile is
     * seen.
     */
    public function test_the_full_hold_is_read_after_the_studios_row_is_locked(): void
    {
        $locked = false;
        DB::listen(function ($q) use (&$locked) {
            if (str_contains($q->sql, 'f_games_utd__studios')) {
                $locked = true;
            }
        });
        $u = $this->player(1000);
        $s = $this->newSession();
        $this->submit($u, $s, 100, 1, [], self::STUDIO);
        $asked = null;
        $state = function () use (&$locked, &$asked): array {
            $asked = $locked;

            return ['full_hold' => $locked, 'full_hold_lifted_at' => null];
        };
        $locked = false;

        $r = $this->submit($u, $s, 50, 2, ['full_hold_state' => $state], self::STUDIO);

        $this->assertTrue($asked, 'the state was asked before the studio row was read: it could be stale');
        $this->assertSame('held', $r->reason, 'and the state that was true at that moment is the one used');
    }
}
