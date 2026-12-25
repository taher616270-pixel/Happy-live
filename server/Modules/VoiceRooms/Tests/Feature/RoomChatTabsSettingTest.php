<?php

namespace Modules\VoiceRooms\Tests\Feature;

use Modules\VoiceRooms\Http\Resources\Api\V1\EnterRoomCollection;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * rooms.chat_tabs_enabled, an owner-only room setting (default off), modelled on is_comment_closed
 * but writing false explicitly. The change reaches viewers through the app's own RTM message (like isCommentsClosed).
 */
#[Group('needs:Chat')]
class RoomChatTabsSettingTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Chat');
    }

    use DatabaseTransactions;

    private function room(int $ownerId): Room
    {
        $id = DB::table('rooms')->insertGetId([
            'uid' => $ownerId, 'mode' => 1, 'room_pass' => 'x', 'type' => 'audio', 'room_status' => 1,
            'numid' => random_int(1000000, 9000000), 'room_name' => 'T ' . uniqid(),
            'muted_users' => '', 'writing_disabled' => 0, 'is_pk_custom' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Room::find($id);
    }

    public function test_default_off_owner_enables_then_disables_and_reply_carries_the_field(): void
    {
        $owner = User::factory()->create();
        $room = $this->room($owner->id);
        $this->assertFalse($room->chat_tabs_enabled);

        Sanctum::actingAs($owner);
        $this->postJson("api/rooms/{$room->id}/chat_tabs", ['status' => true])
            ->assertOk()->assertJsonPath('data.chat_tabs_enabled', true);
        $this->assertTrue($room->fresh()->chat_tabs_enabled);

        $this->postJson("api/rooms/{$room->id}/chat_tabs", ['status' => false])
            ->assertOk()->assertJsonPath('data.chat_tabs_enabled', false);
        $this->assertFalse($room->fresh()->chat_tabs_enabled, 'false must be written, not ignored');
    }

    public function test_non_owner_gets_403_and_nothing_changes(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $room = $this->room($owner->id);

        Sanctum::actingAs($other);
        $this->postJson("api/rooms/{$room->id}/chat_tabs", ['status' => true])->assertStatus(403);
        $this->assertFalse($room->fresh()->chat_tabs_enabled);
    }

    public function test_status_is_required_and_boolean(): void
    {
        $owner = User::factory()->create();
        $room = $this->room($owner->id);
        Sanctum::actingAs($owner);

        $this->postJson("api/rooms/{$room->id}/chat_tabs", [])->assertStatus(422);
        $this->postJson("api/rooms/{$room->id}/chat_tabs", ['status' => 'maybe'])->assertStatus(422);
    }

    public function test_the_enter_room_collection_carries_the_field(): void
    {
        $owner = User::factory()->create();
        $room = $this->room($owner->id);
        $room->update(['chat_tabs_enabled' => true]);

        foreach ([EnterRoomCollection::class] as $cls) {
            $on = (new $cls($room->fresh()))->toArray(request());
            $this->assertArrayHasKey('chat_tabs_enabled', $on, $cls);
            $this->assertTrue($on['chat_tabs_enabled'], $cls);
            $off = (new $cls($room->fresh()->forceFill(['chat_tabs_enabled' => false])))->toArray(request());
            $this->assertFalse($off['chat_tabs_enabled'], $cls);
        }
    }
}
