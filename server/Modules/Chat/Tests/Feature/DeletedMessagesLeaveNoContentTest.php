<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class DeletedMessagesLeaveNoContentTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use \Modules\Chat\Tests\Support\RecordsPusherBatches;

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

    private function send(User $from, User $to, string $text, array $extra = []): array
    {
        Sanctum::actingAs($from);

        return $this->postJson('api/Chat-Message', ['user_id' => $to->id, 'message' => $text] + $extra)->assertOk()->json('message');
    }

    private function everything(User $who, string $verb, string $uri, array $body = []): string
    {
        Sanctum::actingAs($who);
        Cache::flush();

        return $this->json($verb, $uri, $body)->assertOk()->getContent();
    }

    private function deletedForEveryone(): array
    {
        $secret = $this->send($this->a, $this->b, 'SECRET-WORDS');
        DB::table('message_albums')->insert([
            'chat_room_id' => $secret['chat_room_id'], 'chat_message_id' => $secret['id'], 'user_id' => $this->a->id,
            'file' => 'pre-sign/SECRET-FILE.jpg', 'frame' => 'pre-sign/SECRET-FRAME.jpg', 'type' => 'img', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('reacts')->insert([
            'chat_room_id' => $secret['chat_room_id'], 'chat_message_id' => $secret['id'], 'user_id' => $this->b->id,
            'react' => 'SECRET-REACT', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reply = $this->send($this->b, $this->a, 'a reply', ['message_id' => $secret['id']]);
        Sanctum::actingAs($this->a);
        $this->postJson('api/delete-Chat-Message', ['id' => [$secret['id']]])->assertOk();

        return [$secret, $reply];
    }

    public function test_a_message_deleted_for_everyone_shows_no_words_files_reactions_or_reply_text_on_any_route_for_both_sides(): void
    {
        [$secret, $reply] = $this->deletedForEveryone();

        foreach ([$this->a, $this->b] as $viewer) {
            $other = $viewer->is($this->a) ? $this->b : $this->a;
            $payloads = [
                'room list' => $this->everything($viewer, 'GET', 'api/v1/sync/rooms'),
                'sync' => $this->everything($viewer, 'GET', 'api/v1/rooms/' . $secret['chat_room_id'] . '/messages?since_seq=0'),
            ];
            foreach ($payloads as $route => $body) {
                foreach (['SECRET-WORDS', 'SECRET-FILE', 'SECRET-FRAME', 'SECRET-REACT'] as $needle) {
                    $this->assertStringNotContainsString($needle, $body, "{$route} leaked {$needle} to user {$viewer->id}");
                }
            }
        }
    }

    public function test_the_card_of_the_list_skips_a_message_the_viewer_deleted_for_himself(): void
    {
        $this->send($this->a, $this->b, 'FIRST-WORDS');
        $second = $this->send($this->a, $this->b, 'SECOND-WORDS');
        Sanctum::actingAs($this->b);
        $this->postJson('api/delete-Chat-Message-ForMe', ['id' => [$second['id']]])->assertOk();

        $mine = $this->everything($this->b, 'GET', 'api/v1/sync/rooms');
        $theirs = $this->everything($this->a, 'GET', 'api/v1/sync/rooms');

        $this->assertStringNotContainsString('SECOND-WORDS', $mine);
        $this->assertStringContainsString('SECOND-WORDS', $theirs, 'the sender still has his message');
    }

    public function test_a_dead_queue_does_not_turn_the_send_into_a_500(): void
    {
        config(['queue.default' => 'database']);
        $broken = \Mockery::mock(\Illuminate\Contracts\Queue\Queue::class)->shouldIgnoreMissing();
        $broken->shouldReceive('pushOn')->andThrow(new \RuntimeException('queue is down'));
        Queue::shouldReceive('connection')->andReturn($broken);

        $sent = $this->send($this->a, $this->b, 'saved anyway');

        $this->assertSame(1, DB::table('chat_messages')->where('id', $sent['id'])->count());
    }
}
