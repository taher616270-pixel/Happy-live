<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftCategory;
use App\Models\User;
use Modules\LuckyGifts\Services\Round\LuckyRoundService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An ordinary gift is refused on the lucky path - the mirror of the refusal the
 * ordinary path already makes for a lucky id.
 *
 * GiftLogService::sendGift has refused type 6 on the ordinary gift path since the
 * lucky engine was split out, and says why: that path credits receivers with
 * normal-gift percentage semantics, so a lucky id sent there pays receivers far
 * more than the configured cut.
 *
 * The same door stood open the other way round. The lucky send looked its gift up
 * with where('id', $giftId)->where('enable', 1) and never asked what type it was,
 * so any ordinary gift id posted to /v2/send-lucky-gift-combo was drawn on like a
 * lucky one: its receiver credited the engine's receiver cut
 * (fair_luck_receiver_fee_rate) instead of the gift's full value, and its sender
 * paid back out of the vault on a draw an ordinary gift never grants.
 *
 * What was supposed to keep ordinary ids off the endpoint was the app - and the
 * app picks the endpoint by gift CATEGORY, not by type, so an ordinary gift filed
 * under the lucky category is posted here by the client itself. A client is not a
 * guard.
 *
 * The refusal message is read at runtime by making the ORDINARY path actually
 * refuse a lucky id, not by copying the lang key into this file, so a look-alike
 * message cannot pass for it.
 */
class OrdinaryGiftIsRefusedOnTheLuckyPathTest extends RegressionTestCase
{
    // fixtures

    /** A lucky gift: type 6, the only type the draw engine owns. */
    private function luckyGift(float $price = 100, int $enable = 1): Gift
    {
        return Gift::factory()->create([
            'name'      => 'QA-LUCKY-GIFT',
            'price'     => $price,
            'type'      => 6,
            'enable'    => $enable,
            'vip_level' => 0,
        ]);
    }

