<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Tests\TestCase;

/** The thirty edits of a minute are counted for the edits alone: the link preview of the composer and the edits do not use each other up. */
final class ChatEditLimitTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;

    private User $a;

    private ChatMessage $message;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches('chat');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        [$this->a, $b] = User::factory()->count(2)->create(['is_logout' => 0])->all();
        $room = ChatRoom::create(['user_id' => $this->a->id, 'user_id2' => $b->id, 'type' => 'friends']);
        $this->message = ChatMessage::create([
            'chat_room_id' => $room->id, 'user_id' => $this->a->id, 'message' => 'first words', 'type' => 'message', 'kind' => 'user',
            'status' => 'sended', 'server_seq' => 1,
        ]);
        $room->update(['last_seq' => 1, 'last_message_id' => $this->message->id, 'last_message_at' => now()]);
        Sanctum::actingAs($this->a);
    }

    private function edit(): \Illuminate\Testing\TestResponse
    {
        return $this->putJson('api/Chat-Message/' . $this->message->id, ['message_id' => $this->message->id, 'message' => 'new words']);
    }

    private function preview(): \Illuminate\Testing\TestResponse
    {
        return $this->getJson('api/chat/link-preview?url=' . urlencode('not a link'));
    }

    public function test_thirty_previews_of_a_link_do_not_use_up_the_edits(): void
    {
        foreach (range(1, 30) as $i) {
            $this->preview()->assertOk();
        }
        $this->preview()->assertStatus(429);

        $this->edit()->assertOk();
    }

    public function test_thirty_edits_do_not_use_up_the_previews_and_the_thirty_first_edit_is_refused(): void
    {
        foreach (range(1, 30) as $i) {
            $this->edit()->assertOk();
        }
        $this->edit()->assertStatus(429);

        $this->preview()->assertOk();
        $this->assertSame('new words', DB::table('chat_messages')->where('id', $this->message->id)->value('message'));
    }
}
