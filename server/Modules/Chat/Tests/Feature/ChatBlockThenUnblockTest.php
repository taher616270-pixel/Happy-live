<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Tests\TestCase;

final class ChatBlockThenUnblockTest extends TestCase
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
        $this->openChatSwitches('chat', 'profile');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        [$this->a, $this->b] = User::factory()->count(2)->create(['is_logout' => 0])->all();
    }

    private function pair(): string
    {
        return min($this->a->id, $this->b->id) . '_' . max($this->a->id, $this->b->id);
    }

    private function admits(User $who): bool
    {
        $rule = Broadcast::driver()->getChannels()->get('chat.dm.{pair}');

        return $rule($who, $this->pair()) !== false;
    }

    private function sendFrom(User $from, User $to): \Illuminate\Testing\TestResponse
    {
        Sanctum::actingAs($from);

        return $this->postJson('api/Chat-Message', ['user_id' => $to->id, 'message' => 'hello ' . uniqid()]);
    }

    private function profileBlocks(): void
    {
        if (! \App\Support\FeatureCalls::has('profile.block_user')) {
            $this->markTestSkipped('the profile is not installed here');
        }
    }

    public function test_the_block_of_the_profile_stops_the_sending_the_publishing_and_both_channels_and_the_unblock_brings_them_back(): void
    {
        $this->profileBlocks();
        $spy = $this->recordPusher();
        require module_path('Chat', 'Routes/channels.php');
        $this->assertTrue($this->admits($this->a));
        $this->assertTrue($this->admits($this->b));

        $this->assertTrue(\App\Support\FeatureCalls::call('profile.block_user', false, $this->a->id, $this->b->id));

        $this->assertFalse($this->admits($this->a), 'the one who blocked');
        $this->assertFalse($this->admits($this->b), 'the one who was blocked');
        $stored = ChatMessage::count();
        $this->sendFrom($this->a, $this->b)->assertStatus(403);
        $this->sendFrom($this->b, $this->a)->assertStatus(403);
        $this->assertSame($stored, ChatMessage::count(), 'a refused send stores nothing');
        $this->assertSame([], $spy->published(), 'and publishes nothing');

        \App\Support\FeatureCalls::call('profile.unblock_user', false, $this->a->id, $this->b->id);

        $signals = array_values(array_filter($spy->published(), fn ($e) => $e['name'] === 'chat-unblocked'));
        $byChannel = [];
        foreach ($signals as $signal) {
            $data = is_string($signal['data']) ? json_decode($signal['data'], true) : $signal['data'];
            $byChannel[$signal['channel']] = (int) $data['peer_id'];
        }
        $this->assertSame([
            'private-user.' . $this->b->id => $this->a->id,
            'private-user.' . $this->a->id => $this->b->id,
        ], $byChannel, 'each side is told, on its own channel, who it can talk to again');

        $this->assertTrue($this->admits($this->a), 'both sides join the encrypted and the presence channel again');
        $this->assertTrue($this->admits($this->b));
        $this->sendFrom($this->b, $this->a)->assertOk();
        $this->assertSame($stored + 1, ChatMessage::count());
        $channels = array_unique(array_column(array_filter($spy->published(), fn ($e) => $e['name'] === 'message'), 'channel'));
        $this->assertContains('private-encrypted-chat.dm.' . $this->pair(), $channels, 'the message reaches the pair channel again');
        $this->assertNotNull(ChatMessage::where('user_id', $this->b->id)->whereNotNull('server_seq')->first(), 'and it is a normal sequenced message the sync serves');
    }

    public function test_the_unblock_signal_is_sent_for_the_event_of_the_profile_and_only_for_it(): void
    {
        $spy = $this->recordPusher();

        event('social.unblocked', [$this->a->id, $this->b->id]);

        $told = array_column(array_filter($spy->published(), fn ($e) => $e['name'] === 'chat-unblocked'), 'channel');
        sort($told);
        $this->assertSame(['private-user.' . $this->a->id, 'private-user.' . $this->b->id], $told);
    }

    public function test_the_chat_keeps_no_block_table_and_no_black_list_route_of_its_own(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('chat_blocks') && \Illuminate\Support\Facades\Schema::hasTable('social_blocks'), 'the chat table is dropped wherever the profile can hold the blocks');
        $this->assertFalse(collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->contains(fn ($r) => str_starts_with($r->uri(), 'api/black_list')));
        $this->assertFileDoesNotExist(module_path('Chat', 'Http/Services/ChatBlockService.php'));
    }

    public function test_a_block_made_by_another_feature_on_the_dm_gate_refuses_the_send_in_both_directions(): void
    {
        $this->sendFrom($this->a, $this->b)->assertOk();

        \App\Support\AccessGates::register('profile', 'dm.open', fn (int $caller, int $other): bool => $other === $this->b->id || $caller === $this->b->id);
        try {
            $this->sendFrom($this->a, $this->b)->assertStatus(403);
            $this->sendFrom($this->b, $this->a)->assertStatus(403);
        } finally {
            \App\Support\AccessGates::flush();
        }

        $this->sendFrom($this->a, $this->b)->assertOk();
    }
}
