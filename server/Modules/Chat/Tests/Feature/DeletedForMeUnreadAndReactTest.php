<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Events\ReactMessageEvent;
use Tests\TestCase;

final class DeletedForMeUnreadAndReactTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;

    private User $a;

    private User $b;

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
    }

    private function send(string $text): int
    {
        Sanctum::actingAs($this->a);

        return (int) $this->postJson('api/Chat-Message', ['user_id' => $this->b->id, 'message' => $text])->assertOk()->json('message.id');
    }

    private function bDeletesForHimself(int $id): void
    {
        Sanctum::actingAs($this->b);
        $this->postJson('api/delete-Chat-Message-ForMe', ['id' => [$id]])->assertOk();
    }

    public function test_the_messages_sync_leaves_out_what_the_receiver_deleted_for_himself(): void
    {
        $kept = $this->send('KEPT-WORDS');
        $gone = $this->send('GONE-WORDS');
        $this->bDeletesForHimself($gone);
        \Illuminate\Support\Facades\DB::table('chat_rooms')->update(['type' => 'friends']);

        $room = (int) \Illuminate\Support\Facades\DB::table('chat_rooms')->where('user_id', $this->a->id)->where('user_id2', $this->b->id)->value('id');
        Sanctum::actingAs($this->b);
        $mine = $this->getJson('api/v1/rooms/' . $room . '/messages?since_seq=0')->assertOk()->getContent();
        Sanctum::actingAs($this->a);
        $theirs = $this->getJson('api/v1/rooms/' . $room . '/messages?since_seq=0')->assertOk()->getContent();

        $this->assertStringContainsString('KEPT-WORDS', $mine);
        $this->assertStringNotContainsString('GONE-WORDS', $mine);
        $this->assertStringContainsString('GONE-WORDS', $theirs, 'the sender still has his message');
    }

    public function test_a_react_on_a_message_the_reactor_deleted_for_himself_blanks_his_answer_but_the_other_side_still_reads_it(): void
    {
        $id = $this->send('REACT-WORDS');
        $this->bDeletesForHimself($id);
        $pushed = [];
        Event::listen(ReactMessageEvent::class, function (ReactMessageEvent $event) use (&$pushed) {
            $pushed[] = json_encode($event->message);
        });

        Sanctum::actingAs($this->b);
        $answer = $this->postJson('api/Chat-Message-React', ['message_id' => $id, 'react' => 'like'])->assertOk()->getContent();

        $this->assertStringNotContainsString('REACT-WORDS', $answer, 'the reactor deleted it: his own answer carries no words');
        $this->assertCount(1, $pushed);
        $this->assertStringContainsString('REACT-WORDS', $pushed[0], 'the payload for the other side is not blanked by the reactor delete');
    }
}
