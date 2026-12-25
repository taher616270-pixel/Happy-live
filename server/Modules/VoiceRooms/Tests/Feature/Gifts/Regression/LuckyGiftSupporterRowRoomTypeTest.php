<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use Modules\VoiceRooms\Gifts\Support\RoomGiftContext;
use Tests\Feature\Regression\RegressionTestCase;

use Modules\LuckyGifts\Jobs\RecordLuckyGiftHistory;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Entities\Room;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;

/**
 * RecordLuckyGiftHistory (the best-effort job LuckyEngine's
 * ProcessLuckyGiftPostJob dispatches to write the lucky-gift supporter
 * gift_logs row) re-queries the room itself:
 *
 *   Room::withoutProfileAppends()->where(['id' => $this->roomId])
 *       ->selectRaw('id,uid,play_num,hot,room_pass,session,microphone')
 *       ->with([...])->first();
 *
 * That selectRaw omits `rooms.type` (audio/live). The row it builds is then
 * passed to RoomGiftContext::luckyRoom($room, ...), which derives the surface via
 * the room's type -- and forRoomType(null) always
 * returns ROOM_LIVE (only an explicit 'audio' produces ROOM_AUDIO). So every
 * lucky gift's supporter row books its diamond log under 'gift_room_live'
 * (UserDiamondLogType::GIFT_ROOM_LIVE) even when the room is actually an
 * audio room -- affecting real per-surface reporting/attribution, not just a
 * display label.
 *
 * This proves it against a real audio room: the un-fixed job writes
 * 'gift_room_live'; fixed, it must write 'gift_room_audio'.
 */
#[Group('needs:AgencyApp')]
#[Group('needs:LuckyGifts')]
class LuckyGiftSupporterRowRoomTypeTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['gift_logs', 'user_diamond_logs', 'rooms', 'room_top_users'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->fail("required table `{$t}` missing in the test DB; provision it first.");
            }
        }
    }

    public function test_lucky_gift_supporter_row_uses_the_real_room_type_not_always_live(): void
    {
        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $owner    = $this->makeUser();
        $receiver = $this->makeUser();

        $roomId = DB::table('rooms')->insertGetId([
            'numid'     => (string) Str::uuid(),
            'uid'       => $owner->id,
            'room_name' => 'QA-LGSR audio room',
            'type'      => 'audio',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $room = Room::find($roomId);

        $gift = Gift::factory()->create(['price' => 100, 'type' => 6]);

        RecordLuckyGiftHistory::dispatchSync(
            (int) $sender->id,
            RoomGiftContext::KIND_AUDIO,
            (int) $room->id,
            [(int) $receiver->id],
            (int) $gift->id,
            1,
            (int) $gift->price,
            null,
            0,
            0,
            (string) Str::uuid()
        );

        $log = DB::table('user_diamond_logs')
            ->where('user_id', $receiver->id)
            ->where('get_by_id', $sender->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($log, 'The supporter job must have written a user_diamond_logs row for the receiver.');

        $this->assertSame(
            \Modules\AgencyApp\Enum\UserDiamondLogType::GIFT_ROOM_AUDIO->value,
            $log->type,
            "Room {$room->id} has type='audio', so the diamond log must be booked as "
            . "'gift_room_audio'. Got '{$log->type}' -- the job's own room re-fetch drops "
            . "the `type` column, so the bucket always sees a null type and "
            . 'falls back to ROOM_LIVE regardless of the room.'
        );
    }
}
