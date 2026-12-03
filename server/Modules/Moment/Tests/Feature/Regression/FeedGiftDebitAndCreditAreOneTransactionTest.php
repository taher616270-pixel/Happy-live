<?php

namespace Modules\Moment\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Support\Gifts\FeedGifts;
use App\Facades\CustomNotification;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Modules\Gifts\Entities\UserGift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Moment\Http\Controllers\MomentUserGiftsController;
use Modules\Reals\Http\Controllers\RealsUserGiftsController;

/**
 * A gift is one transaction, or it is a way to lose money.
 *
 * The gift service runs the whole sequence - the debit, the ledger row, the receiver's credit - inside one
 * DB::transaction(attempts: 3), and sends the push from DB::afterCommit so nothing is ever announced that did not commit.
 *
 * The two feed surfaces were plain statements in a row. Between the sender's
 * coins leaving and the author's diamonds arriving there were four writes and a
 * Firebase push, every one of them a place the request could die: a lock-wait
 * timeout, a deadlock on the receiver row, a PHP fatal, a worker killed
 * mid-request. Whatever had already run stayed run. The sender was charged, the
 * author was credited nothing, and NOTHING in the product notices - the two legs
 * are independent.
 *
 * These tests inject a failure in exactly that window - the receiver credit -
 * and ask what is left behind.
 *
 * Against the code before the fix they FAIL, and they fail saying the thing
 * that is wrong: the sender is down the price of the gift, the author's
 * diamonds are 0, the gift_logs row is written, the post shows the gift, and
 * the author has already had the push telling him it arrived.
 */
