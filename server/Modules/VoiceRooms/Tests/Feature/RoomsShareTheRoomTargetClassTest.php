<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use Modules\RoomTarget\Entities\RoomTarget;
use Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider;
use Tests\TestCase;

/** The delete key of the room target's rows is listed by the rooms only when the room target did not list it itself: two claims of one class stop the server at boot. */
final class RoomsShareTheRoomTargetClassTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HandleActionRegistry::flush();
    }

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        parent::tearDown();
    }

    public function test_the_rooms_list_it_when_nobody_does(): void
    {
        VoiceRoomsServiceProvider::registerHandleActions();

        $this->assertSame('rooms', HandleActionRegistry::listedBy('deletePermissions', RoomTarget::class));
        $this->assertSame('room-target', HandleActionPolicy::deletePermissions()[RoomTarget::class] ?? null, 'the key that deletes a row is the one it was');
    }

    public function test_the_rooms_start_beside_a_room_target_that_lists_its_own(): void
    {
        HandleActionRegistry::register('room_target', ['deletePermissions' => [RoomTarget::class => 'room-target']]);

        VoiceRoomsServiceProvider::registerHandleActions();

        $this->assertSame('room_target', HandleActionRegistry::listedBy('deletePermissions', RoomTarget::class));
    }
}
