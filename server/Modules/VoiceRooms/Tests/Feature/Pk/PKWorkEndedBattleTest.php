<?php

namespace Modules\VoiceRooms\Tests\Feature\Pk;

use Modules\RoomPk\Services\PKWork;
use Modules\VoiceRooms\Domain\DTO\RoomJobClass;
use Modules\RoomPk\Entities\Pk;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomMicrophone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Room::lastPk() (the source of truth the normal gift path scores against)
 * requires `end_at >= now()`. PKWork::work() — the lucky-gift PK path —
 * instead used `whereDate('end_at', '<=', now())`, which is the OPPOSITE
 * comparison. A PK row whose end_at has already passed but whose status
 * hasn't been flipped to 0 yet (nobody hit "end battle") is invisible to
 * Room::lastPk but still matched by PKWork — so a lucky gift keeps scoring
 * a battle that already ended, while the normal gift path correctly stops.
 */
class PKWorkEndedBattleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_lucky_gift_does_not_score_a_battle_whose_end_at_has_passed(): void
    {
        $receiverId = random_int(500000, 999999);

        $room = Room::query()->create([
            'uid' => 1,
            'numid' => random_int(1000000, 9999999),
            'room_name' => 'room-' . uniqid(),
            'type' => 'live',
        ]);

        RoomMicrophone::query()->create([
            'room_id' => $room->id,
            'user_id' => $receiverId,
            'position' => 0,
            'status' => '1',
        ]);

        // status is still 1: nobody has explicitly ended the battle yet, but
        // its end_at is in the past — Room::lastPk() already excludes this row.
        $pk = Pk::query()->create([
            'room_id' => $room->id,
            'status' => 1,
            'start_at' => now()->subMinutes(10),
            'end_at' => now()->subMinute(),
            't1_score' => 0,
            't2_score' => 0,
        ]);

        $this->assertNull($room->fresh()->lastPk, 'sanity: the normal gift path must already see no active battle');

        $roomJob = new RoomJobClass([
            'user_id' => 1,
            'room_id' => $room->id,
            'data' => serialize([$receiverId]),
            'type' => 'pk',
            'coins' => 50.0,
        ]);

        (new PKWork())->work($roomJob);

        $pk->refresh();
        $this->assertSame(0.0, (float) $pk->t1_score, 'lucky gift must not score an already-ended battle');
    }
}
