<?php

namespace Modules\Wallet\Tests\Feature\Gifts;

use Modules\Wallet\Jobs\LogUserCoinProfit;
use Modules\Wallet\Jobs\LogUserCumulativeCoinProfit;
use App\Models\User;
use Modules\Wallet\Entities\UserCoinLog;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Yusuf's review of #364: PHPUnit\Framework\AssertionFailedError extends
 * \RuntimeException, so a `catch (\RuntimeException $e)` around a
 * `$this->fail()` swallows the fail() itself - the assertion silently does
 * nothing. Confirmed by Yusuf: widening LogUserCumulativeCoinProfit's catch
 * to \Throwable made all 6 related tests pass while the job silently
 * stopped both writing AND failing (worse than the original bug: no retry,
 * no failed_jobs, nothing). A dedicated exception that does NOT extend
 * \RuntimeException (or anything PHPUnit itself throws) is the fix: no
 * catch block written against it can ever accidentally catch a PHPUnit
 * assertion failure instead of the simulated crash.
 */
class SimulatedCrashBetweenClaimAndWrite extends \Exception
{
}

/**
 * meow-live-backend#364 (adversarial review of #212's fix):
 * coin_log_dispatch_claims' INSERT and the ledger write it guards used to be
 * two separate, independently-committed statements. A crash between them
 * (worker killed, OOM, deploy) left the claim permanently committed with no
 * row (or merge) ever written behind it — every future retry saw the claim,
 * skipped, and the ledger entry for real, already-spent money was gone for
 * good, with no error anywhere.
 *
 * Fixed by wrapping the claim insert and the ledger write in one
 * DB::transaction(): a throw between them (simulated here via a `creating`
 * hook on UserCoinLog, at the exact point a real crash would land — see
 * MEMORY.md's race-simulation-event-timing lesson) rolls the claim back
 * along with everything else, so a retry with the SAME key starts clean
 * instead of finding an unrecoverable claim with nothing behind it.
 *
 * No RefreshDatabase/DatabaseTransactions on purpose: DB::transaction()'s
 * own rollback is exactly the mechanism under test, and wrapping the test
 * itself in an outer transaction would hide a real, uncommitted rollback
 * behind the test's own transaction boundary.
 */
class CoinLogDispatchClaimAtomicWithWriteTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('This ordering only exists on a real DB connection with transactions.');
        }
    }

    public function test_a_crash_between_the_claim_and_the_insert_leaves_nothing_behind_and_a_retry_writes_the_row(): void
    {
        $user = User::factory()->create();
        $dispatchKey = (string) \Illuminate\Support\Str::uuid();

        $shouldCrash = true;
        UserCoinLog::creating(function () use (&$shouldCrash) {
            if ($shouldCrash) {
                throw new SimulatedCrashBetweenClaimAndWrite('simulated crash: worker killed after the claim insert, before the ledger row commits');
            }
        });

        $job = new LogUserCoinProfit($user->id, 0, 100, 0, 'gifts', 'gift_logs', 'gift', now(), $dispatchKey);

        $threw = false;
        try {
            $job->handle();
        } catch (SimulatedCrashBetweenClaimAndWrite $e) {
            $threw = true;
            $this->assertSame('simulated crash: worker killed after the claim insert, before the ledger row commits', $e->getMessage());
        }
        $this->assertTrue($threw, 'the crash must propagate out of handle() - a swallowed crash is a silently lost row with no retry and no failed_jobs entry');

        $this->assertSame(
            0,
            DB::table('coin_log_dispatch_claims')->where('dispatch_key', $dispatchKey)->count(),
            'the claim must be rolled back along with the ledger write it never actually committed with.'
        );
        $this->assertSame(0, UserCoinLog::where('user_id', $user->id)->count());

        // The retry: the crash is gone (this is what "the worker restarts, or
        // the queue's own retry re-runs the job" looks like), same key.
        $shouldCrash = false;
        $job->handle();

        $this->assertSame(
            1,
            DB::table('coin_log_dispatch_claims')->where('dispatch_key', $dispatchKey)->count(),
            'the retry must be free to claim the same key - nothing was left behind by the crashed attempt.'
        );
        $this->assertDatabaseHas('user_coin_logs', [
            'user_id' => $user->id,
            'type'    => 'gifts',
            'amount'  => 100,
        ]);
        $this->assertSame(1, UserCoinLog::where('user_id', $user->id)->count());
    }

    public function test_a_crash_between_the_claim_and_the_merge_leaves_nothing_behind_and_a_retry_merges(): void
    {
        $user = User::factory()->create();
        $dispatchKey = (string) \Illuminate\Support\Str::uuid();

        $shouldCrash = true;
        UserCoinLog::creating(function () use (&$shouldCrash) {
            if ($shouldCrash) {
                throw new SimulatedCrashBetweenClaimAndWrite('simulated crash: worker killed after the claim insert, before the merge commits');
            }
        });

        $job = new LogUserCumulativeCoinProfit($user->id, 0, 100, 0, 'coin_game', 'coin_game_users', 'coin_game', now(), $dispatchKey);

        $threw = false;
        try {
            $job->handle();
        } catch (SimulatedCrashBetweenClaimAndWrite $e) {
            $threw = true;
        }
        $this->assertTrue($threw, 'the crash must propagate out of handle() - a swallowed crash is a silently lost row with no retry and no failed_jobs entry');

        $this->assertSame(
            0,
            DB::table('coin_log_dispatch_claims')->where('dispatch_key', $dispatchKey)->count(),
            'the claim must be rolled back along with the merge it never actually committed with.'
        );
        $this->assertSame(0, UserCoinLog::where('user_id', $user->id)->count());

        $shouldCrash = false;
        $job->handle();

        $this->assertSame(
            1,
            DB::table('coin_log_dispatch_claims')->where('dispatch_key', $dispatchKey)->count()
        );
        $this->assertDatabaseHas('user_coin_logs', [
            'user_id' => $user->id,
            'type'    => 'coin_game',
            'amount'  => 100,
        ]);
        $this->assertSame(1, UserCoinLog::where('user_id', $user->id)->count());
    }
}
