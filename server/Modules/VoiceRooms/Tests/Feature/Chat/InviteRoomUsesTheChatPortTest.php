<?php

namespace Modules\VoiceRooms\Tests\Feature\Chat;

use Modules\VoiceRooms\Domain\Services\EnteranceRoomServices;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/** The room's invitation talks to the chat only through the ChatInbox port: the numbers go in the port's order, and a base without the chat answers an error. */
#[Group('needs:Chat')]
class InviteRoomUsesTheChatPortTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Chat');
    }

    use DatabaseTransactions;

    private function aRoom(User $owner): int
    {
        return DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 1, 'type' => 'audio', 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA Room',
            'room_status' => 1, 'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_invite_passes_the_ids_to_the_port_in_its_order(): void
    {
        $owner = User::factory()->create();
        $receiver = User::factory()->create(['is_logout' => 1]);
        $roomId = $this->aRoom($owner);

        $asked = null;
        FeatureCalls::flush();
        FeatureCalls::register('chat.send_room_invite', 'chat', function (...$args) use (&$asked) {
            $asked = $args;

            return 5;
        });

        $response = app(EnteranceRoomServices::class)->makeRequestInviteRoom($owner, new Request(['owner_id' => $owner->id, 'user_id' => $receiver->id]));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([(int) $owner->id, (int) $receiver->id, (int) $owner->id, $roomId], $asked);
    }

    public function test_without_the_chat_the_invite_answers_404_with_the_translated_message(): void
    {
        $owner = User::factory()->create();
        $receiver = User::factory()->create();
        $this->aRoom($owner);
        FeatureCalls::flush();

        $response = app(EnteranceRoomServices::class)->makeRequestInviteRoom($owner, new Request(['owner_id' => $owner->id, 'user_id' => $receiver->id]));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(__('chat_not_available'), $response->getData(true)['message']);
        $this->assertNotSame('chat_not_available', __('chat_not_available'), 'the key has a translation');
    }
}
