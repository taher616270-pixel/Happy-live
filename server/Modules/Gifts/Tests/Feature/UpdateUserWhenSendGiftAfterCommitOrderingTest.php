<?php

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\AgencyApp\Jobs\IncreaseDiamondJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\AfterCommitAwareFakeQueue;
use Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
use Tests\TestCase;

/**
 * CRITICAL-1 (adversarial review, 2026-09-24): every afterCommit callback on a
 * MySQL connection - Queue::push() included, since ->afterCommit() just calls
 * DatabaseTransactionsManager::addCallback() - lands in the SAME array as
 * every other one, and DatabaseTransactionRecord::executeCallbacks() runs it
 * with a bare foreach and no try/catch (vendor/laravel/framework/src/
 * Illuminate/Database/DatabaseTransactionRecord.php:66-71). One callback that
 * throws stops every callback registered after it - including the guarded
 * notification callbacks the gift surfaces (Reals/Moment/VipCommon) wrap in
 * their own try/catch, because that guard never gets a turn to run.
 *
 * Measured on the real path (Redis unavailable in this sandbox): a real gift
 * send threw Predis\Connection\ConnectionException out of the queue push at
 * UpdateUserWhenSendGift::update() line 58 and the caller's DB::afterCommit()
 * notification callback (Reals:152 / Moment:187) never fired, despite the
 * charge and the credit having already committed.
 *
 * LOW-1 (adversarial review, 2026-09-24): this used to bind a QueueFake
 * subclass. QueueFake::push() records the job directly and never calls
 * Illuminate\Queue\Queue::enqueueUsing() - the one place ->afterCommit() is
 * actually honoured - so it could not tell "deferred to after the commit"
 * apart from "fired immediately". IncreaseDiamondJob is dispatched from
 * inside UpdateUserWhenSendGift::update()'s own App\Support\AfterCommit::
 * guarded() (a DB::afterCommit() closure, unaffected by that gap), so this
 * test's assertion was already sound either way - but a bare
 * ->afterCommit()-chained dispatch elsewhere, tested the same way, would have
 * read as "deferred" while actually firing mid-transaction. Now on
 * Tests\Support\AfterCommitAwareFakeQueue, which routes through the real
 * push() -> enqueueUsing() plumbing every production driver uses.
 */
class UpdateUserWhenSendGiftAfterCommitOrderingTest extends TestCase
{
    use CleansCommittedGiftRows;

    // No DatabaseTransactions/RefreshDatabase here on purpose: this test's
    // whole point is a REAL top-level commit (DatabaseTransactionsManager
    // only runs afterCommit callbacks when the level reaches 0), so wrapping
    // the test itself in an outer transaction would defer every callback
    // until a rollback that never fires them at all. Rows created here are
    // real inserts against a throwaway test database.

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('This ordering only exists on a real DB connection with a transactions manager.');
        }
    }

    public function test_a_callback_registered_after_a_failing_diamond_queue_push_still_runs(): void
    {
        // agency_id => 0 (not the factory default, which may be null):
        // IncreaseDiamondJob::__construct() types this int, and the point of
        // this test is the fake queue push throwing - not an unrelated
        // constructor TypeError on a null value.
        $receiver = User::factory()->create(['agency_id' => 0]);

        $this->app->instance('queue', new AfterCommitAwareFakeQueue($this->app, function ($job) {
            if ($job instanceof IncreaseDiamondJob) {
                throw new \Exception('Simulated Predis\Connection\ConnectionException: Redis unavailable');
            }
        }));

        $notificationRan = false;

        DB::transaction(function () use ($receiver, &$notificationRan) {
            (new UpdateUserWhenSendGift())->update(100, $receiver, 'k-' . uniqid());

            // Same shape as Reals/Moment: registered strictly AFTER the
            // diamond job's ->afterCommit() dispatch, inside the same
            // transaction, so it lands after it in the same callback list.
            DB::afterCommit(function () use (&$notificationRan) {
                $notificationRan = true;
            });
        });

        $this->assertTrue(
            $notificationRan,
            'a callback registered after a failing afterCommit dispatch must still run - '
            . 'the money already committed by the time the queue push failed, so the '
            . 'notification the user actually sees must not be starved by it.'
        );
    }
}
