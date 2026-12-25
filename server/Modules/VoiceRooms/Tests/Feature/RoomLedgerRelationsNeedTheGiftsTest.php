<?php

namespace Modules\VoiceRooms\Tests\Feature;

use App\Support\ModelExtensions;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider;
use Tests\TestCase;

/**
 * The rooms' relations to the gift ledger (room.gifts, room.topUserGift) point at the gifts feature's GiftLog. A server without the gifts
 * feature must not carry them: a query that asked for them there would die on a class that is not there.
 */
class RoomLedgerRelationsNeedTheGiftsTest extends TestCase
{
    private function resolverOf(string $name): mixed
    {
        return (new \ReflectionProperty(\Illuminate\Database\Eloquent\Model::class, 'relationResolvers'))->getValue()[Room::class][$name] ?? null;
    }

    private function cleanRoomResolvers(): void
    {
        $prop = new \ReflectionProperty(\Illuminate\Database\Eloquent\Model::class, 'relationResolvers');
        $saved = $prop->getValue();
        $this->beforeApplicationDestroyed(fn () => $prop->setValue(null, $saved));
        $all = $saved;
        unset($all[Room::class]['gifts'], $all[Room::class]['topUserGift']);
        $prop->setValue(null, $all);
        ModelExtensions::flush();
    }

    public function test_without_the_gifts_the_room_carries_no_ledger_relation(): void
    {
        $this->cleanRoomResolvers();

        VoiceRoomsServiceProvider::registerGiftRelations(false);
        ModelExtensions::apply('room', Room::class);

        $this->assertNull($this->resolverOf('gifts'), 'room.gifts is registered with no gifts feature');
        $this->assertNull($this->resolverOf('topUserGift'), 'room.topUserGift is registered with no gifts feature');
    }

    public function test_with_the_gifts_the_room_carries_both_ledger_relations(): void
    {
        $this->cleanRoomResolvers();

        VoiceRoomsServiceProvider::registerGiftRelations(true);
        ModelExtensions::apply('room', Room::class);

        $this->assertNotNull($this->resolverOf('gifts'));
        $this->assertNotNull($this->resolverOf('topUserGift'));
    }
}
