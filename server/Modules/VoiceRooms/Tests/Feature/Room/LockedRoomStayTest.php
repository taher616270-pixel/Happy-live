<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Domain\Services\RoomExpulsion;
use Modules\VoiceRooms\Entities\Room;
use Tests\TestCase;

/**
 * The people who are inside a room locked with a password.
 */
class LockedRoomStayTest extends TestCase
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

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function enterWith(User $user, int $roomId, ?string $pass = null)
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs($user);

        return $this->postJson('/api/rooms/enter_room', array_filter(['room_id' => $roomId, 'room_pass' => $pass]));
    }

    private function quit(User $user, User $owner, int $roomId)
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/rooms/quit_room', ['owner_id' => $owner->id, 'room_id' => $roomId]);
    }

    private function setPassword(int $roomId, string $pass): void
    {
        DB::table('rooms')->where('id', $roomId)->update(['room_pass' => $pass]);
    }

    private function lostTheConnection(User $user, int $roomId): void
    {
        DB::table('room_visitors')->where('room_id', $roomId)->where('user_id', $user->id)->delete();
        DB::table('users')->where('id', $user->id)->update(['now_room_uid' => null]);
    }

    public function test_a_room_admin_enters_and_joins_as_admin(): void
    {
        $admin = User::factory()->create();
        DB::table('rooms')->where('id', $this->locked)->update(['room_admin' => (string) $admin->id]);

        $this->assertSame(409, $this->enterWith($admin, $this->locked)->getStatusCode());
        $this->enterWith($admin, $this->locked, '482913')->assertOk();
        $this->mintStreamToken($admin, $this->locked)->assertOk();

        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), '/token') && ($request['role'] ?? null) === 'admin');
    }

    public function test_a_long_stay(): void
    {
        $this->enterWith($this->guest, $this->locked, '482913')->assertOk();
        $this->lostTheConnection($this->guest, $this->locked);

        for ($hour = 1; $hour <= 30; $hour++) {
            $this->travel(1)->hours();
            $this->assertSame(200, $this->mintStreamToken($this->guest, $this->locked)->getStatusCode(), "hour {$hour}");
        }
    }

    public function test_a_reconnect_after_the_room_is_locked(): void
    {
        $open = $this->roomOwnedBy($this->owner, ['room_pass' => '', 'mode' => 3]);
        $this->enterWith($this->guest, $open)->assertOk();
        for ($hour = 1; $hour <= 3; $hour++) {
            $this->travel(1)->hours();
            $this->mintStreamToken($this->guest, $open)->assertOk();
        }

        $this->setPassword($open, '736251');
        $this->lostTheConnection($this->guest, $open);

        $this->mintStreamToken($this->guest, $open)->assertOk();
        $this->travel(1)->hours();
        $this->mintStreamToken($this->guest, $open)->assertOk();
    }

    public function test_a_reconnect_after_the_password_changes(): void
    {
        $this->enterWith($this->guest, $this->locked, '482913')->assertOk();
        $this->setPassword($this->locked, '736251');
        $this->lostTheConnection($this->guest, $this->locked);

        $this->mintStreamToken($this->guest, $this->locked)->assertOk();
    }

    public function test_a_reconnect_with_an_empty_cache(): void
    {
        $this->enterWith($this->guest, $this->locked, '482913')->assertOk();
        Cache::flush();

        $this->mintStreamToken($this->guest, $this->locked)->assertOk();
    }

    public function test_coming_back_after_leaving(): void
    {
        $open = $this->roomOwnedBy($this->owner, ['room_pass' => '', 'mode' => 3]);
        $gone = User::factory()->create();
        $this->enterWith($this->guest, $open)->assertOk();
        $this->quit($this->guest, $this->owner, $open)->assertOk();
        $this->mintStreamToken($this->guest, $open)->assertOk();
        $this->enterWith($gone, $open)->assertOk();
        $this->setPassword($open, '736251');
        $this->lostTheConnection($gone, $open);

        $this->assertSame(409, $this->mintStreamToken($this->guest, $open)->getStatusCode());

        $this->travel(3)->hours();
        $this->assertSame(409, $this->mintStreamToken($gone, $open)->getStatusCode());
    }

    public function test_after_a_kick(): void
    {
        $this->enterWith($this->guest, $this->locked, '482913')->assertOk();
        app(RoomExpulsion::class)->expel(Room::query()->findOrFail($this->locked), (int) $this->guest->id, 300);

        $this->assertSame(409, $this->mintStreamToken($this->guest, $this->locked)->getStatusCode());
    }

    public function test_going_from_one_room_to_another(): void
    {
        $other = User::factory()->create();
        $first = $this->roomOwnedBy($other, ['room_pass' => '', 'mode' => 3]);
        $this->enterWith($this->guest, $first)->assertOk();
        $this->enterWith($this->guest, $this->locked, '482913')->assertOk();
        $this->quit($this->guest, $other, $first)->assertOk();

        $this->mintStreamToken($this->guest, $this->locked)->assertOk();
    }

    public function test_an_invited_guest(): void
    {
        $open = $this->roomOwnedBy(User::factory()->create(), ['room_pass' => '', 'mode' => 3]);
        $this->enterWith($this->guest, $open)->assertOk();
        $this->mintStreamToken($this->guest, $open)->assertOk();

        $sent = null;
        FeatureCalls::flush();
        FeatureCalls::register('chat.send_room_invite', 'chat', function (...$args) use (&$sent) {
            $sent = $args;

            return 5;
        });
        $invited = User::factory()->create(['is_logout' => 1]);
        Sanctum::actingAs($this->owner);
        $answer = $this->postJson('/api/rooms/invite-user', ['user_id' => $invited->id, 'owner_id' => $this->owner->id])->assertOk();

        $this->assertSame($this->locked, $sent[3] ?? null, 'the invitation names the room');
        $this->assertStringNotContainsString('482913', $answer->getContent());
        $this->assertSame(409, $this->enterWith($invited, $this->locked)->getStatusCode());
        $this->enterWith($invited, $this->locked, '482913')->assertOk();
        $this->mintStreamToken($invited, $this->locked)->assertOk();
    }
}
