<?php

namespace Modules\VoiceRooms\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\VoiceRooms\Entities\RoomMicrophone;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The seat a `participant_left` lets go of is only let go for the engine: the middleware stays on here (the other test class turns it off to talk to
 * the handler), and a call with no signature or a wrong one answers 401 and frees nothing.
 */
class UtdStreamWebhookSeatNeedsTheSignatureTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // a configured secret: a signature that is wrong then answers 401 (without one the middleware answers 500, a different refusal)
        \Modules\VoiceRooms\Services\StreamSettings::set('callback_secret', 'test-callback-secret');
    }

    /** @return array{0: int, 1: int, 2: array<string, mixed>} room id, user id, body */
    private function seated(): array
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        RoomMicrophone::create(['room_id' => $roomId, 'user_id' => $user->id, 'position' => 1, 'status' => 0]);

        return [$roomId, $user->id, [
            'event' => 'participant_left',
            'room' => ['name' => (string) $roomId, 'sid' => 'RM_x'],
            'participant' => ['identity' => (string) $user->id, 'sid' => 'PA_1'],
        ]];
    }

    public function test_a_participant_left_with_no_signature_frees_no_seat(): void
    {
        [$roomId, $userId, $body] = $this->seated();

        $this->postJson('api/utd-stream-webhook', $body)->assertStatus(401);

        $this->assertSame(1, RoomMicrophone::where('room_id', $roomId)->where('user_id', $userId)->count());
    }

    public function test_a_participant_left_with_a_wrong_signature_frees_no_seat(): void
    {
        [$roomId, $userId, $body] = $this->seated();

        $this->postJson('api/utd-stream-webhook', $body, ['X-UTD-Stream-Signature' => 'sha256=' . str_repeat('0', 64)])->assertStatus(401);

        $this->assertSame(1, RoomMicrophone::where('room_id', $roomId)->where('user_id', $userId)->count());
    }
}
