<?php

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Services\GiftPayment;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Support\Gifts\FeedGifts;
use App\Facades\CustomNotification;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Moment\Http\Controllers\MomentUserGiftsController;
use Modules\Reals\Http\Controllers\RealsUserGiftsController;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Helpers\VipCommon;
use Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
use Tests\TestCase;

/**
 * MEDIUM-1 (adversarial review, 2026-09-24): the three afterCommit guards
 * (VipCommon::createUserVip, RealsUserGiftsController::store,
 * MomentUserGiftsController::store) caught \Throwable correctly but logged
 * `'error' => $e->getMessage()`. getMessage() on a TypeError or an
 * ArgumentCountError is a bare string with no class, file, or line - Laravel's
 * logger serialises all of that when the VALUE is the Throwable itself
 * (`'exception' => $e`), which getMessage() throws away. Fixed to pass the
 * exception object, not its message.
 */
class AfterCommitFailureLogsCarryTheThrowableTest extends TestCase
{
    use CleansCommittedGiftRows;

    // No DatabaseTransactions/RefreshDatabase here on purpose: the guarded
    // callbacks under test only run on a REAL top-level commit (see
    // UpdateUserWhenSendGiftAfterCommitOrderingTest), so wrapping the test in
    // an outer transaction would mean they never run at all - and Log::error
    // would never be called, failing every assertion here as "not invoked"
    // rather than on the content it logs.

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }
    }

    private function assertLoggedTheThrowableNotItsMessage(string $expectedMessage): void
    {
        Log::shouldReceive('error')
            ->once()
            ->withArgs(function ($message, $context) use ($expectedMessage) {
                return $message === $expectedMessage
                    && isset($context['exception'])
                    && $context['exception'] instanceof \Throwable
                    && !array_key_exists('error', $context);
            });
    }

    public function test_reels_gift_notification_failure_logs_the_exception_object(): void
    {
        $this->assertLoggedTheThrowableNotItsMessage('ReelNotifier::gift failed after a committed gift');

        $this->mock(\Modules\Reals\Services\ReelNotifier::class)->shouldReceive('gift')->once()->andThrow(new \RuntimeException('boom'));

        $sender = User::factory()->create(['coin_balance' => 100000]);
        $author = User::factory()->create(['total_diamond_received' => 0]);
        $gift   = Gift::factory()->create(['name' => 'QA-LOG-GIFT', 'price' => 100, 'type' => 2, 'vip_level' => 0]);
        $realId = DB::table('reals')->insertGetId([
            'user_id' => $author->id, 'url' => 'qa/reel.mp4', 'status' => 'ready',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $request = Request::create('/', 'POST', ['gift_id' => $gift->id, 'num' => 1]);
        $request->setUserResolver(fn () => $sender);

        (new RealsUserGiftsController())->store($request, $realId, tap(app(FeedGifts::class), fn () => $this->app->instance(UpdateUserWhenSendGift::class, app(UpdateUserWhenSendGift::class))));
    }

    public function test_moment_gift_notification_failure_logs_the_exception_object(): void
    {
        $this->assertLoggedTheThrowableNotItsMessage('MomentNotifier::gift failed after a committed gift');

        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->once()->andThrow(new \RuntimeException('boom'));

        $sender = User::factory()->create(['coin_balance' => 100000]);
        $author = User::factory()->create(['total_diamond_received' => 0]);
        $gift   = Gift::factory()->create(['name' => 'QA-LOG-GIFT2', 'price' => 100, 'type' => 2, 'vip_level' => 0]);
        $momentId = DB::table('moment')->insertGetId([
            'user_id' => $author->id, 'description' => 'QA-MOMENT',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $request = Request::create('/', 'POST', ['gift_id' => $gift->id, 'num' => 1]);
        $request->setUserResolver(fn () => $sender);

        (new MomentUserGiftsController())->store($request, $momentId, app(UpdateUserWhenSendGift::class));
    }

    public function test_vip_grant_notification_failure_logs_the_exception_object(): void
    {
        $this->assertLoggedTheThrowableNotItsMessage('VipCommon::createUserVip notification failed after a committed grant');

        // No Http::fake() call here on purpose: TestCase::setUp() enables
        // Http::preventStrayRequests(), so the FCM push inside the afterCommit
        // callback throws a real, unmocked PreventStrayRequestsException - the
        // same shape of "a Throwable came out of the notification step" the
        // guard exists to catch, without stubbing Common itself (a plain
        // static helper, not a facade).
        $user = User::factory()->create(['notification_id' => 'qa-fake-token']);
        $vip  = OVip::first() ?? OVip::create([
            'level' => 1, 'price' => 10, 'name' => 'QA-VIP', 'expire' => 30,
        ]);

        VipCommon::createUserVip($vip, $user, 30);
    }
}
