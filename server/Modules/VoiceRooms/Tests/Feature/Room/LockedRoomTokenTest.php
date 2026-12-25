<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The voice token of a room locked with a password.
 */
class LockedRoomTokenTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    private User $owner;

    private User $guest;

    private int $locked;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->fakeStreamEngine();
        Cache::flush();
        $this->owner = User::factory()->create();
        $this->guest = User::factory()->create();
        $this->locked = $this->roomOwnedBy($this->owner, ['room_pass' => '482913', 'mode' => 3]);
    }

    private function enterWith(User $user, int $roomId, ?string $pass)
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs($user);

        return $this->postJson('/api/rooms/enter_room', array_filter(['room_id' => $roomId, 'room_pass' => $pass]));
    }

    private function leftTheRoom(User $user): void
    {
        DB::table('users')->where('id', $user->id)->update(['now_room_uid' => 0]);
    }

    public function test_a_guest_before_entering(): void
    {
        $response = $this->mintStreamToken($this->guest, $this->locked);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('room_locked', $response->json('data.code'));
        $this->assertStringNotContainsString('qa-token', $response->getContent());
        $this->assertStringNotContainsString('482913', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_a_guest_after_a_wrong_password(): void
    {
        $this->assertSame(410, $this->enterWith($this->guest, $this->locked, '111111')->getStatusCode());

        $this->assertSame(409, $this->mintStreamToken($this->guest, $this->locked)->getStatusCode());
    }

    public function test_the_streaming_service(): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs($this->guest);

        $this->assertSame(409, $this->postJson('/api/stream/token', ['room_name' => (string) $this->locked, 'service' => 'streaming'])->getStatusCode());
    }

    public function test_a_guest_who_entered(): void
    {
        $this->enterWith($this->guest, $this->locked, '482913')->assertOk();
        $this->mintStreamToken($this->guest, $this->locked)->assertOk();

        $this->leftTheRoom($this->guest);

        $this->mintStreamToken($this->guest, $this->locked)->assertOk();
    }

    public function test_a_new_password_after_leaving(): void
    {
        $this->enterWith($this->guest, $this->locked, '482913')->assertOk();
        $this->postJson('/api/rooms/quit_room', ['owner_id' => $this->owner->id, 'room_id' => $this->locked])->assertOk();
        DB::table('rooms')->where('id', $this->locked)->update(['room_pass' => '736251']);

        $this->assertSame(409, $this->mintStreamToken($this->guest, $this->locked)->getStatusCode());
    }

    public function test_a_guest_inside_when_the_room_is_locked(): void
    {
        $open = $this->roomOwnedBy($this->owner, ['room_pass' => '', 'mode' => 3]);
        $this->enterWith($this->guest, $open, null)->assertOk();
        DB::table('rooms')->where('id', $open)->update(['room_pass' => '736251']);

        $this->mintStreamToken($this->guest, $open)->assertOk();
        $this->assertSame(409, $this->mintStreamToken(User::factory()->create(), $open)->getStatusCode());
    }

    public function test_the_owner_and_an_open_room(): void
    {
        $open = $this->roomOwnedBy(User::factory()->create(), ['room_pass' => '', 'mode' => 3]);

        $this->mintStreamToken($this->owner, $this->locked)->assertOk();
        $this->mintStreamToken($this->guest, $open)->assertOk();
    }
}
