<?php

namespace Modules\Gifts\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Support\Gifts\FeedGifts;
use App\Facades\CustomNotification;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Modules\Gifts\Entities\UserGift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Moment\Http\Controllers\MomentUserGiftsController;
use Modules\Reals\Http\Controllers\RealsUserGiftsController;

/**
 * A gift already in the bag is paid for. Sending it costs nothing, anywhere.
 *
 * Owner, 2026-09-04: "يعني إيه تخصم كوينز من هدايا جوّه حقيبة صندوق الهدايا؟
 * دي حاجات جايالوه هدية خلاص، ليه يدفع تمنها تاني؟"
 *
 * The first place of the gifts has always known this: type=bag takes a unit out of
 * `user_gifts` and charges no coins. The feed surfaces did not know the bag existed
 * - the gift sheet shows the bag tab on a moment and on a reel, the endpoints never read
 * the flag, so the same send charged the list price in coins AND left the gift
 * sitting in the bag. The sender paid for something he already owned, and still
 * owned afterwards.
 *
 * These are the same four questions asked of every place. The first place answers
 * them (its own test, with the feature that owns it); the moment and the reel are
 * what this pins.
 */
class BagGiftIsPaidTheSameEverywhereTest extends RegressionTestCase
{
    use \Modules\Gifts\Tests\Support\FakesLevelsAward;

    // ───────────────────────────── fixtures ─────────────────────────────

