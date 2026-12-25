<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The password typed on entering a room.
 */
class RoomEntryPasswordTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        Event::fake();
        $this->fakeStreamEngine();
    }

    private function enterWith(int $roomId, string $pass)
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs(User::factory()->create());

        return $this->postJson('/api/rooms/enter_room', ['room_id' => $roomId, 'room_pass' => $pass]);
    }

    public function test_a_different_password(): void
    {
        $room = $this->roomOwnedBy(User::factory()->create(), ['room_pass' => '100000']);

        foreach (['1e5', '100000.0', '+100000', '0100000'] as $typed) {
            $this->assertSame(410, $this->enterWith($room, $typed)->getStatusCode(), $typed);
        }
    }

    public function test_the_same_password(): void
    {
        $room = $this->roomOwnedBy(User::factory()->create(), ['room_pass' => '100000']);

        $this->assertSame(200, $this->enterWith($room, '100000')->getStatusCode());
    }
}
