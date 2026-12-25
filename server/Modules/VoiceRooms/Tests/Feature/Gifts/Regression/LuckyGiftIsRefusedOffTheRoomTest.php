<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Support\Gifts\FeedGifts;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use App\Facades\CustomNotification;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Modules\Gifts\Entities\UserGift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Moment\Http\Controllers\MomentUserGiftsController;
use Modules\Reals\Http\Controllers\RealsUserGiftsController;
use PHPUnit\Framework\Attributes\Group;

/**
 * A lucky gift is refused everywhere it cannot be drawn.
 *
 * The lucky engine needs a room, so a lucky id is sent on the lucky path only. The ordinary path refuses it in a room, on a moment and on a
 * reel, on the server and not only in the app.
 *
 * The same questions are asked of all three places. Each place answers "gift not found" in its own feature's words (the same key in each, worded by
 * its owner), so the exact text asserted is the owner's.
 */
class LuckyGiftIsRefusedOffTheRoomTest extends RegressionTestCase
{
    // fixtures

    /** A lucky gift: type 6, the type the draw engine owns. */
    private function luckyGift(float $price = 100): Gift
    {
        return Gift::factory()->create([
            'name'      => 'QA-LUCKY-GIFT',
            'price'     => $price,
            'type'      => 6,
            'vip_level' => 0,
        ]);
    }