class FeedGiftDebitAndCreditAreOneTransactionTest extends RegressionTestCase
{
    use \Modules\Moment\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Gifts');
    }

    // ----------------------------- fixtures -----------------------------

    private function gift(float $price = 100, array $overrides = []): Gift
    {
        return Gift::factory()->create(array_merge([
            'name'      => 'QA-TXN-GIFT',
            'price'     => $price,
            'type'      => 2,
            'vip_level' => 0,
        ], $overrides));
    }

    private function momentOwnedBy(User $owner): int
    {
        return DB::table('moment')->insertGetId([
            'user_id'     => $owner->id,
            'description' => 'QA-MOMENT',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }

    private function reelOwnedBy(User $owner): int
    {
        return DB::table('reals')->insertGetId([
            'user_id'    => $owner->id,
            'url'        => 'qa/reel.mp4',
            'status'     => 'ready',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function request(Gift $gift, int $num, User $sender, ?string $type = null): Request
    {
        $payload = ['gift_id' => $gift->id, 'num' => $num];
        if ($type !== null) {
            $payload['type'] = $type;
        }

        $request = Request::create('/', 'POST', $payload);
        $request->setUserResolver(fn () => $sender);

        return $request;
    }

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function diamondsReceived(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('total_diamond_received');
    }

    private function bagQuantity(User $user, Gift $gift): int
    {
        return (int) DB::table('user_gifts')
            ->where('user_id', $user->id)
            ->where('gift_id', $gift->id)
            ->sum('quantity');
    }

    private function ledgerRowCount(User $sender): int
    {
        return DB::table('gift_logs')->where('sender_id', $sender->id)->count();
    }

    /**
     * The credit step, made to fail.
     *
     * This is not a contrived seam: update() is the last write of the send and
     * the one that hits the busiest row in the product - the receiver's users
     * row, which every other gift in flight is also incrementing. A deadlock or
     * a lock-wait timeout there is the most likely way a real send dies
     * halfway, and it is the ONE step whose failure the old code could not
     * survive: everything before it had already been written, and kept.
     */
    private function walletThatFailsOnTheCredit(): UpdateUserWhenSendGift
    {
        // a mock, not a subclass: whatever arguments the gifts give update() (the batch key came later), the credit still dies
        $wallet = \Mockery::mock(UpdateUserWhenSendGift::class)->makePartial();
        $wallet->shouldReceive('update')->andThrow(new \RuntimeException('QA: the request died on the receiver credit'));

        return $wallet;
    }

    /** @return \Throwable|null the exception the send died with */
    private function sendAndCatch(callable $send): ?\Throwable
    {
        try {
            $send();
        } catch (\Throwable $e) {
            return $e;
        }

        return null;
    }

    // --------------------------- moment: coins ---------------------------

    /**
     * THE BUG, on a moment paid for in coins.
     *
     * Before the fix: the sender is 500 coins poorer, the author has 0, and
     * both facts are permanent.
     */
    public function test_a_moment_send_that_dies_on_the_credit_takes_no_coins_from_the_sender(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->zeroOrMoreTimes();

        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $author   = $this->makeUser(['total_diamond_received' => 0]);
        $gift     = $this->gift(100);
        $momentId = $this->momentOwnedBy($author);

        $this->app->instance(UpdateUserWhenSendGift::class, $this->walletThatFailsOnTheCredit());

        $died = $this->sendAndCatch(fn () => (new MomentUserGiftsController())->store(
            $this->request($gift, 5, $sender),
            $momentId
        ));

        $this->assertInstanceOf(\RuntimeException::class, $died, 'The injected failure must reach the caller.');

        $this->assertSame(
            100000,
            $this->coins($sender),
            'A send that never credited the author must not have charged the sender. '
            . 'Before the fix the 500 coins were gone and nobody received them.'
        );

        $this->assertSame(0, $this->diamondsReceived($author), 'The author was never credited - correctly, the send failed.');

        $this->assertSame(
            0,
            $this->ledgerRowCount($sender),
            'A gift_logs row is a claim that money moved. Nothing moved, so there must be no row.'
        );

        $this->assertSame(
            0,
            DB::table('moment_user_gifts')->where('moment_id', $momentId)->count(),
            'The post must not show a gift that was rolled back.'
        );
    }

    /**
     * The push is the receiver's word that the gift arrived. It must not go out
     * for a send that did not happen.
     *
     * Before the fix the notification was sent BEFORE the credit was even
     * attempted, so this is the ordering the old code got exactly backwards.
     */
    public function test_a_moment_send_that_dies_on_the_credit_never_announces_the_gift(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->never();

        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $author   = $this->makeUser();
        $gift     = $this->gift(100);
        $momentId = $this->momentOwnedBy($author);

        $this->app->instance(UpdateUserWhenSendGift::class, $this->walletThatFailsOnTheCredit());

        $died = $this->sendAndCatch(fn () => (new MomentUserGiftsController())->store(
            $this->request($gift, 5, $sender),
            $momentId
        ));

        $this->assertNotNull($died, 'The send must fail for this test to mean anything.');
    }

    // ---------------------------- moment: bag ----------------------------

    /**
     * A bag send spends inventory, and inventory is money the sender already
     * paid. sendFromBagAndRemoveGift opens its OWN transaction, so before the
     * fix the units were destroyed by a commit of their own and the outer
     * failure could not take them back.
     */
    public function test_a_moment_bag_send_that_dies_on_the_credit_puts_the_units_back(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->zeroOrMoreTimes();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->gift(100);

        UserGift::create([
            'user_id'  => $sender->id,
            'gift_id'  => $gift->id,
            'quantity' => 5,
            'expire'   => 0,
        ]);

        $momentId = $this->momentOwnedBy($author);

        $this->app->instance(UpdateUserWhenSendGift::class, $this->walletThatFailsOnTheCredit());

        $died = $this->sendAndCatch(fn () => (new MomentUserGiftsController())->store(
            $this->request($gift, 2, $sender, 'bag'),
            $momentId
        ));

        $this->assertNotNull($died);

        $this->assertSame(
            5,
            $this->bagQuantity($sender, $gift),
            'The units must still be in the bag: nobody was credited for them.'
        );
    }

    // --------------------------- moment: happy ---------------------------

    /**
     * The other half of the proof: a transaction that rolls everything back is
     * useless if it also fails to commit. One real send, everything written,
     * announced exactly once.
     */
    public function test_a_moment_send_that_succeeds_still_commits_everything_and_announces_once(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->once();

        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $author   = $this->makeUser(['total_diamond_received' => 0]);
        $gift     = $this->gift(100);
        $momentId = $this->momentOwnedBy($author);

        (new MomentUserGiftsController())->store(
            $this->request($gift, 5, $sender),
            $momentId
        );

        $this->assertSame(99500, $this->coins($sender));
        $this->assertSame(500, $this->diamondsReceived($author));
        $this->assertSame(1, $this->ledgerRowCount($sender));
        $this->assertSame(1, DB::table('moment_user_gifts')->where('moment_id', $momentId)->count());
    }

    // ----------------------------- reel: coins ----------------------------

    /** A reel is the same kind of place, so it lost money the same way. */
    public function test_a_reel_send_that_dies_on_the_credit_takes_no_coins_from_the_sender(): void
    {
        $this->requireFeatures('Reals');
        $this->mock(\Modules\Reals\Services\ReelNotifier::class)->shouldReceive('gift')->zeroOrMoreTimes();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser(['total_diamond_received' => 0]);
        $gift   = $this->gift(100);
        $reelId = $this->reelOwnedBy($author);

        $this->app->instance(UpdateUserWhenSendGift::class, $this->walletThatFailsOnTheCredit());

        $died = $this->sendAndCatch(fn () => (new RealsUserGiftsController())->store(
            $this->request($gift, 5, $sender),
            $reelId
        ));

        $this->assertInstanceOf(\RuntimeException::class, $died);

        $this->assertSame(100000, $this->coins($sender), 'The sender must keep coins nobody received.');
        $this->assertSame(0, $this->diamondsReceived($author));
        $this->assertSame(0, $this->ledgerRowCount($sender));

        $this->assertSame(
            0,
            DB::table('real_user_gifts')->where('real_id', $reelId)->count(),
            'The reel must not show a gift that was rolled back.'
        );
    }

    public function test_a_reel_send_that_dies_on_the_credit_never_announces_the_gift(): void
    {
        $this->requireFeatures('Reals');
        $this->mock(\Modules\Reals\Services\ReelNotifier::class)->shouldReceive('gift')->never();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->gift(100);
        $reelId = $this->reelOwnedBy($author);

        $this->app->instance(UpdateUserWhenSendGift::class, $this->walletThatFailsOnTheCredit());

        $died = $this->sendAndCatch(fn () => (new RealsUserGiftsController())->store(
            $this->request($gift, 5, $sender),
            $reelId
        ));

        $this->assertNotNull($died);
    }

    public function test_a_reel_bag_send_that_dies_on_the_credit_puts_the_units_back(): void
    {
        $this->requireFeatures('Reals');
        $this->mock(\Modules\Reals\Services\ReelNotifier::class)->shouldReceive('gift')->zeroOrMoreTimes();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->gift(100);

        UserGift::create([
            'user_id'  => $sender->id,
            'gift_id'  => $gift->id,
            'quantity' => 5,
            'expire'   => 0,
        ]);

        $reelId = $this->reelOwnedBy($author);

        $this->app->instance(UpdateUserWhenSendGift::class, $this->walletThatFailsOnTheCredit());

        $died = $this->sendAndCatch(fn () => (new RealsUserGiftsController())->store(
            $this->request($gift, 2, $sender, 'bag'),
            $reelId
        ));

        $this->assertNotNull($died);
        $this->assertSame(5, $this->bagQuantity($sender, $gift));
    }

    public function test_a_reel_send_that_succeeds_still_commits_everything_and_announces_once(): void
    {
        $this->requireFeatures('Reals');
        $this->mock(\Modules\Reals\Services\ReelNotifier::class)->shouldReceive('gift')->once();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser(['total_diamond_received' => 0]);
        $gift   = $this->gift(100);
        $reelId = $this->reelOwnedBy($author);

        (new RealsUserGiftsController())->store(
            $this->request($gift, 5, $sender),
            $reelId
        );

        $this->assertSame(99500, $this->coins($sender));
        $this->assertSame(500, $this->diamondsReceived($author));
        $this->assertSame(1, $this->ledgerRowCount($sender));
        $this->assertSame(1, DB::table('real_user_gifts')->where('real_id', $reelId)->count());
    }
}
