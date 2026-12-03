<?php

namespace Modules\Chat\Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\ChatGroups\Entities\ChatGroup;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatReport;
use Modules\Chat\Entities\ChatRoomMember;
use Modules\ChatGroups\Services\GroupService;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

class ChatReportEndpointTest extends TestCase
{
    use OpensChatSwitches;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
    }
    use DatabaseTransactions;

    private const URL = '/api/chat/report';

    private function appAuthHeaders(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer ' . $user->createToken('qa-chat-report')->plainTextToken];
    }

    private function joinGroup(ChatGroup $group, User $user, string $role = 'member'): void
    {
        ChatRoomMember::create([
            'chat_room_id' => $group->chat_room_id,
            'user_id'      => $user->id,
            'role'         => $role,
            'status'       => 'active',
            'joined_at'    => now(),
        ]);
    }

    public function test_reporting_a_user_directly(): void
    {
        $reporter = User::factory()->create();
        $target   = User::factory()->create();

        $response = $this->postJson(self::URL, [
            'target_type' => 'user',
            'target_id'   => $target->id,
            'reason'      => 'harassment',
            'details'     => 'kept sending unwanted messages',
        ], $this->appAuthHeaders($reporter));

        $response->assertStatus(201);
        $report = ChatReport::first();
        $this->assertSame($target->id, $report->reported_user_id);
        $this->assertSame('harassment', $report->reason);
        $this->assertSame('kept sending unwanted messages', $report->details);
    }

    public function test_a_reason_outside_the_fixed_list_is_rejected(): void
    {
        $reporter = User::factory()->create();
        $target   = User::factory()->create();

        $response = $this->postJson(self::URL, [
            'target_type' => 'user',
            'target_id'   => $target->id,
            'reason'      => 'because-i-said-so',
        ], $this->appAuthHeaders($reporter));

        $response->assertStatus(422);
        $this->assertSame(0, ChatReport::count());
    }

    public function test_reporting_yourself_is_refused(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson(self::URL, [
            'target_type' => 'user',
            'target_id'   => $user->id,
            'reason'      => 'other',
        ], $this->appAuthHeaders($user));

        $response->assertStatus(422);
        $this->assertSame(0, ChatReport::count());
    }

    public function test_reporting_the_same_target_twice_is_a_conflict(): void
    {
        $reporter = User::factory()->create();
        $target   = User::factory()->create();

        $headers = $this->appAuthHeaders($reporter);
        $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $target->id, 'reason' => 'spam'], $headers)
            ->assertStatus(201);

        $second = $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $target->id, 'reason' => 'spam'], $this->appAuthHeaders($reporter));

        $second->assertStatus(409);
        $this->assertSame(1, ChatReport::count());
    }

    public function test_reporting_an_unknown_message_is_404(): void
    {
        $reporter = User::factory()->create();

        $response = $this->postJson(self::URL, [
            'target_type' => 'message',
            'target_id'   => 999999999,
            'reason'      => 'spam',
        ], $this->appAuthHeaders($reporter));

        $response->assertStatus(404);
        $this->assertSame(0, ChatReport::count());
    }

    public function test_a_dm_participant_can_report_a_message_in_their_own_conversation(): void
    {
        $reporter = User::factory()->create();
        $other    = User::factory()->create();

        $room = \Modules\Chat\Entities\ChatRoom::create([
            'user_id'  => $reporter->id,
            'user_id2' => $other->id,
            'type'     => 'friends',
        ]);
        $message = ChatMessage::create([
            'chat_room_id' => $room->id,
            'user_id'      => $other->id,
            'message'      => 'x',
            'type'         => 'message',
        ]);

        $response = $this->postJson(self::URL, [
            'target_type' => 'message',
            'target_id'   => $message->id,
            'reason'      => 'harassment',
        ], $this->appAuthHeaders($reporter));

        $response->assertStatus(201);
    }

    public function test_a_non_participant_cannot_report_a_message_in_someone_elses_dm(): void
    {
        $outsider = User::factory()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();

        $room = \Modules\Chat\Entities\ChatRoom::create([
            'user_id'  => $a->id,
            'user_id2' => $b->id,
            'type'     => 'friends',
        ]);
        $message = ChatMessage::create([
            'chat_room_id' => $room->id,
            'user_id'      => $b->id,
            'message'      => 'x',
            'type'         => 'message',
        ]);

        $response = $this->postJson(self::URL, [
            'target_type' => 'message',
            'target_id'   => $message->id,
            'reason'      => 'harassment',
        ], $this->appAuthHeaders($outsider));

        $response->assertStatus(404);
        $this->assertSame(0, ChatReport::count());
    }

    public function test_an_unauthenticated_request_is_rejected(): void
    {
        $response = $this->postJson(self::URL, [
            'target_type' => 'user',
            'target_id'   => 1,
            'reason'      => 'spam',
        ]);

        $response->assertStatus(401);
    }
}
