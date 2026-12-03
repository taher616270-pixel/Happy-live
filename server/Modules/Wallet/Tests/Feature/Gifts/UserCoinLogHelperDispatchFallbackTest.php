<?php

namespace Modules\Wallet\Tests\Feature\Gifts;

use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Helpers\UserCoinLogHelper;
use Modules\Wallet\Jobs\LogUserCoinProfit;
use App\Models\User;
use Modules\Wallet\Entities\UserCoinLog;
use Illuminate\Support\Facades\DB;
use Tests\Support\AfterCommitAwareFakeQueue;
use Tests\TestCase;

/**
 * MEDIUM-3 (adversarial review, 2026-09-24): UserCoinLogHelper::logByType()
 * dispatches the ledger row's queue job inside App\Support\AfterCommit::
 * guarded() - which protects every OTHER callback on the same afterCommit
 * list from a failing push, but previously left the ledger entry itself
 * unwritten: the dispatch failure was only logged, and the job never ran
 * (no failed_jobs row - it was never enqueued). On ~30 call sites logging a
 * financial transaction, a Redis blip at the wrong moment silently dropped
 * the audit row for money that had already committed. Fixed by running the
 * job's own handle() synchronously as a fallback when the push itself fails.
 *
 * No DatabaseTransactions/RefreshDatabase here on purpose, matching every
 * other AfterCommit test in this directory: the guarded callback under test
 * only runs on a REAL top-level commit.
 */
class UserCoinLogHelperDispatchFallbackTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('This ordering only exists on a real DB connection with a transactions manager.');
        }
    }

    public function test_the_ledger_row_is_still_written_when_the_queue_push_fails(): void
    {
        $fake = new AfterCommitAwareFakeQueue($this->app, function ($job) {
            if ($job instanceof LogUserCoinProfit) {
                throw new \Exception('Simulated Predis\Connection\ConnectionException: Redis unavailable');
            }
        });
        $this->app->instance('queue', $fake);

        $user = User::factory()->create();

        $laterCallbackRan = false;

        DB::transaction(function () use ($user, &$laterCallbackRan) {
            UserCoinLogHelper::logByType(
                $user->id,
                100,
                0,
                UserCoinLogType::GIFT,
            );

            DB::afterCommit(function () use (&$laterCallbackRan) {
                $laterCallbackRan = true;
            });
        });

        $this->assertTrue(
            $laterCallbackRan,
            'a callback registered after a failing ledger job push must still run.'
        );

        $this->assertDatabaseHas('user_coin_logs', [
            'user_id'   => $user->id,
            'type'      => UserCoinLogType::GIFT->value,
            'sub_type'  => 'gift_logs',
            'amount'    => 100,
        ]);
    }
}