    private function gift(float $price = 100, array $overrides = []): Gift
    {
        return Gift::factory()->create(array_merge([
            'name'      => 'QA-BAG-GIFT',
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

    /** Put owned units of a gift in the sender's bag, never expiring. */
    private function putInBag(User $user, Gift $gift, int $quantity): void
    {
        UserGift::create([
            'user_id'  => $user->id,
            'gift_id'  => $gift->id,
            'quantity' => $quantity,
            'expire'   => 0,
        ]);
    }

    private function bagQuantity(User $user, Gift $gift): int
    {
        return (int) DB::table('user_gifts')
            ->where('user_id', $user->id)
            ->where('gift_id', $gift->id)
            ->sum('quantity');
    }

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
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

    private function momentRequest(Gift $gift, int $num, User $sender, ?string $type = null): Request
    {
        $payload = ['gift_id' => $gift->id, 'num' => $num];
        if ($type !== null) {
            $payload['type'] = $type;
        }

        $request = Request::create('/', 'POST', $payload);
        $request->setUserResolver(fn () => $sender);

        return $request;
    }

    private function reelRequest(Gift $gift, int $num, User $sender, ?string $type = null): Request
    {
        return $this->momentRequest($gift, $num, $sender, $type);
    }

    // ───────────────────────────── moment ─────────────────────────────

    /**
     * THE BUG. Two units out of the bag onto a moment: the first place would take two
     * units and no coins. The moment took the coins and left the units.
     */
    public function test_a_moment_bag_send_costs_no_coins_and_takes_the_units_out_of_the_bag(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->once();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->gift(100);
        $this->putInBag($sender, $gift, 5);

        $momentId = $this->momentOwnedBy($author);

        (new MomentUserGiftsController())->store(
            $this->momentRequest($gift, 2, $sender, 'bag'),
            $momentId,
            new UpdateUserWhenSendGift()
        );

        $this->assertSame(
            100000,
            $this->coins($sender),
            'A gift out of the bag is already paid for: the send must cost zero coins.'
        );

        $this->assertSame(
            3,
            $this->bagQuantity($sender, $gift),
            'The units sent must leave the bag - otherwise the sender paid and kept the gift.'
        );
    }

    /** The author is credited exactly as if the gift had been bought with coins. */
    public function test_a_moment_bag_send_still_credits_the_author_and_writes_the_ledger_row(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->once();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->gift(100);
        $this->putInBag($sender, $gift, 5);

        $momentId = $this->momentOwnedBy($author);

        (new MomentUserGiftsController())->store(
            $this->momentRequest($gift, 2, $sender, 'bag'),
            $momentId,
            new UpdateUserWhenSendGift()
        );

        $rows = $this->giftRowsFrom($sender);
        $this->assertCount(1, $rows, 'One author, one row.');
        $this->assertSame('200.00', (string) $rows[0]['giftPrice']);
        $this->assertSame((int) $author->id, (int) $rows[0]['receiver_id']);
        $this->assertSame($momentId, (int) $rows[0]['moent_id']);

        $this->assertSame(
            'gift',
            $rows[0]['source_type'],
            'source_type is what tells every report the send came out of the bag, not out of coins.'
        );

        $this->assertSame(
            200,
            (int) DB::table('users')->where('id', $author->id)->value('total_diamond_received'),
            'The author is credited the list value, exactly as at the first place.'
        );

        $this->assertSame(
            0,
            DB::table('user_diamond_logs')->where('get_by_id', $sender->id)->count(),
            'A bag gift books no diamond-ledger row - the first place has never written one.'
        );

        $this->assertSame(
            1,
            DB::table('moment_user_gifts')->where('moment_id', $momentId)->where('user_id', $sender->id)->count(),
            'The gift is still shown on the post.'
        );
    }

    /**
     * Nothing in the bag, nothing to send. Today the endpoint has no idea the
     * bag exists, so it happily charges the coins instead.
     */
    public function test_a_moment_bag_send_is_refused_when_the_bag_does_not_hold_the_units(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->gift(100);
        $this->putInBag($sender, $gift, 1);

        $momentId = $this->momentOwnedBy($author);

        $response = (new MomentUserGiftsController())->store(
            $this->momentRequest($gift, 3, $sender, 'bag'),
            $momentId,
            new UpdateUserWhenSendGift()
        );

        $body = json_decode($response->getContent(), true);
        $this->assertFalse($body['success']);
        $this->assertSame('Not enough gifts in your bag', $body['message']);

        $this->assertSame(100000, $this->coins($sender), 'A refused bag send must not fall back to coins.');
        $this->assertSame(1, $this->bagQuantity($sender, $gift));
        $this->assertSame([], $this->giftRowsFrom($sender));
        $this->assertSame(0, DB::table('moment_user_gifts')->where('moment_id', $momentId)->count());
    }

    // ────────────────────────────── reel ──────────────────────────────

    /** A reel is the same kind of place, so it pays the same way. */
    public function test_a_reel_bag_send_costs_no_coins_and_takes_the_units_out_of_the_bag(): void
    {
        $this->mock(\Modules\Reals\Services\ReelNotifier::class)->shouldReceive('gift')->once();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->gift(100);
        $this->putInBag($sender, $gift, 5);

        $reelId = $this->reelOwnedBy($author);

        (new RealsUserGiftsController())->store(
            $this->reelRequest($gift, 2, $sender, 'bag'),
            $reelId,
            tap(app(FeedGifts::class), fn () => $this->app->instance(UpdateUserWhenSendGift::class, new UpdateUserWhenSendGift()))
        );

        $this->assertSame(100000, $this->coins($sender), 'A gift out of the bag costs zero coins on a reel too.');
        $this->assertSame(3, $this->bagQuantity($sender, $gift));

        $rows = $this->giftRowsFrom($sender);
        $this->assertCount(1, $rows);
        $this->assertSame('200.00', (string) $rows[0]['giftPrice']);
        $this->assertSame('gift', $rows[0]['source_type']);
        $this->assertSame($reelId, (int) $rows[0]['real_id']);

        $this->assertSame(
            200,
            (int) DB::table('users')->where('id', $author->id)->value('total_diamond_received')
        );

        $this->assertSame(
            0,
            DB::table('user_diamond_logs')->where('get_by_id', $sender->id)->count(),
            'A bag gift books no diamond-ledger row on a reel either.'
        );
    }

    public function test_a_reel_bag_send_is_refused_when_the_bag_does_not_hold_the_units(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->gift(100);
        $this->putInBag($sender, $gift, 1);

        $reelId = $this->reelOwnedBy($author);

        $response = (new RealsUserGiftsController())->store(
            $this->reelRequest($gift, 3, $sender, 'bag'),
            $reelId,
            tap(app(FeedGifts::class), fn () => $this->app->instance(UpdateUserWhenSendGift::class, new UpdateUserWhenSendGift()))
        );

        $body = json_decode($response->getContent(), true);
        $this->assertFalse($body['success']);
        $this->assertSame('Not enough gifts in your bag', $body['message']);

        $this->assertSame(100000, $this->coins($sender));
        $this->assertSame(1, $this->bagQuantity($sender, $gift));
        $this->assertSame([], $this->giftRowsFrom($sender));
        $this->assertSame(0, DB::table('real_user_gifts')->where('real_id', $reelId)->count());
    }

    // ───────────────────── the gate the bag is exempt from ─────────────────────

    /**
     * The VIP level gates BUYING a gift, not spending one you already own: a
     * gift that reached the bag was already paid for by whoever bought it. The
     * first place has always let a bag send past that gate; a feed post must too, or
     * the same gift is sendable in one place and refused in another.
     */
    public function test_a_vip_gift_already_in_the_bag_can_be_sent_by_a_non_vip_on_a_moment(): void
    {
        $this->mock(\Modules\Moment\Services\MomentNotifier::class)->shouldReceive('gift')->once();

        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->gift(100, ['vip_level' => 5]);
        $this->putInBag($sender, $gift, 2);

        $momentId = $this->momentOwnedBy($author);

        (new MomentUserGiftsController())->store(
            $this->momentRequest($gift, 1, $sender, 'bag'),
            $momentId,
            new UpdateUserWhenSendGift()
        );

        $this->assertSame(1, $this->bagQuantity($sender, $gift), 'The owned VIP gift was sent from the bag.');
        $this->assertSame(100000, $this->coins($sender));
        $this->assertCount(1, $this->giftRowsFrom($sender));
    }

    /**
     * The mirror: a non-VIP with an empty bag is still refused. The exemption is
     * "you own it", not "you said bag".
     */
    public function test_a_vip_gift_not_in_the_bag_is_still_refused_to_a_non_vip_on_a_moment(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->gift(100, ['vip_level' => 5]);

        $momentId = $this->momentOwnedBy($author);

        $response = (new MomentUserGiftsController())->store(
            $this->momentRequest($gift, 1, $sender, 'bag'),
            $momentId,
            new UpdateUserWhenSendGift()
        );

        $body = json_decode($response->getContent(), true);
        $this->assertFalse($body['success']);
        $this->assertSame('Not enough gifts in your bag', $body['message']);
        $this->assertSame(100000, $this->coins($sender));
        $this->assertSame([], $this->giftRowsFrom($sender));
    }

    /** Buying a VIP gift with coins is still gated, on a moment as at the first place. */
    public function test_a_non_vip_still_cannot_buy_a_vip_gift_with_coins_on_a_moment(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $author = $this->makeUser();
        $gift   = $this->gift(100, ['vip_level' => 5]);

        $momentId = $this->momentOwnedBy($author);

        $response = (new MomentUserGiftsController())->store(
            $this->momentRequest($gift, 1, $sender),
            $momentId,
            new UpdateUserWhenSendGift()
        );

        $body = json_decode($response->getContent(), true);
        $this->assertFalse($body['success']);
        $this->assertSame(__('gifts::api.gift_needs_vip', ['level' => 5]), $body['message']);
        $this->assertStringContainsString('5', $body['message']);
        $this->assertStringNotContainsString('gift_needs_vip', $body['message']);
        $this->assertSame(100000, $this->coins($sender));
        $this->assertSame([], $this->giftRowsFrom($sender));
        $this->assertSame(0, DB::table('moment_user_gifts')->where('moment_id', $momentId)->count());
    }
}
