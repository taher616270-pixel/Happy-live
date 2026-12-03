<?php

namespace Modules\Wallet\Tests\Feature\Gifts;

use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Helpers\UserCoinLogHelper;
use Modules\Wallet\Jobs\LogUserCumulativeCoinProfit;
use App\Models\User;
use Modules\Wallet\Entities\UserCoinLog;
use Illuminate\Support\Facades\DB;
use Tests\Support\AfterCommitAwareFakeQueue;
use Tests\TestCase;

/**
 * meow-live-backend#212: UserCoinLogHelper::logByType()'s
 * MEDIUM-3 fallback (see UserCoinLogHelperDispatchFallbackTest) treats every
 * dispatch() throw the same way — run handle() synchronously. That is
 * correct when the push never reached the queue (the sibling test), but
 * dispatch() can also throw AFTER the job genuinely reached the queue (the
 * push succeeded, only the acknowledgement was lost, e.g. the Redis
 * connection drops while reading the reply). In that case a worker will
 * eventually run the SAME job for real, and the synchronous fallback here
 * would write the ledger row a second time — for LogUserCumulativeCoinProfit
 * that means silently double-adding the amount onto an already-correct row,
 * not just a duplicate row.
 *
 * No DatabaseTransactions/RefreshDatabase here on purpose, matching
 * UserCoinLogHelperDispatchFallbackTest: the guarded callback under test
 * only runs on a REAL top-level commit.
 */
class UserCoinLogHelperFallbackDuplicateGuardTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('This ordering only exists on a real DB connection with a transactions manager.');
        }
    }

    public function test_a_lost_ack_after_a_successful_push_does_not_double_write_the_merged_row(): void
    {
        $fake = new AfterCommitAwareFakeQueue(
            $this->app,
            null,
            function ($job) {
                if ($job instanceof LogUserCumulativeCoinProfit) {
                    throw new \Exception('Simulated: push reached the queue, ack lost on the way back');
                }
            }
        );
        $this->app->instance('queue', $fake);

        $user = User::factory()->create();

        // No RefreshDatabase/DatabaseTransactions on this test class (real
        // commits are required to exercise AfterCommit::guarded), so
        // coin_log_dispatch_claims accumulates rows left by earlier test
        // runs in the same database - assert on the delta this test itself
        // produces, not the table's absolute count.
        $claimsBefore = DB::table('coin_log_dispatch_claims')->count();

        DB::transaction(function () use ($user) {
            UserCoinLogHelper::logByType(
                $user->id,
                100,
                0,
                UserCoinLogType::COIN_GAME,
            );
        });

        // The synchronous fallback ran (it always does when the push
        // throws), so exactly one row must exist from it.
        $this->assertDatabaseHas('user_coin_logs', [
            'user_id'  => $user->id,
            'type'     => UserCoinLogType::COIN_GAME->value,
            'sub_type' => 'coin_game_users',
            'amount'   => 100,
        ]);
        $this->assertSame(
            1,
            UserCoinLog::where('user_id', $user->id)->count(),
            'the synchronous fallback must write exactly one row.'
        );

        // Now simulate the worker eventually picking up the job that DID
        // reach the queue and running it for real, with the identical
        // dispatch key the helper generated.
        $pushedJob = $fake->pushed(LogUserCumulativeCoinProfit::class)[0] ?? null;
        $this->assertNotNull($pushedJob, 'the job must still have been recorded as pushed.');

        $pushedJob->handle();

        $this->assertSame(
            1,
            UserCoinLog::where('user_id', $user->id)->count(),
            'the worker re-running the same dispatch key must not double-write or double-merge the amount.'
        );
        $this->assertDatabaseHas('user_coin_logs', [
            'user_id'  => $user->id,
            'type'     => UserCoinLogType::COIN_GAME->value,
            'sub_type' => 'coin_game_users',
            'amount'   => 100,
        ]);

        $this->assertSame(
            1,
            DB::table('coin_log_dispatch_claims')->count() - $claimsBefore,
            'exactly one dispatch key must be claimed across the fallback run and the later worker re-run.'
        );
    }
}
