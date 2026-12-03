<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\RoomBoom\Entities\TotalRoomGift;
use Modules\RoomBoom\Jobs\NewRoomBoomRewardJob;
use Modules\RoomBoom\Services\NewRoomBoomGiftService;
use Tests\TestCase;

/**
 * Room boom is a voice-room feature (owner decision #7, 2026-09-29:
 * "انفجار الغرفة للغرف الصوتية بس" — voice-room/meow-live-app#110). A stream
 * (rooms.type single_live/multi_live) shares GiftLogService::sendGift()
 * with a voice room (type audio), and ProcessLuckyGiftPostJob
 * shares NewRoomBoomGiftService for its own lucky-gift host cut — none of
 * those call sites used to check the room's type, so a gift sent during a
 * live broadcast still fed `total_room_gifts` and, once it crossed a
 * threshold, opened/advanced the boom ladder the app never shows outside a
 * voice room.
 *
 * Every assertion here is "the row was never created/touched", not "the row
 * has some other value" — deleting the guard makes every one of these fail
 * by producing a `total_room_gifts` row that must not exist.
 */
class RoomBoomVoiceRoomOnlyTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        Cache::flush();
        Bus::fake();
    }

    private function gift(int $price = 500): Gift
    {
        return Gift::factory()->create([
            'name'       => 'QA-ROOMBOOM-TYPE-' . uniqid(),
            'price'      => $price,
            'type'       => 1,
            'vip_level'  => 0,
            'img'        => 'files/gift.png',
            'show_img'   => 'files/gift.svga',
            'image_type' => 'svga',
        ]);
    }

    private function roomOwnedBy(User $owner, string $type): int
    {
        return DB::table('rooms')->insertGetId([
            'numid'                    => (string) random_int(100000, 999999),
            'uid'                      => $owner->id,
            'room_name'                => 'QA-ROOMBOOM-TYPE',
            'type'                     => $type,
            'target_lifetime_diamonds' => 0,
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);
    }

    private function pinSettings(bool $roomBoomEnabled): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => $roomBoomEnabled ? '1' : '0']);
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
    }

    private function sendRequest(int $roomId, Gift $gift, User $sender, User $receiver): Request
    {
        $request = Request::create('/', 'POST', [
            'place_id' => $roomId,
            'id'      => $gift->id,
            'num'     => 1,
            'toUid'   => (string) $receiver->id,
        ]);
        $request->setUserResolver(fn () => $sender);

        return $request;
    }

    /** @return int[] room ids for 'single_live' and 'multi_live' */
    private function streamRoomTypes(): array
    {
        return ['single_live', 'multi_live'];
    }

    public function test_a_stream_gift_never_creates_a_total_room_gift_row(): void
    {
        $this->pinSettings(roomBoomEnabled: true);

        foreach ($this->streamRoomTypes() as $type) {
            $owner    = User::factory()->create();
            $sender   = User::factory()->create(['coin_balance' => 9500]);
            $receiver = User::factory()->create(['agency_id' => 0]);
            $roomId   = $this->roomOwnedBy($owner, $type);
            $gift     = $this->gift(500);

            app(GiftLogService::class)->sendGift(
                $this->sendRequest($roomId, $gift, $sender, $receiver),
                new UpdateUserWhenSendGift()
            );

            $this->assertFalse(
                TotalRoomGift::where('room_id', $roomId)->exists(),
                "a gift sent in a '{$type}' room created a total_room_gifts row — room boom must be audio-only"
            );
        }
    }

    /**
     * The "room_boom setting is OFF" branch writes `total_room_gifts.current_total`
     * directly, without ever calling NewRoomBoomGiftService — it needs the same
     * room-type gate at the call site, not just inside that service.
     */
    public function test_a_stream_gift_is_skipped_even_when_the_room_boom_setting_is_off(): void
    {
        $this->pinSettings(roomBoomEnabled: false);

        $owner    = User::factory()->create();
        $sender   = User::factory()->create(['coin_balance' => 9500]);
        $receiver = User::factory()->create(['agency_id' => 0]);
        $roomId   = $this->roomOwnedBy($owner, 'multi_live');
        $gift     = $this->gift(500);

        app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, $receiver),
            new UpdateUserWhenSendGift()
        );

        $this->assertFalse(
            TotalRoomGift::where('room_id', $roomId)->exists(),
            'a stream gift with room_boom disabled still wrote a total_room_gifts row'
        );
    }

    /**
     * Control: the fix must not touch the audio path it was already working on.
     */
    public function test_an_audio_room_gift_still_creates_and_accumulates_the_total_room_gift_row(): void
    {
        $this->pinSettings(roomBoomEnabled: true);

        $owner    = User::factory()->create();
        $sender   = User::factory()->create(['coin_balance' => 9500]);
        $receiver = User::factory()->create(['agency_id' => 0]);
        $roomId   = $this->roomOwnedBy($owner, 'audio');
        $gift     = $this->gift(500);

        app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, $receiver),
            new UpdateUserWhenSendGift()
        );

        $trg = TotalRoomGift::where('room_id', $roomId)->first();
        $this->assertNotNull($trg, 'an audio room gift must still open its total_room_gifts row');
        $this->assertEquals(500, (float) $trg->current_total);
    }

    /**
     * Defense in depth, independent of GiftLogService: NewRoomBoomGiftService
     * itself must refuse a non-audio room, since ProcessLuckyGiftPostJob's own
     * "room_boom setting on" branch calls it directly with a Room it only
     * re-fetched by id.
     */
    public function test_new_room_boom_gift_service_refuses_a_non_audio_room_directly(): void
    {
        $owner  = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner, 'single_live');
        $room   = Room::find($roomId);

        (new NewRoomBoomGiftService())->sendGift($room, 500, $owner->id);

        $this->assertFalse(
            TotalRoomGift::where('room_id', $roomId)->exists(),
            'NewRoomBoomGiftService::sendGift() must no-op for a non-audio room'
        );

        Bus::assertNotDispatched(NewRoomBoomRewardJob::class);
    }

    public function test_new_room_boom_gift_service_still_works_for_an_audio_room_directly(): void
    {
        $owner  = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner, 'audio');
        $room   = Room::find($roomId);

        (new NewRoomBoomGiftService())->sendGift($room, 500, $owner->id);

        $trg = TotalRoomGift::where('room_id', $roomId)->first();
        $this->assertNotNull($trg, 'the guard must not break the still-supported audio room path');
        $this->assertEquals(500, (float) $trg->current_total);
    }

}
