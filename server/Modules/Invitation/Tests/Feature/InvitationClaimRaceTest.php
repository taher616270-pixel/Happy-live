<?php

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use Modules\Invitation\Services\InvitationEarnings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * meow-live-backend#624: a commission was paid twice by two simultaneous requests (200 coins instead of 100 in 3 of 8 of Maryam's
 * two-process rounds). The per-earning claim route that showed it is gone (no caller); the same guarantee is pinned on extract().
 *
 * Real committed rows and two real PHP processes released together by a barrier file (no DatabaseTransactions: it
 * would put both claims on one connection and hide the race). The single-process tests pin the refusals.
 */
class InvitationClaimRaceTest extends TestCase
{
    /** @var list<int> */
    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs MySQL row locks; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }
        // extract() obeys the kill switch (a missing row = stopped) and the withdrawal limit; the workers read these committed rows
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(\App\Services\SettingsService::settingCacheKey('stop_invite_code'));
        DB::table('configs')->updateOrInsert(['name' => 'invitation_withdrawal_limit'], ['value' => '1000']);
        Cache::forget('all_configs');
        foreach (['users', 'user_earn_invitations', 'user_coin_logs'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->fail("table {$t} is missing in the test database: run php artisan migrate against it.");
            }
        }
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('user_coin_logs')->whereIn('user_id', $this->userIds)->delete();
            DB::table('user_earn_invitations')->whereIn('parent_id', $this->userIds)->delete();
            DB::table('user_earn_invitations')->whereIn('user_id', $this->userIds)->delete();
            DB::table('user_code_invitations')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        parent::tearDown();
    }

    private function user(int $coinBalance = 0): User
    {
        $u = User::factory()->create(['notification_id' => null, 'coin_balance' => $coinBalance]);
        $this->userIds[] = $u->id;

        return $u;
    }

    private function earning(int $parentId, string $amount = '100.00', int $claimed = 0, string $source = 'charge_percentage', ?int $userId = null): int
    {
        return (int) DB::table('user_earn_invitations')->insertGetId([
            'parent_id' => $parentId, 'user_id' => $userId, 'source_type' => $source, 'amount' => $amount,
            'is_claimed' => $claimed, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function coinBalance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function logs(int $userId): int
    {
        return DB::table('user_coin_logs')->where('user_id', $userId)->count();
    }

    public function test_two_simultaneous_extracts_of_one_users_earnings_pay_exactly_once(): void
    {
        $parent = $this->user(0);

        for ($round = 0; $round < 4; $round++) {
            DB::table('users')->where('id', $parent->id)->update(['coin_balance' => 0]);
            DB::table('user_coin_logs')->where('user_id', $parent->id)->delete();
            DB::table('user_earn_invitations')->where('parent_id', $parent->id)->delete();
            $this->earning($parent->id, '60.00');
            $this->earning($parent->id, '40.00');

            $args = [$parent->id];
            $r = TwoProcessRace::run(dirname(__DIR__, 4) . '/Modules/Invitation/Tests/Support/invitation_extract_worker.php', $args, $args, options: ['ready' => true])[0];
            $outs = [$r['a']['out'], $r['b']['out']];
            $why = 'round ' . $round . ': ' . json_encode($outs) . ' ' . $r['a']['stderr'] . $r['b']['stderr'];

            foreach (['a', 'b'] as $side) {
                $this->assertSame(0, $r[$side]['exit'], "worker {$side} did not exit cleanly: " . $why);
                $this->assertFalse($r[$side]['timed_out'], "worker {$side} timed out: " . $why);
                $this->assertStringNotContainsString('EXC', $r[$side]['out'], 'a deadlock (1213) fails one of the two: ' . $why);
            }
            sort($outs);
            $this->assertSame(['empty', 'success'], $outs, $why);
            $this->assertSame(100, $this->coinBalance($parent->id), 'paid once, not twice: ' . $why);
            $this->assertSame(1, $this->logs($parent->id), 'one ledger row: ' . $why);
            $this->assertSame(0, (int) DB::table('user_earn_invitations')->where('parent_id', $parent->id)->where('is_claimed', 0)->count(), $why);
        }
    }

    public function test_the_second_extract_in_a_row_pays_nothing_and_writes_nothing(): void
    {
        $parent = $this->user(5);
        $this->earning($parent->id, '40.00');
        $svc = app(InvitationEarnings::class);

        $this->assertSame('success', $svc->extract($parent->id)['status']);
        $this->assertSame(45, $this->coinBalance($parent->id));
        $this->assertSame(1, $this->logs($parent->id));

        $this->assertSame('empty', $svc->extract($parent->id)['status']);
        $this->assertSame(45, $this->coinBalance($parent->id), 'the second extract moved coins');
        $this->assertSame(1, $this->logs($parent->id), 'the second extract wrote a ledger row');
    }

    public function test_an_extract_takes_only_the_users_own_unclaimed_rows(): void
    {
        $owner = $this->user(0);
        $other = $this->user(7);
        $theirs = $this->earning($owner->id, '30.00');
        $already = $this->earning($other->id, '30.00', 1);
        $svc = app(InvitationEarnings::class);

        $this->assertSame('empty', $svc->extract($other->id)['status']);

        $this->assertSame(7, $this->coinBalance($other->id));
        $this->assertSame(0, $this->coinBalance($owner->id));
        $this->assertSame(0, (int) DB::table('user_earn_invitations')->where('id', $theirs)->value('is_claimed'), "the owner's earning was consumed by someone else's extract");
        $this->assertSame(1, (int) DB::table('user_earn_invitations')->where('id', $already)->value('is_claimed'));
        $this->assertSame(0, $this->logs($other->id) + $this->logs($owner->id));
    }

    /**
     * #631 (Maryam), and the 11-16 removal of the two fixed rewards: the rows an old server left (first_join_reward_host for the inviter, _invitee for
     * the invitee, both with the INVITER as parent_id) are history, never money. Nobody extracts them, the screen does not offer them, and nothing
     * claims the invitee's: fake accounts made with a code are what minted them.
     */
    public function test_the_old_join_reward_rows_are_never_paid_to_anyone(): void
    {
        $parent = $this->user(0);
        $invitee = $this->user(0);
        $this->earning($parent->id, '50.00');
        $host = $this->earning($parent->id, '200.00', 0, 'first_join_reward_host', $invitee->id);
        $bonus = $this->earning($parent->id, '70.00', 0, 'first_join_reward_invitee', $invitee->id);
        $svc = app(InvitationEarnings::class);

        $summary = $svc->summary($parent->id);
        $this->assertSame(50.0, $summary['accumulated_commission'], 'the screen offers a join reward');
        $this->assertSame(50.0, $summary['extractable_now']);
        $this->assertSame(50.0, $summary['total_earned'], 'an unpaid join reward is counted as earned');
        $this->assertArrayNotHasKey('invitee_bonus', $summary);
        $this->assertSame(50.0, (float) $svc->extract($parent->id)['claimed'], 'the inviter extracted a join reward');
        $this->assertSame(50, $this->coinBalance($parent->id));
        $this->assertSame([0, 0], [(int) DB::table('user_earn_invitations')->where('id', $host)->value('is_claimed'), (int) DB::table('user_earn_invitations')->where('id', $bonus)->value('is_claimed')], 'a join reward row was consumed');
        $this->assertSame('empty', $svc->extract($parent->id)['status']);
        $this->assertSame(0, $this->coinBalance($invitee->id));
        $this->assertFalse(method_exists($svc, 'claimInviteeBonus'), 'the invitee has nothing to claim');
        $this->assertSame(0, $this->logs($invitee->id));
    }

    public function test_the_balance_logged_as_before_is_the_one_the_coins_are_added_to(): void
    {
        $parent = $this->user(250);
        $this->earning($parent->id, '10.00');

        app(InvitationEarnings::class)->extract($parent->id);

        $this->assertSame(260, $this->coinBalance($parent->id));
        $log = DB::table('user_coin_logs')->where('user_id', $parent->id)->first();
        $this->assertNotNull($log);
        $this->assertEquals(250, $log->amount_before);
    }

    /** @return array{0:array,1:array} the two workers' results of one redeem race */
    private function redeemRace(int $parentA, int $invitedA, int $parentB, int $invitedB): array
    {
        $r = TwoProcessRace::run(dirname(__DIR__, 4) . '/Modules/Invitation/Tests/Support/invitation_redeem_worker.php', [$parentA, $invitedA], [$parentB, $invitedB], options: ['ready' => true])[0];
        foreach (['a', 'b'] as $side) {
            $this->assertSame(0, $r[$side]['exit'], "worker {$side}: " . $r['a']['stderr'] . $r['b']['stderr']);
            $this->assertFalse($r[$side]['timed_out']);
        }

        return [$r['a']['out'], $r['b']['out']];
    }

    public function test_two_unrelated_invitees_redeeming_at_once_both_get_in_without_a_deadlock(): void
    {
        for ($round = 0; $round < 4; $round++) {
            [$parentA, $parentB, $invitedA, $invitedB] = [$this->user(0)->id, $this->user(0)->id, $this->user(0)->id, $this->user(0)->id];
            $outs = $this->redeemRace($parentA, $invitedA, $parentB, $invitedB);

            $this->assertSame(['ok', 'ok'], $outs, 'a gap lock on a row that is not there made one of them fail: ' . json_encode($outs));
            $this->assertSame(2, DB::table('user_code_invitations')->whereIn('invited_id', [$invitedA, $invitedB])->count());
        }
    }

    public function test_the_same_invitee_redeeming_twice_at_once_is_invited_once(): void
    {
        for ($round = 0; $round < 4; $round++) {
            [$parentA, $parentB, $invited] = [$this->user(0)->id, $this->user(0)->id, $this->user(0)->id];
            $outs = $this->redeemRace($parentA, $invited, $parentB, $invited);
            sort($outs);

            $this->assertSame(['already', 'ok'], $outs, json_encode($outs));
            $this->assertSame(1, DB::table('user_code_invitations')->where('invited_id', $invited)->count(), 'two inviters for one invitee');
            $this->assertSame(0, DB::table('user_earn_invitations')->where('user_id', $invited)->count(), 'a redeem wrote a reward row');
        }
    }
}
