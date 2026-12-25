<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\UserGift;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A gift already in the bag is paid for: sending it in a room costs no coins and takes the units out of the bag. This was the room's case in
 * the gifts' BagGiftIsPaidTheSameEverywhereTest (the same four questions asked of a moment, a reel and a room); it lives with the rooms now and
 * the gifts keep the other places. The rooms are the place that always worked: moving the payment into GiftPayment must not have moved it here.
 */
class RoomBagGiftIsPaidTest extends RegressionTestCase
{
    public function test_a_room_bag_send_still_costs_no_coins_and_takes_the_units_out_of_the_bag(): void
    {
        // A room gift always dispatches
        // SendPkBattleScoreJob's speculative recovery check (no local PK
        // evidence at all is still throttled-checked, see
        // PkBattleService::shouldSpeculativelyRecover()), and with
        // QUEUE_CONNECTION=sync that job runs its recoverForRoom() HTTP call
        // synchronously inside this test — this test has nothing to do with
        // PK and must never depend on (or accidentally reach) the real engine.
        Http::fake();

        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);

        $owner = $this->makeUser();
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();
        $gift = Gift::factory()->create(['name' => 'QA-BAG-GIFT', 'price' => 100, 'type' => 2, 'vip_level' => 0]);
        UserGift::create(['user_id' => $sender->id, 'gift_id' => $gift->id, 'quantity' => 5, 'expire' => 0]);

        $roomId = DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999),
            'uid' => $owner->id,
            'room_name' => 'QA-ROOM',
            'type' => 'audio',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = Request::create('/', 'POST', [
            'place_id' => $roomId,
            'id' => $gift->id,
            'num' => 2,
            'toUid' => (string) $receiver->id,
            'type' => 'bag',
        ]);
        $request->setUserResolver(fn () => $sender);

        app(\Modules\VoiceRooms\Gifts\Services\GiftLogService::class)->sendGift($request, new UpdateUserWhenSendGift());

        $this->assertSame(100000, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), 'The room has always charged no coins for a bag send.');
        $this->assertSame(3, (int) DB::table('user_gifts')->where('user_id', $sender->id)->where('gift_id', $gift->id)->sum('quantity'));

        $rows = DB::table('gift_logs')->where('sender_id', $sender->id)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $this->assertCount(1, $rows);
        $this->assertSame('gift', $rows[0]['source_type']);
        $this->assertSame($roomId, (int) $rows[0]['room_id']);
        // the diamond ledger is the agencies' table: without them there is no ledger to book into
        if (\Illuminate\Support\Facades\Schema::hasTable('user_diamond_logs')) {
            $this->assertSame(
                0,
                DB::table('user_diamond_logs')->where('get_by_id', $sender->id)->count(),
                'A bag gift books no diamond-ledger row in a room either.'
            );
        }
    }
}