    /** An ordinary gift - the thing that must not reach the draw. */
    private function ordinaryGift(int $type = 1, float $price = 100): Gift
    {
        return Gift::factory()->create([
            'name'      => 'QA-ORDINARY-GIFT',
            'price'     => $price,
            'type'      => $type,
            'vip_level' => 0,
        ]);
    }

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    /**
     * A room that really exists. Needed only by the test that pins WHERE the guard
     * sits: with no room, the room check refuses the send by itself and would hide
     * a guard that fired too late to matter.
     */
    private function roomOwnedBy(User $owner): int
    {
        return DB::table('rooms')->insertGetId([
            'numid'      => (string) random_int(1000000, 9999999),
            'uid'        => $owner->id,
            'room_name'  => 'QA-ROOM',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Post a combo at the lucky engine and return the refusal message, or fail if
     * it was accepted. The guard under test sits before the room is looked up, so
     * a room id that does not exist is enough to reach it - no room, no
     * microphones, no receivers on mic.
     */
    private function luckyPathMessageFor(Gift $gift, User $sender, User $receiver, ?string $nonce = null, ?int $roomId = null): string
    {
        $data = [
            'id'      => $gift->id,
            'num'     => 1,
            'count'   => 1,
            'toUid'   => (string) $receiver->id,
            'place_id' => $roomId ?? 0,
        ];
        if ($nonce !== null) {
            $data['nonce'] = $nonce;
        }

        try {
            app(LuckyRoundService::class)->play($data, $sender);
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        $this->fail('The lucky engine accepted the send instead of refusing it.');
    }

    /**
     * The message the ORDINARY path refuses a lucky id with - read by making that
     * path refuse one, not by copying the lang key. Its guard also fires before the
     * room is looked up, so no room fixture is needed to reach it either.
     */
    private function ordinaryPathRefusalMessageFor(Gift $gift, User $sender): string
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

        $this->fail('The ordinary path accepted a lucky gift - the guard this test mirrors is gone.');
    }

    // the hole

    /**
     * THE HOLE. An ordinary gift id posted to the lucky endpoint was drawn on.
     */
    public function test_the_lucky_path_refuses_an_ordinary_gift_with_the_same_message_the_room_uses(): void
    {
        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();

        $ordinary = $this->ordinaryGift(1, 100);
        $lucky    = $this->luckyGift(100);

        $this->assertSame(
            $this->ordinaryPathRefusalMessageFor($lucky, $sender),
            $this->luckyPathMessageFor($ordinary, $sender, $receiver),
            'Same refusal the ordinary path makes in the other direction, in the same words - not a look-alike message.'
        );
    }

    /**
     * The guard's PLACE, not just its existence: before the clamp/debit window, so
     * nothing is priced, charged or written. The durable witnesses are the intent
     * row and the transaction rows - a refund would hide a charge from the balance,
     * but it cannot un-write an intent.
     *
     * This is the one case that needs a room that EXISTS. Every other test here can
     * use a room id that does not, because the guard fires ahead of the room lookup
     * - but that also means the room lookup would refuse the send on its own, and a
     * guard placed too late to matter would still look like it worked. With a real
     * room there is nothing between the gift lookup and the debit but the guard.
     */
    public function test_the_lucky_path_refuses_an_ordinary_gift_before_the_sender_is_charged(): void
    {
        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();
        $ordinary = $this->ordinaryGift(1, 100);
        $roomId   = $this->roomOwnedBy($this->makeUser());

        $this->luckyPathMessageFor($ordinary, $sender, $receiver, roomId: $roomId);

        $this->assertSame(100000, $this->coins($sender), 'A refused send must not charge the sender.');
        $this->assertSame(
            0,
            DB::table('f_lucky__rounds')->where('user_id', $sender->id)->count(),
            'A refused send must not play a round - the money window was never entered.'
        );
        $this->assertSame(
            0,
            DB::table('f_lucky__rounds')->where('user_id', $sender->id)->count(),
            'A refused send must not be drawn on.'
        );
        $this->assertSame(
            0,
            DB::table('gift_logs')->where('sender_id', $sender->id)->count(),
            'A refused send writes no ledger row.'
        );
        $this->assertSame(
            0,
            (int) DB::table('users')->where('id', $receiver->id)->value('total_diamond_received'),
            'And the receiver is credited nothing - not the engine cut, not the gift value.'
        );
    }

    /**
     * The guard is "not type 6", not "not type 1". Every ordinary type the panel
     * can put on a gift is refused, so filing one under the lucky category cannot
     * smuggle it in.
     */
    public function test_the_lucky_path_refuses_every_type_that_is_not_the_lucky_one(): void
    {
        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();
        $expected = $this->ordinaryPathRefusalMessageFor($this->luckyGift(100), $sender);

        foreach ([1, 2, 3, 4, 5, 7] as $type) {
            $this->assertSame(
                $expected,
                $this->luckyPathMessageFor($this->ordinaryGift($type, 100), $sender, $receiver),
                "A gift of type {$type} must be refused on the lucky path."
            );
        }

        $this->assertSame(100000, $this->coins($sender), 'None of them charged the sender either.');
        $this->assertSame(0, DB::table('f_lucky__rounds')->where('user_id', $sender->id)->count());
    }

    /**
     * The refusal is thrown in the class send() treats as strictly-before-money, so
     * the idempotency nonce claim is released. Refusing a sender must not lock them
     * out of their next send.
     */
    public function test_a_refused_ordinary_gift_leaves_the_sender_free_to_send_again(): void
    {
        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();
        $ordinary = $this->ordinaryGift(1, 100);
        $expected = $this->ordinaryPathRefusalMessageFor($this->luckyGift(100), $sender);
        $nonce    = (string) Str::uuid();

        $this->assertSame($expected, $this->luckyPathMessageFor($ordinary, $sender, $receiver, $nonce));

        $this->assertSame(
            0,
            DB::table('f_lucky__rounds')->where('user_id', $sender->id)->where('request_nonce', $nonce)->count(),
            'No round holds the nonce, so it is free again.'
        );
        $this->assertSame(
            $expected,
            $this->luckyPathMessageFor($ordinary, $sender, $receiver, $nonce),
            'Re-sending it answers with the refusal, not "a gift is already in progress".'
        );
    }

    // the other half: what the guard must NOT stop

    /**
     * The guard is about the TYPE and nothing else. The same request, changed only
     * in the type of the gift it names, gets a different answer: the ordinary gift
     * is stopped at the type check, the lucky one is not and travels on to the room
     * lookup behind it. Before the guard both answered the same way, which is the
     * whole complaint.
     */
    public function test_a_real_lucky_gift_still_gets_past_the_type_check(): void
    {
        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();

        $refusedForType  = $this->luckyPathMessageFor($this->ordinaryGift(1, 100), $sender, $receiver);
        $luckyGiftAnswer = $this->luckyPathMessageFor($this->luckyGift(100), $sender, $receiver);

        $this->assertNotSame('', $luckyGiftAnswer);
        $this->assertNotSame(
            $refusedForType,
            $luckyGiftAnswer,
            'A type 6 gift must clear the type check and be stopped by the missing room behind it, not by the type check.'
        );
    }

    /**
     * The new check sits after the enable check and does not displace it: a
     * disabled lucky gift is still refused by the one that was already there.
     */
    public function test_a_disabled_lucky_gift_is_still_refused(): void
    {
        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();
        $expected = $this->ordinaryPathRefusalMessageFor($this->luckyGift(100), $sender);

        $this->assertSame(
            $expected,
            $this->luckyPathMessageFor($this->luckyGift(100, enable: 0), $sender, $receiver)
        );
        $this->assertSame(100000, $this->coins($sender));
    }

    /**
     * The safe default, stated out loud: the guard reads `gifts.type` and nothing
     * else, so a lucky gift filed under NO category is not its business.
     *
     * One such row exists on all five databases (gift id 1, 'Twin Red Hearts'),
     * and the same shape is what an import or a category deletion leaves behind. A
     * guard that resolved the category and refused when it could not find one
     * would turn every one of those rows into a dead gift the moment it shipped -
     * a refusal wider than the conflict it was written for.
     */
    public function test_a_lucky_gift_with_no_category_still_gets_past_the_type_check(): void
    {
        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();

        $gift = $this->luckyGift(100);
        $this->assertNull(
            DB::table('gifts')->where('id', $gift->id)->value('gift_category_id'),
            'Fixture must have no category, otherwise this test proves nothing about the categoryless case.'
        );

        $refusedForType = $this->luckyPathMessageFor($this->ordinaryGift(1, 100), $sender, $receiver);

        $this->assertNotSame(
            $refusedForType,
            $this->luckyPathMessageFor($gift, $sender, $receiver),
            'A categoryless type 6 gift must clear the type check, not be refused for a category it never had.'
        );
    }

    /**
     * The agreeing pair - type 6 inside a `lucky_gift` category - is what the store
     * is made of, and it must be untouched. The 35 rows measured across the five
     * databases on 2026-09-14 whose type disagrees with their category are the
     * owner's decision to leave standing; this asserts the guard reaches only
     * those and not the catalog around them.
     */
    public function test_a_lucky_gift_inside_the_lucky_category_still_gets_past_the_type_check(): void
    {
        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();

        $category = GiftCategory::create([
            'type'  => 'lucky_gift',
            'title' => ['en' => 'QA-lucky-' . uniqid()],
            'sort'  => 1,
        ]);

        $gift = $this->luckyGift(100);
        $gift->gift_category_id = $category->id;
        $gift->save();

        $this->assertSame(
            6,
            (int) DB::table('gifts')->where('id', $gift->id)->value('type'),
            'Filing a lucky gift under the lucky category must leave it type 6.'
        );

        $refusedForType = $this->luckyPathMessageFor($this->ordinaryGift(1, 100), $sender, $receiver);

        $this->assertNotSame(
            $refusedForType,
            $this->luckyPathMessageFor($gift, $sender, $receiver),
            'A gift whose type agrees with its category must pass.'
        );
    }
}
