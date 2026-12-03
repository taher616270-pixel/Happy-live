<?php

namespace Modules\Chat\Tests\Feature\Chat;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Http\Services\MessageService;
use Modules\Chat\Tests\Support\CapturesThePhoneAlert;
use Tests\TestCase;

/**
 * The alert of a private message as Firebase is given it, from the send of the message to the `data` the phone reads on a tap.
 * The app opens the conversation by this shape (`test/features/chats/push_wire_fixtures.dart` in the app is a copy of it): a change
 * here is a change there.
 */
final class ChatPushWireTest extends TestCase
{
    use CapturesThePhoneAlert;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alertsThroughFirebase('Chat', 'chat');
    }

    /** @return array{0: array<string,string>, 1: User} the one message given to Firebase and the sender */
    private function alertOf(string $kind): array
    {
        $from = User::factory()->create(['lan' => 'en', 'name' => 'Sama', 'notification_id' => 'tok-from-' . uniqid(), 'is_logout' => 0]);
        $to = User::factory()->create(['lan' => 'en', 'notification_id' => 'tok-to-' . uniqid(), 'is_logout' => 0]);
        $message = new ChatMessage(['chat_room_id' => 5, 'message' => 'hello', 'type' => $kind]);
        $message->user_id = $from->id;
        $message->setRelation('user', $from);

        $before = count($this->dataGivenToFirebase());
        app(MessageService::class)->sendNotification($to, $message);

        $given = array_slice($this->dataGivenToFirebase(), $before);
        $this->assertCount(1, $given, 'one person, one message to Firebase');

        return [$given[0], $from];
    }

    public function test_the_alert_of_every_kind_of_message_names_the_private_chat_not_the_kind(): void
    {
        foreach (['text', 'image', 'video', 'audio', 'file'] as $kind) {
            [$data] = $this->alertOf($kind);

            $this->assertSame('"chat-message"', $data['message-type'], "a {$kind} message");
        }
    }

    public function test_the_alert_carries_the_room_and_the_sender_the_chat_is_opened_with(): void
    {
        [$data, $from] = $this->alertOf('text');

        $sent = json_decode($data['data'], true);
        $this->assertArrayHasKey('image', $sent, 'the alert carries the sender picture');
        unset($sent['image']);
        $this->assertEquals(
            ['chat_room_id' => '5', 'tag' => 'chat_user_' . $from->id, 'notification_type' => 'chat.message'],
            $sent,
            'one token goes out with its data as a JSON string',
        );
        $sender = json_decode($data['user'], true);
        $this->assertSame($from->id, $sender['user_id']);
        $this->assertSame('Sama', $sender['name']);
        $this->assertArrayHasKey('image', $sender);
    }
}