    /** An ordinary gift, so the guard can be shown to be about type 6 only. */
    private function normalGift(float $price = 100): Gift
    {
        return Gift::factory()->create([
            'name'      => 'QA-NORMAL-GIFT',
            'price'     => $price,
            'type'      => 2,
            'vip_level' => 0,
        ]);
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

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function diamondsReceived(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('total_diamond_received');
    }

    /** @return array<int, array<string, mixed>> */
    private function giftRowsFrom(User $sender): array
    {
        return DB::table('gift_logs')
            ->where('sender_id', $sender->id)
            ->orderBy('id')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    private function feedRequest(Gift $gift, int $num, User $sender, ?string $type = null): Request
    {
        $payload = ['gift_id' => $gift->id, 'num' => $num];
        if ($type !== null) {
            $payload['type'] = $type;
        }

        $request = Request::create('/', 'POST', $payload);
        $request->setUserResolver(fn () => $sender);

        return $request;
    }

    /**
     * The message the ROOM refuses a lucky id with - read by making the room
     * refuse one, not by copying the lang key into this file. The guard fires
     * before the room is looked up, so no room fixture is needed to reach it.
     */
    private function roomRefusalMessageFor(Gift $gift, User $sender): string
    {
        $request = Request::create('/', 'POST', [
            'id'    => $gift->id,
            'num'   => 1,
            'toUid' => (string) $sender->id,
        ]);
        $request->setUserResolver(fn () => $sender);

        try {
            app(GiftLogService::class)->sendGift($request, new UpdateUserWhenSendGift());
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        $this->fail('The room accepted a lucky gift on the normal path - the guard this test mirrors is gone.');
    }

    // the room

    /**
     * The behaviour the other two surfaces are being brought in line with. If
     * this ever stops holding, the two below are copying nothing.
     */
    public function test_the_room_refuses_a_lucky_gift_on_the_normal_gift_path(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $gift   = $this->luckyGift(100);

        $message = $this->roomRefusalMessageFor($gift, $sender);

        // The exact string, not "some message". roomRefusalMessageFor() catches
        // every Throwable, so a non-empty assertion is satisfied by ANY later
        // failure of the same request: delete the type-6 check and the send
        // falls through to `room does not exist` (this request carries no
        // room_id), which is non-empty, charges nothing and writes no row -
        // every other assertion here still passes. Verified: with the guard
        // removed this method was green.
        $this->assertSame(__('gifts::api_responses.giftNotFound'), $message);
        $this->assertSame(100000, $this->coins($sender), 'The room refuses before it charges anything.');
        $this->assertSame([], $this->giftRowsFrom($sender), 'A refused send writes no ledger row.');
    }

    // the moment

    /** A moment refuses a lucky gift with the room's own message, and charges nothing. */
    #[Group('needs:Moment')]
    #[Group('needs:Levels')]
    public function test_a_moment_refuses_a_lucky_gift_with_the_same_message_the_room_uses(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->luckyGift(100);

        $momentId = $this->momentOwnedBy($author);

        $response = (new MomentUserGiftsController())->store(
            $this->feedRequest($gift, 3, $sender),
            $momentId,
            new UpdateUserWhenSendGift()
        );

        $body = json_decode($response->getContent(), true);

        $this->assertFalse($body['success'], 'A lucky gift on a moment must be refused.');
        $this->assertSame(
            __('moment::api_responses.giftNotFound'),
            $body['message'],
            'The refusal is the moment\'s "gift not found", not another message.'
        );

        $this->assertSame(100000, $this->coins($sender), 'A refused send must not charge the sender.');
        $this->assertSame(0, $this->diamondsReceived($author), 'The author must not be credited at normal-gift rates.');
        $this->assertSame([], $this->giftRowsFrom($sender), 'A refused send writes no ledger row.');
        $this->assertSame(
            0,
            DB::table('moment_user_gifts')->where('moment_id', $momentId)->count(),
            'And nothing is shown under the post.'
        );
    }

    /**
     * The guard sits before payment, so it does not matter what the sender
     * claims to be paying with. A lucky gift sitting in the bag is refused too.
     */
    #[Group('needs:Moment')]
    public function test_a_moment_refuses_a_lucky_gift_even_out_of_the_bag(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->luckyGift(100);

        UserGift::create([
            'user_id'  => $sender->id,
            'gift_id'  => $gift->id,
            'quantity' => 5,
            'expire'   => 0,
        ]);

        $momentId = $this->momentOwnedBy($author);

        $response = (new MomentUserGiftsController())->store(
            $this->feedRequest($gift, 2, $sender, 'bag'),
            $momentId,
            new UpdateUserWhenSendGift()
        );

        $body = json_decode($response->getContent(), true);

        $this->assertFalse($body['success']);
        $this->assertSame(
            5,
            (int) DB::table('user_gifts')->where('user_id', $sender->id)->where('gift_id', $gift->id)->sum('quantity'),
            'A refused send takes nothing out of the bag either.'
        );
        $this->assertSame([], $this->giftRowsFrom($sender));
    }

    /** The guard is about type 6, not about moments. An ordinary gift still goes. */
    #[Group('needs:Moment')]
    public function test_a_moment_still_accepts_an_ordinary_gift(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->once();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->normalGift(100);

        $momentId = $this->momentOwnedBy($author);

        (new MomentUserGiftsController())->store(
            $this->feedRequest($gift, 2, $sender),
            $momentId,
            new UpdateUserWhenSendGift()
        );

        $this->assertSame(99800, $this->coins($sender));
        $this->assertCount(1, $this->giftRowsFrom($sender));
    }

    // the reel

    /** A reel is the same kind of place, so it refuses the same way. */
    #[Group('needs:Reals')]
    #[Group('needs:Levels')]
    public function test_a_reel_refuses_a_lucky_gift_with_the_same_message_the_room_uses(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->luckyGift(100);

        $reelId = $this->reelOwnedBy($author);

        $response = (new RealsUserGiftsController())->store(
            $this->feedRequest($gift, 3, $sender),
            $reelId,
            tap(app(FeedGifts::class), fn () => $this->app->instance(UpdateUserWhenSendGift::class, new UpdateUserWhenSendGift()))
        );

        $body = json_decode($response->getContent(), true);

        $this->assertFalse($body['success'], 'A lucky gift on a reel must be refused.');
        $this->assertSame(
            __('reals::api_responses.giftNotFound'),
            $body['message'],
            'The refusal is the reel\'s "gift not found", not another message.'
        );

        $this->assertSame(100000, $this->coins($sender));
        $this->assertSame(0, $this->diamondsReceived($author));
        $this->assertSame([], $this->giftRowsFrom($sender));
        $this->assertSame(
            0,
            DB::table('real_user_gifts')->where('real_id', $reelId)->count(),
            'And nothing is shown under the reel.'
        );
    }

    /** Same mirror as the moment: the guard is about type 6, not about reels. */
    #[Group('needs:Reals')]
    public function test_a_reel_still_accepts_an_ordinary_gift(): void
    {
        $this->mock(\Modules\Reals\Services\ReelNotifier::class)->shouldReceive('gift')->once();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->normalGift(100);

        $reelId = $this->reelOwnedBy($author);

        (new RealsUserGiftsController())->store(
            $this->feedRequest($gift, 2, $sender),
            $reelId,
            tap(app(FeedGifts::class), fn () => $this->app->instance(UpdateUserWhenSendGift::class, new UpdateUserWhenSendGift()))
        );

        $this->assertSame(99800, $this->coins($sender));
        $this->assertCount(1, $this->giftRowsFrom($sender));
    }
}
