<?php

namespace Modules\VoiceRooms\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Entities\RoomMicrophone;
use Modules\VoiceRooms\Http\Middleware\VerifyUtdStreamWebhook;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * A user who leaves the engine with the app (a crash, a dead network, the app killed) never calls the server, so the seat the rooms' mirror
 * (`room_microphones`) gave him stayed. The engine's `participant_left` is the one word that says he is gone: his seat in that room is let go,
 * nobody else's is, and a room that is not a voice room is left alone.
 */
class UtdStreamWebhookFreesTheSeatTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyUtdStreamWebhook::class);
    }

    private function left(int $roomId, int $userId, ?string $sid = null): void
    {
        $this->event('participant_left', $roomId, $userId, $sid);
    }

    private function joined(int $roomId, int $userId, string $sid): void
    {
        $this->event('participant_joined', $roomId, $userId, $sid);
    }

    private function event(string $event, int $roomId, int $userId, ?string $sid): void
    {
        $this->postJson('api/utd-stream-webhook', [
            'event' => $event,
            'room' => ['name' => (string) $roomId, 'sid' => 'RM_x'],
            'participant' => ['identity' => (string) $userId] + ($sid === null ? [] : ['sid' => $sid]),
        ])->assertOk();
    }

    private function seat(int $roomId, int $userId, int $position): void
    {
        RoomMicrophone::create(['room_id' => $roomId, 'user_id' => $userId, 'position' => $position, 'status' => 0]);
    }

    public function test_the_seat_of_the_user_who_left_the_engine_is_freed_and_the_neighbours_stay(): void
    {
        $owner = $this->appUser();
        $gone = $this->appUser();
        $stays = $this->appUser();
        $roomId = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $this->seat($roomId, $gone->id, 1);
        $this->seat($roomId, $stays->id, 2);

        $this->left($roomId, $gone->id);

        $this->assertSame(0, RoomMicrophone::where('room_id', $roomId)->where('user_id', $gone->id)->count(), 'the seat the engine no longer has is let go');
        $this->assertSame(1, RoomMicrophone::where('room_id', $roomId)->where('user_id', $stays->id)->count(), 'nobody else loses a seat');
    }

    public function test_a_user_who_left_one_room_keeps_his_seat_in_another(): void
    {
        $here = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $there = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $this->seat($there, $user->id, 3);

        $this->left($here, $user->id);

        $this->assertSame(1, RoomMicrophone::where('room_id', $there)->where('user_id', $user->id)->count());
    }

    public function test_a_room_that_is_not_a_voice_room_is_left_alone(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'live']);
        $user = $this->appUser();
        $this->seat($roomId, $user->id, 1);

        $this->left($roomId, $user->id);

        $this->assertSame(1, DB::table('room_microphones')->where('room_id', $roomId)->where('user_id', $user->id)->count());
    }

    public function test_a_user_with_no_seat_is_answered_ok_and_nothing_changes(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $other = $this->appUser();
        $this->seat($roomId, $other->id, 1);

        $this->left($roomId, $this->appUser()->id);

        $this->assertSame(1, RoomMicrophone::where('room_id', $roomId)->count());
    }

    public function test_a_late_left_of_an_old_connection_does_not_free_the_seat_of_the_session_that_runs_now(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $this->joined($roomId, $user->id, 'PA_old');
        $this->joined($roomId, $user->id, 'PA_new'); // came back on a new connection
        $this->seat($roomId, $user->id, 1);

        $this->left($roomId, $user->id, 'PA_old'); // the end of the first connection arrives after the second began

        $this->assertSame(1, RoomMicrophone::where('room_id', $roomId)->where('user_id', $user->id)->count(), 'the running session keeps its seat');
    }

    public function test_the_left_of_the_session_that_runs_frees_its_seat(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $this->joined($roomId, $user->id, 'PA_old');
        $this->joined($roomId, $user->id, 'PA_new');
        $this->seat($roomId, $user->id, 1);

        $this->left($roomId, $user->id, 'PA_new');

        $this->assertSame(0, RoomMicrophone::where('room_id', $roomId)->where('user_id', $user->id)->count());
    }

    public function test_an_owner_with_two_voice_rooms_loses_the_seat_of_the_room_that_was_left_only(): void
    {
        $owner = $this->appUser();
        $first = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $second = $this->roomOwnedBy($owner, ['type' => 'audio', 'numid' => random_int(9100000, 9900000)]);
        $user = $this->appUser();
        $this->seat($first, $user->id, 1);
        $this->seat($second, $user->id, 2);

        $this->left($second, $user->id);

        $this->assertSame(1, RoomMicrophone::where('room_id', $first)->where('user_id', $user->id)->count(), 'the other room of the same owner keeps the seat');
        $this->assertSame(0, RoomMicrophone::where('room_id', $second)->where('user_id', $user->id)->count());
    }

    public function test_a_helper_that_throws_is_logged_as_an_error_and_the_engine_still_gets_its_200(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $this->seat($roomId, $user->id, 1);
        $this->mock(\Modules\VoiceRooms\Contracts\RoomPks::class)
            ->shouldIgnoreMissing()
            ->shouldReceive('syncMics')->andThrow(new \RuntimeException('the PK mirror is down'));
        \Illuminate\Support\Facades\Log::spy();

        $this->left($roomId, $user->id); // assertOk inside

        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn ($message) => $message === 'seat release on participant_left failed')->once();
    }
}
