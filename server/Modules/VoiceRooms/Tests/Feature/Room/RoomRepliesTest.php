<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomSearchResource;
use Tests\TestCase;

/**
 * What the replies about a room say of its lock.
 */
class RoomRepliesTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    private const PASSWORD = '482913';

    private User $owner;

    private User $guest;

    private int $locked;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->fakeStreamEngine();
        Cache::flush();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $this->owner = User::factory()->create()->fresh();
        $this->guest = User::factory()->create();
        $this->locked = $this->roomOwnedBy($this->owner, ['room_pass' => self::PASSWORD, 'mode' => 3]);
    }

    private function assertClean(string $body, string $where): void
    {
        $this->assertStringNotContainsString(self::PASSWORD, $body, $where);
    }

    public function test_the_search_row(): void
    {
        $open = $this->roomOwnedBy(User::factory()->create(), ['room_pass' => '']);
        $row = fn (int $id): array => (array) RoomSearchResource::collection(Room::query()->whereKey($id)->get())->resolve()[0];

        $locked = $row($this->locked);
        $this->assertSame('', $locked['room_pass']);
        $this->assertTrue($locked['password_status']);
        $this->assertClean((string) json_encode($locked), 'the search row');
        $this->assertFalse($row($open)['password_status']);
    }

    public function test_the_app_search(): void
    {
        $directory = app(\Modules\VoiceRooms\Support\Rooms\RoomDirectory::class);
        $found = [
            'v1' => $directory->searchRooms($this->guest->id, (string) $this->owner->uid),
            'v2' => $directory->searchRoomsV2($this->guest->id, (string) $this->owner->uid, []),
        ];

        foreach ($found as $version => $rooms) {
            $this->assertContains($this->locked, array_column($rooms, 'id'), "{$version} found the room");
            $this->assertClean((string) json_encode($rooms), "search {$version}");
        }
    }

    public function test_the_lists_and_the_pages(): void
    {
        $asked = [
            [$this->guest, '/api/rooms?room_type=audio'],
            [$this->guest, '/api/rooms?room_type=audio'],
            [$this->guest, '/api/rooms/' . $this->locked],
            [$this->guest, '/api/rooms/user/' . $this->owner->id],
            [$this->guest, '/api/rooms/mine?user_id=' . $this->owner->id],
            [$this->owner, '/api/rooms/mine'],
            [$this->owner, '/api/rooms/room-user'],
        ];

        foreach ($asked as [$who, $uri]) {
            Sanctum::actingAs($who);
            $this->assertClean($this->getJson($uri)->assertOk()->getContent(), $uri);
        }
    }

    public function test_the_entry_reply(): void
    {
        foreach ([[$this->guest, self::PASSWORD], [$this->owner, null]] as [$who, $typed]) {
            Sanctum::actingAs($who);
            $response = $this->postJson('/api/rooms/enter_room', array_filter(['room_id' => $this->locked, 'room_pass' => $typed]))->assertOk();

            $this->assertClean($response->getContent(), $who->id === $this->owner->id ? 'the owner' : 'the guest');
            $this->assertSame('', $response->json('data.room_pass'));
            $this->assertTrue($response->json('data.password_status'));
        }
    }

    public function test_the_edit_reply(): void
    {
        Sanctum::actingAs($this->owner);
        $response = $this->postJson('/api/rooms/' . $this->owner->id . '/edit', ['room_pass' => '736251']);

        $this->assertSame('736251', (string) DB::table('rooms')->where('id', $this->locked)->value('room_pass'), $response->getContent());
        $this->assertStringNotContainsString('736251', $response->getContent());
        $this->assertTrue($response->json('data.password_status'));
    }
}
