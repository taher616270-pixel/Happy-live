<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Modules\LuckyGifts\Support\LuckySettled;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Gifts\Events\RoomGiftCounted;
use Modules\VoiceRooms\Gifts\Lucky\RoomLuckyPlace;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;
use Tests\TestCase;

/**
 * Room Boom is a voice room's feature: a lucky gift sent during a STREAM never opens a room-boom transaction, and a voice room's boom is fed with the host's cut
 * (what the round paid the hosts), not the list price.
 */
class RoomLuckyPlaceRoomBoomGuardTest extends TestCase
{
    use DatabaseTransactions;

    private function room(string $type): Room
    {
        return Room::query()->create(['uid' => User::factory()->create()->id, 'numid' => random_int(1000000, 9999999), 'room_name' => 'room-' . uniqid(), 'type' => $type]);
    }

    private function settle(Room $room, array $snapshot, float $totalPrice, float $hostPercentage = 0.25): void
    {
        $sender = User::factory()->create(['coin_balance' => 100000]);
        $receiver = User::factory()->create();
        (new RoomLuckyPlace(GiftRooms::KIND_ROOM))->settled(new LuckySettled('room', $room->id, $sender->id, [$receiver->id], [
            'receiver_cut_map' => [$receiver->id => 100], 'coins_for_receiver' => 100, 'total_price' => $totalPrice, 'host_percentage' => $hostPercentage,
            'sent_at' => time(), 'place_snapshot' => $snapshot,
        ], 'qa-job-' . uniqid()));
    }

    public function test_a_lucky_gift_in_a_stream_opens_no_room_boom_transaction(): void
    {
        Event::fake([RoomGiftCounted::class]);
        $room = $this->room('live');

        $this->settle($room, ['type' => 'live', 'table' => GiftRooms::KIND_ROOM], 1000);

        Event::assertNotDispatched(RoomGiftCounted::class);
    }

    public function test_a_lucky_gift_in_a_voice_room_feeds_the_boom_with_the_hosts_cut(): void
    {
        Event::fake([RoomGiftCounted::class]);
        $room = $this->room('audio');

        $this->settle($room, ['type' => 'audio', 'table' => GiftRooms::KIND_ROOM], 1000, 0.25);

        Event::assertDispatched(RoomGiftCounted::class, fn (RoomGiftCounted $e) => $e->roomId === $room->id && $e->roomType === 'audio' && (int) $e->total === 250);
    }

    public function test_a_voice_room_payout_of_nothing_counts_nothing(): void
    {
        Event::fake([RoomGiftCounted::class]);
        $room = $this->room('audio');

        $this->settle($room, ['type' => 'audio', 'table' => GiftRooms::KIND_ROOM], 0);

        Event::assertNotDispatched(RoomGiftCounted::class);
    }
}
