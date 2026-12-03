<?php

namespace Modules\Chat\Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatReport;
use Modules\Chat\Entities\ChatReportMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\ChatRoomMember;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

/** "Report" from inside a conversation (like WhatsApp): no reason, the server copies the last 5 messages, the other side learns nothing. */
class ChatReportFromConversationTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;

    private const URL = '/api/chat/report';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
    }

    private function as(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer ' . $user->createToken('qa-chat-report-room')->plainTextToken];
    }

    private function room(User $a, User $b): ChatRoom
    {
        return ChatRoom::create(['user_id' => $a->id, 'user_id2' => $b->id, 'type' => 'friends']);
    }

    private function say(ChatRoom $room, User $from, string $text, array $extra = []): ChatMessage
    {
        return ChatMessage::create(array_merge(['chat_room_id' => $room->id, 'user_id' => $from->id, 'message' => $text, 'type' => 'message'], $extra));
    }

    public function test_a_report_without_a_reason_copies_the_last_five_messages_the_reporter_can_see(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        $room = $this->room($me, $other);
        foreach (range(1, 6) as $i) {
            $this->say($room, $i % 2 ? $other : $me, "m{$i}");
        }
        $this->say($room, $other, 'gone for everyone', ['user_1_deleted' => now(), 'user_2_deleted' => now()]);
        $this->say($room, $other, 'hidden by me', ['user_2_deleted' => now()]);
        $last = $this->say($room, $other, 'm9');

        $this->postJson(self::URL, [
            'target_type' => 'user', 'target_id' => $other->id, 'chat_room_id' => $room->id,
            'messages' => [['body' => 'text the app invented']],
        ], $this->as($me))->assertStatus(201);

        $report = ChatReport::query()->latest('id')->first();
        $this->assertNull($report->reason);
        $this->assertSame($room->id, $report->chat_room_id);
        $this->assertSame(['m5', 'm6', 'm9'], array_slice($report->messages->pluck('body')->all(), 2));
        $this->assertCount(5, $report->messages);
        $this->assertSame(['m3', 'm4', 'm5', 'm6', 'm9'], $report->messages->pluck('body')->all(), 'the five newest the reporter can see, oldest first');
        $this->assertSame($last->id, (int) $report->messages->last()->chat_message_id);
        $this->assertNotContains('text the app invented', $report->messages->pluck('body')->all(), 'the text is never taken from the request');
    }

    public function test_five_visible_messages_are_copied_even_when_the_newest_twenty_are_hidden_from_the_reporter(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        $room = $this->room($me, $other);
        foreach (range(1, 6) as $i) {
            $this->say($room, $other, "old{$i}");
        }
        foreach (range(1, 20) as $i) {
            $this->say($room, $other, "hidden{$i}", ['user_2_deleted' => now()]);
        }

        $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $other->id, 'chat_room_id' => $room->id], $this->as($me))->assertStatus(201);

        $this->assertSame(['old2', 'old3', 'old4', 'old5', 'old6'], ChatReport::query()->latest('id')->first()->messages->pluck('body')->all());
    }

    public function test_the_copy_stays_when_the_messages_are_deleted_later(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        $room = $this->room($me, $other);
        $this->say($room, $other, 'evidence');

        $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $other->id, 'chat_room_id' => $room->id], $this->as($me))->assertStatus(201);
        ChatMessage::query()->where('chat_room_id', $room->id)->delete();
        $room->delete();

        $this->assertSame(['evidence'], ChatReportMessage::query()->pluck('body')->all());
    }

    public function test_what_the_reporter_cleared_is_not_copied(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        $room = $this->room($me, $other);
        $this->say($room, $other, 'before', ['server_seq' => 1]);
        $this->say($room, $other, 'after', ['server_seq' => 2]);
        ChatRoomMember::create(['chat_room_id' => $room->id, 'user_id' => $me->id, 'role' => 'member', 'status' => 'active', 'joined_at' => now(), 'cleared_seq' => 1]);

        $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $other->id, 'chat_room_id' => $room->id], $this->as($me))->assertStatus(201);

        $this->assertSame(['after'], ChatReportMessage::query()->pluck('body')->all());
    }

    public function test_someone_who_is_not_in_the_conversation_cannot_report_from_it(): void
    {
        [$a, $b, $outsider] = User::factory()->count(3)->create()->all();
        $room = $this->room($a, $b);
        $this->say($room, $b, 'private');

        $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $b->id, 'chat_room_id' => $room->id], $this->as($outsider))->assertStatus(404);

        $this->assertSame(0, ChatReport::count());
        $this->assertSame(0, ChatReportMessage::count());
    }

    public function test_the_reported_person_must_be_in_the_conversation(): void
    {
        [$me, $other, $stranger] = User::factory()->count(3)->create()->all();
        $room = $this->room($me, $other);

        $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $stranger->id, 'chat_room_id' => $room->id], $this->as($me))->assertStatus(422);

        $this->assertSame(0, ChatReport::count());
    }

    public function test_a_room_cannot_be_attached_to_a_report_of_a_group(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        $room = $this->room($me, $other);

        $this->postJson(self::URL, ['target_type' => 'group', 'target_id' => 1, 'chat_room_id' => $room->id], $this->as($me))->assertStatus(422);
    }

    public function test_without_a_conversation_the_reason_is_still_required(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();

        $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $other->id], $this->as($me))->assertStatus(422);
        $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $other->id, 'reason' => 'nope'], $this->as($me))->assertStatus(422);
        $this->assertSame(0, ChatReport::count());
    }

    public function test_the_reported_person_gets_no_signal(): void
    {
        Notification::fake();
        \Illuminate\Support\Facades\Queue::fake();
        [$me, $other] = User::factory()->count(2)->create()->all();
        $room = $this->room($me, $other);
        $this->say($room, $other, 'hi');

        $response = $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $other->id, 'chat_room_id' => $room->id], $this->as($me));

        $response->assertStatus(201);
        $this->assertNull($response->json('data'), 'the answer carries nothing about the report');
        Notification::assertNothingSent();
        $own = [\App\Jobs\TrackUserIpJob::class, \App\Jobs\UpdateUserLastSeenJob::class];
        $this->assertSame([], array_values(array_diff(array_keys(\Illuminate\Support\Facades\Queue::pushedJobs()), $own)), 'no job beyond the reporter own request bookkeeping');

        $this->assertStringNotContainsString('report', strtolower((string) $this->getJson('/api/v1/sync/rooms', $this->as($other))->getContent()), 'and nothing in the sync');
    }

    public function test_a_member_who_left_or_was_banned_gets_404_and_nothing_is_copied(): void
    {
        foreach (['left', 'banned'] as $status) {
            [$a, $b, $c] = User::factory()->count(3)->create()->all();
            $room = ChatRoom::create(['user_id' => $a->id, 'user_id2' => $b->id, 'type' => 'friends']);
            $room->update(['user_id2' => null, 'type' => 'group']);
            ChatRoomMember::create(['chat_room_id' => $room->id, 'user_id' => $c->id, 'role' => 'member', 'status' => $status, 'joined_at' => now()]);
            $this->say($room, $a, 'after-' . $status);

            $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $a->id, 'chat_room_id' => $room->id], $this->as($c))->assertStatus(404);
            $this->assertSame(0, ChatReportMessage::query()->where('body', 'after-' . $status)->count());
        }
    }

    public function test_a_room_whose_messages_are_all_deleted_for_me_ends_with_no_copies(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        $room = $this->room($me, $other);
        foreach (range(1, 40) as $i) {
            $this->say($room, $other, "x{$i}", ['user_1_deleted' => now(), 'user_2_deleted' => now()]);
        }

        $this->postJson(self::URL, ['target_type' => 'user', 'target_id' => $other->id, 'chat_room_id' => $room->id], $this->as($me))->assertStatus(201);

        $this->assertSame(0, ChatReport::query()->latest('id')->first()->messages()->count());
    }
}
