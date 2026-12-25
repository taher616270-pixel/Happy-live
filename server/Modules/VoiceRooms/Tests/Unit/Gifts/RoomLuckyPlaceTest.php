<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Unit\Gifts;

use Modules\VoiceRooms\Gifts\Lucky\RoomLuckyPlace;
use Modules\VoiceRooms\Gifts\Lucky\RoomLuckyRegistration;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;
use Modules\VoiceRooms\Gifts\Support\RoomGiftContext;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The two pure rules of the room as a place a lucky gift is sent at: each receiver is attributed EXACTLY their own cut (never the aggregate of
 * the whole send, never aggregate x N), and a payload queued before places had kinds is given the place it names.
 */
final class RoomLuckyPlaceTest extends TestCase
{
    #[Group('needs:LuckyGifts')]
    public function test_groups_receivers_by_their_own_cut(): void
    {
        $map = [11 => 300, 12 => 300, 13 => 120, 14 => 0];

        $groups = RoomLuckyPlace::groupReceiverCuts($map, [11, 12, 13, 14], 720);

        $this->assertSame([120 => [13], 300 => [11, 12]], $groups);
        $sum = 0;
        foreach ($groups as $amount => $ids) {
            $sum += $amount * count($ids);
        }
        $this->assertSame(720, $sum, 'the sum over the groups is the sum of the own cuts: no aggregate x N inflation');
    }

    #[Group('needs:LuckyGifts')]
    public function test_without_a_map_the_aggregate_is_split_equally_never_minted_per_receiver(): void
    {
        $this->assertSame([300 => [21, 22, 23]], RoomLuckyPlace::groupReceiverCuts([], [21, 22, 23], 900));
        $this->assertSame([], RoomLuckyPlace::groupReceiverCuts([], [1, 2, 3], 2), 'a share that rounds to nothing is no group');
        $this->assertSame([], RoomLuckyPlace::groupReceiverCuts([], [], 100));
    }

    public function test_an_old_payload_gets_the_place_its_room_type_books_it_under_and_the_table_it_was_found_in(): void
    {
        $old = ['room_id' => 77, 'room_type' => 'audio', 'room_kind' => 'room', 'room_session' => 5, 'charizma_status' => true, 'last_pk' => true, 'pk_battle_id' => 9, 'pk_battle_evidence' => true, 'user_id' => 1];

        $new = RoomLuckyRegistration::placeOfAnOldPayload($old);

        $this->assertSame(RoomGiftContext::KIND_AUDIO, $new['place']);
        $this->assertSame(77, $new['place_id']);
        $this->assertSame(5, $new['place_session']);
        $this->assertSame(['table' => GiftRooms::KIND_ROOM, 'type' => 'audio', 'charisma' => true, 'last_pk' => true, 'pk_battle_id' => 9, 'pk_battle_evidence' => true], $new['place_snapshot']);
        $this->assertSame(1, $new['user_id'], 'the rest of the payload is kept');
    }

    public function test_a_live_type_room_found_in_the_rooms_table_is_booked_live_but_looked_up_in_the_rooms_table(): void
    {
        $new = RoomLuckyRegistration::placeOfAnOldPayload(['room_id' => 3, 'room_type' => 'live', 'room_kind' => 'room']);

        $this->assertSame(RoomGiftContext::KIND_LIVE, $new['place']);
        $this->assertSame(GiftRooms::KIND_ROOM, $new['place_snapshot']['table']);
    }

    public function test_a_payload_with_no_battle_key_keeps_none_so_the_old_live_lookup_still_applies(): void
    {
        $new = RoomLuckyRegistration::placeOfAnOldPayload(['room_id' => 3, 'room_type' => 'audio', 'room_kind' => 'room']);

        $this->assertArrayNotHasKey('pk_battle_id', $new['place_snapshot']);
    }

    public function test_a_payload_that_names_no_room_is_returned_as_it_is(): void
    {
        $payload = ['user_id' => 1];

        $this->assertSame($payload, RoomLuckyRegistration::placeOfAnOldPayload($payload));
    }
}
