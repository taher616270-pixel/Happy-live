<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Money review, 11-04 (mariam, b2-b/c/d): a guard of the earnings ledger that no test noticed missing.
 *
 *  - extract() locks the user's row FIRST (InvitationEarnings, the line before the rows): without it an extract and a commission booking of the same
 *    inviter (InvitationCommission::book, from the queue) deadlock - MySQL error 1213 - in a real pair of processes.
 *  (The invitee's welcome-bonus claim and its two guards went with the fixed rewards, 11-16.)
 *
 * Real committed rows and two real PHP processes released together by a barrier file (Tests\Support\TwoProcessRace): one connection would hide a lock.
 * The ownership test is the same committed shape in one process. Everything made here is deleted in tearDown.
 */
final class InvitationMoneyRaceTest extends TestCase
{
    private const WORKER = 'Modules/Invitation/Tests/Support/invitation_money_worker.php';

    /** @var list<int> */
    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs MySQL row locks; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        // the workers read these committed rows: no expiry, a 10% commission, a limit nothing reaches
        foreach (['invitation_withdrawal_limit' => '100000', 'earn_from_invitation' => '10', 'invitation_code_date' => '0'] as $name => $value) {
            DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        }
        Cache::forget('all_configs');
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('user_coin_logs')->whereIn('user_id', $this->userIds)->delete();
            DB::table('user_earn_invitations')->whereIn('parent_id', $this->userIds)->delete();
            DB::table('user_earn_invitations')->whereIn('user_id', $this->userIds)->delete();
            DB::table('user_code_invitations')->whereIn('user_id', $this->userIds)->delete();
            DB::table('user_code_invitations')->whereIn('invited_id', $this->userIds)->delete();
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $this->userIds)->delete();
            DB::table('user_settings')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        parent::tearDown();
    }

    private function user(): User
    {
        $u = User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
        $this->userIds[] = $u->id;

        return $u;
    }

    private function earn(int $parent, ?int $user, string $type, string $amount, ?int $chargeId = null): int
    {
        return (int) DB::table('user_earn_invitations')->insertGetId([
            'parent_id' => $parent, 'user_id' => $user, 'source_type' => $type, 'amount' => $amount, 'charge_id' => $chargeId,
            'is_claimed' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    /** @return array{0: list<string>, 1: string} what each side answered, and the same as one line for the failure message */
    private function race(array $a, array $b, string $label): array
    {
        $r = TwoProcessRace::run(base_path(self::WORKER), $a, $b, options: ['ready' => true, 'timeout' => 90])[0];
        $outs = [trim($r['a']['out']), trim($r['b']['out'])];
        $why = "{$label}: a=" . $outs[0] . ' b=' . $outs[1] . ' ' . $r['a']['stderr'] . $r['b']['stderr'];
        foreach (['a', 'b'] as $side) {
            $this->assertSame(0, $r[$side]['exit'], "worker {$side} did not exit cleanly: " . $why);
            $this->assertFalse($r[$side]['timed_out'], "worker {$side} timed out: " . $why);
            $this->assertStringNotContainsString('EXC', $r[$side]['out'], "worker {$side} threw (a deadlock, 1213, fails one of the two): " . $why);
        }

        return [$outs, $why];
    }

    public function test_an_extract_and_a_commission_booking_of_one_inviter_at_once_do_not_deadlock_and_lose_or_double_nothing(): void
    {
        for ($round = 0; $round < 5; $round++) {
            $inviter = $this->user();
            DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => 1]);
            $invitee = $this->user();
            DB::table('user_code_invitations')->insert(['user_id' => $inviter->id, 'invited_id' => $invitee->id, 'invited_charge' => 0, 'user_percentage' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->earn($inviter->id, $invitee->id, 'charge_percentage', '30.00', 94000 + $round);
            $this->earn($inviter->id, null, 'charge_percentage', '20.00');
            $chargeId = (string) (95000 + $round);

            // the extract is held after it has locked and claimed the rows and the booking starts only then (see the worker): the booking arrives in that window every round
            [, $why] = $this->race(['extract_held', (string) $inviter->id], ['book_held', (string) $invitee->id, '500', $chargeId], "round {$round}");

            $rows = DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->get();
            $this->assertCount(3, $rows, 'the booking wrote exactly one new row: ' . $why);
            $this->assertSame(1, $rows->where('charge_id', (int) $chargeId)->count(), $why);
            $this->assertEquals(50.0, (float) $rows->where('charge_id', (int) $chargeId)->first()->amount, '10% of 500: ' . $why);
            $this->assertEquals((float) $rows->where('is_claimed', 1)->sum('amount'), (float) $this->balance($inviter->id), 'the coins credited must be the sum of the rows marked claimed: ' . $why);
            $this->assertEquals(50.0, (float) DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('user_percentage'), 'the counter of the inviter: ' . $why);
        }
    }

    /**
     * The retry itself, in one process: the first locking read of the open rows ends in the error MySQL answers a deadlock with (1213), as if the
     * other side had been chosen to win. The transaction must run again and pay once; one try would give the error to the app. The rows are
     * committed (a test inside a transaction makes the call a nested one, and a nested transaction is never retried).
     */
    public function test_extract_runs_again_after_a_deadlock_and_pays_once(): void
    {
        $inviter = $this->user();
        $invitee = $this->user();
        $this->earn($inviter->id, $invitee->id, 'charge_percentage', '10.00', 97001);
        $lost = 0;
        $armed = true;
        DB::listen(function ($query) use (&$lost, &$armed) {
            if ($armed && str_starts_with($query->sql, 'select') && str_contains($query->sql, '`user_earn_invitations`') && str_contains($query->sql, 'for update')) {
                $lost++;
                $armed = false;
                throw new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');
            }
        });
        $ledger = app(\Modules\Invitation\Services\InvitationEarnings::class);

        $extract = $ledger->extract($inviter->id);
        $this->assertSame('success', $extract['status'], 'the extract was given the deadlock instead of running again');
        $this->assertSame(10, $extract['claimed']);
        $this->assertSame(1, $lost, 'the extract lost its first try');
        $this->assertSame(10, $this->balance($inviter->id));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $inviter->id)->count(), 'one ledger line: paid once');
    }
}
