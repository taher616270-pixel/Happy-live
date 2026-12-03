<?php

namespace Modules\Chat\Tests\Send;

use App\Models\User;
use App\Support\Identity\UserNumber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Http\Resources\ChatMessageResource;
use Modules\Chat\Http\Resources\ChatRoomResource;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

final class ChatNamelessPeerTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;

    private User $me;

    private User $nameless;

    private ChatRoom $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
        $this->me = User::factory()->create(['name' => 'Dina A']);
        $this->nameless = User::factory()->create(['name' => '']);
        $this->room = ChatRoom::forceCreate(['user_id' => $this->me->id, 'user_id2' => $this->nameless->id, 'type' => 'friends', 'last_seq' => 0]);
    }

    private function requestAsMe(): Request
    {
        $request = Request::create('/');
        $request->setUserResolver(fn () => $this->me);

        return $request;
    }

    private function expectedName(): string
    {
        return 'user #' . UserNumber::of($this->nameless);
    }

    public function test_the_room_card_names_a_peer_without_a_name_by_the_fallback(): void
    {
        $card = (new ChatRoomResource($this->room))->toArray($this->requestAsMe());

        $this->assertSame($this->expectedName(), $card['name']);
        $this->assertNotSame('', $card['name']);
    }

    public function test_the_card_and_the_sender_of_a_message_carry_the_same_text_in_every_language(): void
    {
        $message = ChatMessage::forceCreate(['chat_room_id' => $this->room->id, 'user_id' => $this->nameless->id, 'type' => 'text', 'message' => 'hi', 'status' => 'send']);
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $card = (new ChatRoomResource($this->room))->toArray($this->requestAsMe())['name'];
            $sender = (new ChatMessageResource($message->load('user')))->toArray($this->requestAsMe())['user']['name'];
            $this->assertSame($card, $sender, $locale);
            $this->assertSame($this->expectedName(), $card, $locale);
        }
    }

    public function test_the_room_card_keeps_a_name_that_was_set(): void
    {
        $this->nameless->forceFill(['name' => 'Real Name'])->save();

        $this->assertSame('Real Name', (new ChatRoomResource($this->room))->toArray($this->requestAsMe())['name']);
    }

    public function test_the_sender_of_a_message_without_a_name_is_named_by_the_fallback(): void
    {
        $message = ChatMessage::forceCreate(['chat_room_id' => $this->room->id, 'user_id' => $this->nameless->id, 'type' => 'text', 'message' => 'hi', 'status' => 'send']);

        $shape = (new ChatMessageResource($message->load('user')))->toArray($this->requestAsMe());

        $this->assertSame($this->expectedName(), $shape['user']['name']);
    }

    public function test_a_message_whose_sender_was_deleted_carries_no_name_and_does_not_break(): void
    {
        $message = ChatMessage::forceCreate(['chat_room_id' => $this->room->id, 'user_id' => $this->nameless->id, 'type' => 'text', 'message' => 'hi', 'status' => 'send']);
        $this->nameless->delete();

        $shape = (new ChatMessageResource($message->load('user')))->toArray($this->requestAsMe());

        $this->assertNull($shape['user']['name']);
    }
}
