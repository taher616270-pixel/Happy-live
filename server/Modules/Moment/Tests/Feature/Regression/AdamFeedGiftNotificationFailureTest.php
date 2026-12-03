<?php

namespace Modules\Moment\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Support\Gifts\FeedGifts;
use App\Facades\CustomNotification;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Moment\Http\Controllers\MomentUserGiftsController;
use Modules\Reals\Http\Controllers\RealsUserGiftsController;

/**
 * ADVERSARIAL REVIEW (adam, 2026-09-24) - the red/green cycle the executor
 * skipped on the two feed surfaces.
 *
 * The executor wrapped the DB::afterCommit() push in Reals and Moment in
 * try/catch and verified only that no existing test broke. "No test broke" is
 * not a guard: nothing in the suite generates the broken shape, so the next
 * person to tidy the try/catch away takes the bug back with zero red.
 *
 * These four tests generate it: the push throws, and the committed charge and
 * credit must still stand AND the caller must still be told success.
 */
class AdamFeedGiftNotificationFailureTest extends RegressionTestCase
{
    use \Modules\Moment\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Gifts');
    }

    private function gift(float $price = 100): Gift
    {
        return Gift::factory()->create([
            'name' => 'ADAM-NOTIF-GIFT', 'price' => $price, 'type' => 2, 'vip_level' => 0,
        ]);
    }

    private function momentOwnedBy(User $owner): int
    {
        return DB::table('moment')->insertGetId([
            'user_id' => $owner->id, 'description' => 'ADAM-MOMENT',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function reelOwnedBy(User $owner): int
    {
        return DB::table('reals')->insertGetId([
            'user_id' => $owner->id, 'url' => 'adam/reel.mp4', 'status' => 'ready',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function request(Gift $gift, int $num, User $sender): Request
    {
        $r = Request::create('/', 'POST', ['gift_id' => $gift->id, 'num' => $num]);
        $r->setUserResolver(fn () => $sender);

        return $r;
    }

    private function coins(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function diamonds(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('total_diamond_received');
    }

    // --------------------------------- reel ---------------------------------

    public function test_a_reel_gift_survives_a_throwing_push(): void
    {
        $this->requireFeatures('Reals');
        $this->mock(\Modules\Reals\Services\ReelNotifier::class)->shouldReceive('gift')
            ->once()
            ->andThrow(new \RuntimeException('ADAM: FCM timed out'));

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser(['total_diamond_received' => 0]);
        $gift   = $this->gift(100);
        $reelId = $this->reelOwnedBy($author);

        $response = (new RealsUserGiftsController())->store(
            $this->request($gift, 5, $sender),
            $reelId,
            tap(app(FeedGifts::class), fn () => $this->app->instance(UpdateUserWhenSendGift::class, app(UpdateUserWhenSendGift::class)))
        );

        $body = json_decode($response->getContent(), true);

        $this->assertTrue(
            (bool) ($body['success'] ?? false),
            'A committed reel gift must answer success even though the push threw. Got: '
            . $response->getContent()
        );

        $this->assertSame(99500, $this->coins($sender), 'The charge stands exactly once.');
        $this->assertSame(500, $this->diamonds($author), 'The author keeps the credit.');
        $this->assertSame(1, DB::table('real_user_gifts')->where('real_id', $reelId)->count());
        $this->assertSame(1, DB::table('gift_logs')->where('sender_id', $sender->id)->count());
    }

    public function test_a_reel_gift_is_not_charged_twice_when_the_push_throws(): void
    {
        $this->requireFeatures('Reals');
        $this->mock(\Modules\Reals\Services\ReelNotifier::class)->shouldReceive('gift')
            ->andThrow(new \RuntimeException('ADAM: FCM timed out'));

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser(['total_diamond_received' => 0]);
        $gift   = $this->gift(100);
        $reelId = $this->reelOwnedBy($author);

        (new RealsUserGiftsController())->store(
            $this->request($gift, 5, $sender),
            $reelId,
            tap(app(FeedGifts::class), fn () => $this->app->instance(UpdateUserWhenSendGift::class, app(UpdateUserWhenSendGift::class)))
        );

        $this->assertSame(
            1,
            DB::table('gift_logs')->where('sender_id', $sender->id)->count(),
            'The charge is written exactly once: the notification push throws AFTER the charge '
            . 'has already committed, so DB::transaction(attempts: 3) never sees it as a failure '
            . 'to retry — this is the same reason a throwing push can never trigger a replay, '
            . 'not evidence that attempts: 3 is what is guarding against one.'
        );
        $this->assertSame(99500, $this->coins($sender));
    }

    // -------------------------------- moment --------------------------------

    public function test_a_moment_gift_survives_a_throwing_push(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')
            ->once()
            ->andThrow(new \RuntimeException('ADAM: FCM timed out'));

        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $author   = $this->makeUser(['total_diamond_received' => 0]);
        $gift     = $this->gift(100);
        $momentId = $this->momentOwnedBy($author);

        $response = (new MomentUserGiftsController())->store(
            $this->request($gift, 5, $sender),
            $momentId,
            app(UpdateUserWhenSendGift::class)
        );

        $body = json_decode($response->getContent(), true);

        $this->assertTrue(
            (bool) ($body['success'] ?? false),
            'A committed moment gift must answer success even though the push threw. Got: '
            . $response->getContent()
        );

        $this->assertSame(99500, $this->coins($sender), 'The charge stands exactly once.');
        $this->assertSame(500, $this->diamonds($author), 'The author keeps the credit.');
        $this->assertSame(1, DB::table('moment_user_gifts')->where('moment_id', $momentId)->count());
    }

    public function test_a_moment_gift_is_not_charged_twice_when_the_push_throws(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')
            ->andThrow(new \RuntimeException('ADAM: FCM timed out'));

        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $author   = $this->makeUser(['total_diamond_received' => 0]);
        $gift     = $this->gift(100);
        $momentId = $this->momentOwnedBy($author);

        (new MomentUserGiftsController())->store(
            $this->request($gift, 5, $sender),
            $momentId,
            app(UpdateUserWhenSendGift::class)
        );

        $this->assertSame(
            1,
            DB::table('gift_logs')->where('sender_id', $sender->id)->count(),
            'The charge is written exactly once: the notification push throws AFTER the charge '
            . 'has already committed, so DB::transaction(attempts: 3) never sees it as a failure '
            . 'to retry — this is the same reason a throwing push can never trigger a replay, '
            . 'not evidence that attempts: 3 is what is guarding against one.'
        );
        $this->assertSame(99500, $this->coins($sender));
    }
}
