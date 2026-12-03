<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature\Chat;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Tests\TestCase;

final class ChatKeepsWorkingWhenPusherRefusesTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use \Modules\Chat\Tests\Support\PusherThatRefuses;

    private User $a;

    private User $b;

    private object $pusher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->giveTheChatItsPusherKeys();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        [$this->a, $this->b] = User::factory()->count(2)->create(['is_logout' => 0])->all();
        $this->pusher = $this->pusherRefuses('Over connection quota');
    }

    private function send(User $from, User $to, string $text)
    {
        Sanctum::actingAs($from);

        return $this->postJson('api/Chat-Message', ['user_id' => $to->id, 'message' => $text]);
    }

    public function test_a_message_is_saved_and_answered_ok_when_the_publish_fails_and_the_sync_serves_it(): void
    {
        $response = $this->send($this->a, $this->b, 'while pusher is over its limit');

        $response->assertOk();
        $this->assertGreaterThan(0, $this->pusher->attempts, 'the publish was tried and refused');
        $row = ChatMessage::where('user_id', $this->a->id)->where('message', 'while pusher is over its limit')->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->server_seq, 'it has its sequence, so the REST sync serves it');

        Sanctum::actingAs($this->b);
        $rooms = $this->getJson('api/v1/sync/rooms')->assertOk()->json();
        $this->assertStringContainsString((string) $row->chat_room_id, json_encode($rooms), 'the receiver sees the room by REST');
        $this->getJson('api/v1/rooms/' . $row->chat_room_id . '/messages?since_seq=0')->assertOk()
            ->assertJsonFragment(['message' => 'while pusher is over its limit']);
    }

    public function test_react_delete_and_read_answer_without_a_500_when_the_publish_fails(): void
    {
        $this->send($this->a, $this->b, 'to react to')->assertOk();
        $message = ChatMessage::where('user_id', $this->a->id)->latest('id')->first();

        Sanctum::actingAs($this->b);
        $this->postJson('api/Chat-Message-React', ['message_id' => $message->id, 'react' => '👍'])->assertStatus(200);
        $this->postJson('api/Chat-room/' . $message->chat_room_id . '/read', ['last_read_seq' => $message->server_seq])->assertStatus(200);

        Sanctum::actingAs($this->a);
        $this->postJson('api/delete-Chat-Message', ['id' => [$message->id]])->assertStatus(200);
    }

    public function test_opening_the_chat_lists_stay_up(): void
    {
        $this->send($this->a, $this->b, 'hello')->assertOk();
        Sanctum::actingAs($this->b);

        $this->getJson('api/v1/sync/rooms')->assertOk();
    }
}
