<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
use Tests\TestCase;

/**
 * The seat routes the app dials over HTTP: lock_microphone_place, unlock_microphone_place, mute_microphone, unmute_microphone,
 * kick_microphone and quit_room. Each answers the owner and moves the seat row (or answers), refuses a stranger with 407/408, and
 * needs a login. (up-microphone and leave-microphone are in MicSeatActorIsTheCallerTest.)
 */
class RoomMicApiTest extends TestCase
{
    use BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function seatStatus(int $roomId, int $position): ?int
    {
        $v = DB::table('room_microphones')->where('room_id', $roomId)->where('position', $position)->value('status');

        return $v === null ? null : (int) $v;
    }

    /** @return array<string, array{0: string, 1: int}> route => the seat status it leaves */
    public static function seatRoutes(): array
    {
        return [
            'lock' => ['lock_microphone_place', -1],
            'unlock' => ['unlock_microphone_place', 0],
            'mute' => ['mute_microphone', -2],
            'unmute' => ['unmute_microphone', 0],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('seatRoutes')]
    public function test_the_owner_moves_the_seat_and_a_stranger_cannot(string $route, int $left): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        $seat = ['room_id' => $roomId, 'owner_id' => $owner->id, 'position' => 2];
        // start from the opposite of what the route leaves
        DB::table('room_microphones')->insert(['room_id' => $roomId, 'position' => 2, 'user_id' => null, 'status' => $left === 0 ? -1 : 0, 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($stranger);
        $this->postJson("api/rooms/{$route}", $seat)->assertStatus(407);
        $this->assertSame($left === 0 ? -1 : 0, $this->seatStatus($roomId, 2), 'a stranger left the seat as it was');

        Sanctum::actingAs($owner);
        $this->postJson("api/rooms/{$route}", $seat)->assertOk();
        $this->assertSame($left, $this->seatStatus($roomId, 2));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('seatRoutes')]
    public function test_the_seat_routes_need_a_login(string $route): void
    {
        $this->postJson("api/rooms/{$route}", ['room_id' => 1, 'position' => 1])->assertUnauthorized();
    }

    public function test_a_seat_beyond_the_room_mode_is_refused(): void
    {
        $owner = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/lock_microphone_place', ['room_id' => $roomId, 'owner_id' => $owner->id, 'position' => 99])->assertStatus(407);
        $this->assertNull($this->seatStatus($roomId, 99));
    }

    public function test_kick_microphone_answers_the_owner_and_refuses_a_stranger(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);

        Sanctum::actingAs($stranger);
        $this->postJson('api/rooms/kick_microphone', ['room_id' => $roomId])->assertStatus(408);

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/kick_microphone', ['room_id' => $roomId])->assertOk();
        $this->postJson('api/rooms/kick_microphone', ['room_id' => 987654321])->assertStatus(408);
    }

    public function test_quit_room_frees_the_callers_seat(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        DB::table('room_microphones')->insert(['room_id' => $roomId, 'position' => 3, 'user_id' => $guest->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($guest);
        $this->postJson('api/rooms/quit_room', ['room_id' => $roomId, 'owner_id' => $owner->id])->assertOk()->assertJsonPath('data.visitor_ids_list', fn ($v) => is_array($v) || $v === null);

        $this->assertSame(0, DB::table('room_microphones')->where('user_id', $guest->id)->count(), 'the seat of the one who quit is freed');
    }

    public function test_quit_room_without_a_room_is_a_422_and_needs_a_login(): void
    {
        $this->postJson('api/rooms/quit_room', [])->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('api/rooms/quit_room', [])->assertStatus(422);
    }
}
