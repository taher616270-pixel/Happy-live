<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * #929: rooms/up-microphone and rooms/leave-microphone resolved the seated
 * user from the caller-supplied `user_id` (MicService::upMic2 / goMic2) and
 * never compared it with the authenticated user. Measured on main d82fb4ee:
 * B posting {user_id: A} seated A, took A's occupied seat, or removed A.
 *
 * The seat actor is the caller. Leaving someone else's seat is a moderation
 * act gated by the existing granular power `remove_from_mic` (owner always).
 */
class MicSeatActorIsTheCallerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'rooms', 'room_microphones', 'room_administrators'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Cache::flush();
        Queue::fake();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function roomOf(User $owner, ?string $admins = null): int
    {
        return DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 1, 'type' => 'audio', 'room_admin' => $admins,
            'numid' => rand(1000000, 9000000), 'room_name' => 'QA Room', 'room_status' => 1,
            'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seat(int $roomId, int $position, ?int $userId, string $status = '1'): int
    {
        return DB::table('room_microphones')->insertGetId([
            'room_id' => $roomId, 'position' => $position, 'user_id' => $userId, 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seatHolder(int $roomId, int $position): ?int
    {
        $v = DB::table('room_microphones')->where('room_id', $roomId)->where('position', $position)->value('user_id');
        return $v === null ? null : (int) $v;
    }

    // ---- up-microphone -------------------------------------------------

    public function test_up_microphone_seats_the_caller_even_when_another_user_id_is_sent(): void
    {
        $owner = User::factory()->create();
        $victim = User::factory()->create();
        $caller = User::factory()->create();
        $roomId = $this->roomOf($owner);

        Sanctum::actingAs($caller);
        $this->postJson('api/rooms/up-microphone', [
            'room_id' => $roomId, 'owner_id' => $owner->id, 'position' => 3, 'user_id' => $victim->id,
        ])->assertOk();

        $this->assertSame($caller->id, $this->seatHolder($roomId, 3), 'the seat belongs to the caller, never to the user_id in the body');
        $this->assertSame(0, DB::table('room_microphones')->where('room_id', $roomId)->where('user_id', $victim->id)->count());
    }

    public function test_up_microphone_without_user_id_still_seats_the_caller(): void
    {
        $owner = User::factory()->create();
        $caller = User::factory()->create();
        $roomId = $this->roomOf($owner);

        Sanctum::actingAs($caller);
        $this->postJson('api/rooms/up-microphone', ['room_id' => $roomId, 'owner_id' => $owner->id, 'position' => 2])
            ->assertOk();

        $this->assertSame($caller->id, $this->seatHolder($roomId, 2));
    }

    public function test_up_microphone_refuses_a_seat_someone_else_holds(): void
    {
        $owner = User::factory()->create();
        $holder = User::factory()->create();
        $caller = User::factory()->create();
        $roomId = $this->roomOf($owner);
        $this->seat($roomId, 4, $holder->id);

        Sanctum::actingAs($caller);
        $this->postJson('api/rooms/up-microphone', ['room_id' => $roomId, 'owner_id' => $owner->id, 'position' => 4])
            ->assertStatus(407);

        $this->assertSame($holder->id, $this->seatHolder($roomId, 4), 'an occupied seat is never taken over');
    }

    public function test_up_microphone_lets_the_holder_re_take_his_own_seat(): void
    {
        $owner = User::factory()->create();
        $holder = User::factory()->create();
        $roomId = $this->roomOf($owner);
        $this->seat($roomId, 4, $holder->id);

        Sanctum::actingAs($holder);
        $this->postJson('api/rooms/up-microphone', ['room_id' => $roomId, 'owner_id' => $owner->id, 'position' => 4])
            ->assertOk();

        $this->assertSame($holder->id, $this->seatHolder($roomId, 4));
    }

    // ---- leave-microphone ----------------------------------------------

    public function test_leave_microphone_cannot_remove_another_user_by_user_id(): void
    {
        $owner = User::factory()->create();
        $victim = User::factory()->create();
        $caller = User::factory()->create();
        $roomId = $this->roomOf($owner);
        $this->seat($roomId, 5, $victim->id);

        Sanctum::actingAs($caller);
        $this->postJson('api/rooms/leave-microphone', ['room_id' => $roomId, 'owner_id' => $owner->id, 'user_id' => $victim->id])
            ->assertStatus(407);

        $this->assertSame($victim->id, $this->seatHolder($roomId, 5), 'a stranger cannot pull someone off the mic');
    }

    public function test_leave_microphone_removes_the_caller_himself(): void
    {
        $owner = User::factory()->create();
        $caller = User::factory()->create();
        $roomId = $this->roomOf($owner);
        $this->seat($roomId, 5, $caller->id);

        Sanctum::actingAs($caller);
        $this->postJson('api/rooms/leave-microphone', ['room_id' => $roomId, 'owner_id' => $owner->id])
            ->assertOk();

        $this->assertNull($this->seatHolder($roomId, 5));
    }

    public function test_leave_microphone_lets_the_owner_remove_a_guest(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $roomId = $this->roomOf($owner);
        $this->seat($roomId, 6, $guest->id);

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/leave-microphone', ['room_id' => $roomId, 'owner_id' => $owner->id, 'user_id' => $guest->id])
            ->assertOk();

        $this->assertNull($this->seatHolder($roomId, 6));
    }

    public function test_leave_microphone_lets_an_admin_with_remove_from_mic_remove_a_guest(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $guest = User::factory()->create();
        $roomId = $this->roomOf($owner);
        DB::table('room_administrators')->insert([
            'room_id' => $roomId, 'user_id' => $admin->id, 'permissions' => json_encode(['remove_from_mic']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->seat($roomId, 7, $guest->id);

        Sanctum::actingAs($admin);
        $this->postJson('api/rooms/leave-microphone', ['room_id' => $roomId, 'owner_id' => $owner->id, 'user_id' => $guest->id])
            ->assertOk();

        $this->assertNull($this->seatHolder($roomId, 7));
    }

    public function test_leave_microphone_refuses_an_admin_without_remove_from_mic(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $guest = User::factory()->create();
        $roomId = $this->roomOf($owner);
        DB::table('room_administrators')->insert([
            'room_id' => $roomId, 'user_id' => $admin->id, 'permissions' => json_encode(['manage_chat']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->seat($roomId, 7, $guest->id);

        Sanctum::actingAs($admin);
        $this->postJson('api/rooms/leave-microphone', ['room_id' => $roomId, 'owner_id' => $owner->id, 'user_id' => $guest->id])
            ->assertStatus(407);

        $this->assertSame($guest->id, $this->seatHolder($roomId, 7));
    }
}
