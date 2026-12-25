<?php

namespace Modules\VoiceRooms\Tests\Feature\Pk;

use Modules\VoiceRooms\Domain\Services\RoomSettingsWriter;
use Modules\VoiceRooms\Entities\Room;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * POST rooms/pk/change-image is for the owner of the room (`room.uid`): anybody else is refused, the room stays as it was and nothing is
 * broadcast. The ownership is read the way showPkOrHide() and PkService::closePk() read it.
 */
class ChangeRoomImageRequiresRoomOwnershipTest extends TestCase
{
    use DatabaseTransactions;

    private function makeRoom(int $ownerId): Room
    {
        return Room::query()->create([
            'uid' => $ownerId,
            'numid' => random_int(1000000, 9999999),
            'room_name' => 'room-' . uniqid(),
            'type' => 'live',
            'is_pk_custom' => false,
        ]);
    }

    public function test_a_third_party_cannot_change_someone_elses_room_image(): void
    {
        $ownerId = random_int(810000, 819999);
        $attackerId = random_int(820000, 829999);
        $this->makeRoom($ownerId);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage(__('you don not have permission'));

        app(RoomSettingsWriter::class)->changeRoomImage($ownerId, $attackerId);
    }

    public function test_a_third_party_attempt_does_not_change_the_room(): void
    {
        $ownerId = random_int(830000, 839999);
        $attackerId = random_int(840000, 849999);
        $room = $this->makeRoom($ownerId);

        try {
            app(RoomSettingsWriter::class)->changeRoomImage($ownerId, $attackerId);
        } catch (\Exception $e) {
            // expected, asserted in the previous test
        }

        $room->refresh();

        $this->assertFalse((bool) $room->is_pk_custom, 'a rejected attempt must not flip is_pk_custom');
    }

    public function test_the_room_owner_can_change_their_own_room_image(): void
    {
        $ownerId = random_int(850000, 859999);
        $room = $this->makeRoom($ownerId);

        $updated = app(RoomSettingsWriter::class)->changeRoomImage($ownerId, $ownerId);

        $this->assertTrue((bool) $updated->is_pk_custom);
    }
}
