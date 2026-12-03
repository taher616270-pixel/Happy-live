<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `live_ended` is one of 10 documented UTD-Stream webhook events the
 * controller used to drop into the unknown-event `default` branch (#196;
 * 94 dropped events/day measured on the demo). Its payload
 * (room.name / room.sid / participant.identity / participant.reason —
 * utdsoftware.com/ar/developers/webhooks) is identical in shape to
 * room_finished's, and it means the same thing: the live broadcast is over.
 * It must reuse RoomOccupancyReconciler::deactivateRoom, the exact path
 * room_finished and rooms:sync-occupancy already use — no new logic.
 */
class UtdStreamWebhookLiveEndedTest extends TestCase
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

    public function test_live_ended_deactivates_the_room_like_room_finished(): void
    {
        $owner = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        $viewer = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        $roomId = (int) DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'qa-' . uniqid(),
            'room_status' => 1, 'room_class' => 1, 'room_type' => 1, 'room_cover' => 'room/qa.png',
            'room_description' => 'QA', 'room_welcome' => 'QA', 'muted_users' => '[]', 'type' => 'audio',
            'is_live' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('room_visitors')->insert([
            'room_id' => $roomId, 'user_id' => $viewer->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->postJson('/api/utd-stream-webhook', [
            'event' => 'live_ended',
            'room' => ['name' => (string) $roomId, 'sid' => 'RM_' . uniqid()],
            'participant' => ['identity' => (string) $owner->id, 'reason' => 'host_left'],
        ])->assertOk();

        $this->assertSame(0, DB::table('room_visitors')->where('room_id', $roomId)->count());
        $this->assertSame(0, (int) DB::table('rooms')->where('id', $roomId)->value('is_live'));
    }
}
