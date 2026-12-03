<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The engine names a room by rooms.id. RoomOccupancyReconciler::resolveRoom cast
 * the name with (int), so "12abc" or "012" -- different engine rooms -- were
 * read as room 12 and their participants written into its visitors (#123).
 */
class EngineRoomNameResolvesExactlyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->withoutMiddleware(\Modules\VoiceRooms\Http\Middleware\VerifyUtdStreamWebhook::class);
    }

    private function joined(string $roomName, int $userId)
    {
        return $this->postJson('/api/utd-stream-webhook', [
            'event' => 'participant_joined',
            'room' => ['name' => $roomName],
            'participant' => ['identity' => (string) $userId],
        ])->assertOk();
    }

    public function test_only_the_exact_room_id_names_the_room(): void
    {
        $owner = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        $user = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        $roomId = (int) DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'qa-' . uniqid(),
            'room_status' => 1, 'room_class' => 1, 'room_type' => 1, 'room_cover' => 'room/qa.png',
            'room_description' => 'QA', 'room_welcome' => 'QA', 'muted_users' => '[]', 'type' => 'audio',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ([$roomId . 'abc', '0' . $roomId, $roomId . '.0'] as $name) {
            $this->joined($name, $user->id);
        }
        $this->assertSame(0, DB::table('room_visitors')->where('room_id', $roomId)->count(), 'another engine room was read as this one');

        $this->joined((string) $roomId, $user->id);
        $this->assertSame(1, DB::table('room_visitors')->where('room_id', $roomId)->where('user_id', $user->id)->count());
    }
}
