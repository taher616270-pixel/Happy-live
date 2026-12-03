<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\LivePk\Jobs\SendPkBattleScoreJob;
use Modules\Gifts\Entities\Gift;
use Modules\LivePk\Entities\PkBattle;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

/**
 * gift_logs.pk answers one question: "was this gift sent while a PK battle
 * was running?" — for EITHER kind of battle this product has. It only ever
 * checked Room::lastPk (the in-room mic-team PK, `pks` table) and
 * lastPkSession (TaskStream). A UTD-Stream engine host-vs-host battle
 * (`pk_battles`, a separate room-vs-room feature — see PkBattleService) was
 * invisible to it, so every gift sent during a live stream PK battle was
 * logged pk=0.
 *
 * That flag is not cosmetic: the weekly PK event (Modules/Events, pk-king /
 * pk-star / pk-room) sums gift_logs.pk=1 rows to rank participants and pay
 * out real coins/VIP/wares at week's end (PKEventWinnerCommand). A stream
 * battle's gifts silently never counted toward it.
 *
 * Measured on the demo production DB 2026-09-23: 17 gifts / 7722 coins sent
 * during active pk_battles rows were logged pk=0.
 */
class GiftDuringStreamPkBattleIsFlaggedTest extends RegressionTestCase
{
    private function gift(int $price = 500): Gift
    {
        return Gift::factory()->create([
            'name'       => 'QA-STREAM-PK-GIFT',
            'price'      => $price,
            'type'       => 1,
            'vip_level'  => 0,
            'img'        => 'files/gift.png',
            'show_img'   => 'files/gift.svga',
            'image_type' => 'svga',
        ]);
    }

    private function roomOwnedBy(User $owner): int
    {
        return DB::table('rooms')->insertGetId([
            'numid'                    => (string) random_int(100000, 999999),
            'uid'                      => $owner->id,
            'room_name'                => 'QA-STREAM-PK-ROOM',
            'type'                     => 'audio',
            'target_lifetime_diamonds' => 0,
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);
    }

    private function pinSettings(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
    }

    private function sendRequest(int $roomId, Gift $gift, User $sender, array $receivers): Request
    {
        $request = Request::create('/', 'POST', [
            'place_id' => $roomId,
            'id'      => $gift->id,
            'num'     => 1,
            'toUid'   => implode(',', $receivers),
        ]);
        $request->setUserResolver(fn () => $sender);

        return $request;
    }

    public function test_a_gift_sent_during_an_active_stream_pk_battle_is_flagged_pk_1(): void
    {
        $this->pinSettings();
        Bus::fake([SendPkBattleScoreJob::class]);

        $owner    = $this->makeUser();
        $sender   = $this->makeUser(['coin_balance' => 9500]);
        $receiver = $this->makeUser();
        $gift     = $this->gift(500);
        $roomId   = $this->roomOwnedBy($owner);

        PkBattle::query()->create([
            'battle_id'  => 'qa-battle-' . uniqid(),
            'room_id_a'  => $roomId,
            'room_id_b'  => $this->roomOwnedBy($receiver),
            'status'     => 'active',
            'started_at' => now(),
        ]);

        app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id]),
            new UpdateUserWhenSendGift()
        );

        $row = DB::table('gift_logs')->where('sender_id', $sender->id)->latest('id')->first();

        $this->assertNotNull($row, 'the send must still write a gift_logs row');
        $this->assertSame(
            1,
            (int) $row->pk,
            'a gift sent while a stream pk_battles row is active must be flagged pk=1, '
            . 'exactly like an in-room mic-team PK — gift_logs.pk means "during a battle", '
            . 'not "during THIS particular kind of battle".'
        );
    }
}
