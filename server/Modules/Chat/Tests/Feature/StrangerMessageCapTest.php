<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\Config;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The cap on messages to someone who is not a friend (owner 2026-11-02): the administrator sets it (1, 10, any number, or no limit),
 * the other side answering does not lift it, friendship (read from the profile through `social.is_friend`) does, and without the profile nobody is a friend.
 */
final class StrangerMessageCapTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;

    protected function setUp(): void
    {
        parent::setUp();
        $this->giveTheChatItsPusherKeys();
        Queue::fake();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        FeatureCalls::flush();
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        Cache::forget('max_message');
        Cache::forget('max_message_unlimited');
        parent::tearDown();
    }

    private function setCap(int $max, bool $unlimited = false): void
    {
        Config::updateOrCreate(['name' => 'max_message'], ['value' => (string) $max]);
        Config::updateOrCreate(['name' => 'max_message_unlimited'], ['value' => $unlimited ? '1' : '0']);
        Cache::forget('max_message');
        Cache::forget('max_message_unlimited');
    }

    /** @return array{0: \App\Models\User, 1: \App\Models\User, 2: ChatRoom} */
    private function strangers(int $alreadySent): array
    {
        $sender = $this->appUser();
        $peer = $this->appUser();
        $room = ChatRoom::query()->create(['user_id' => $sender->id, 'user_id2' => $peer->id, 'type' => 'guest']);
        for ($i = 0; $i < $alreadySent; $i++) {
            ChatMessage::query()->create(['chat_room_id' => $room->id, 'user_id' => $sender->id, 'message' => "m$i", 'type' => 'text', 'status' => 'sended']);
        }

        return [$sender, $peer, $room];
    }

    private function send(\App\Models\User $from, \App\Models\User $to, string $text)
    {
        Sanctum::actingAs($from);

        return $this->postJson('/api/Chat-Message', ['user_id' => $to->id, 'message' => $text]);
    }

    public function test_the_app_is_told_the_cap_the_administrator_set_so_it_stops_a_stranger_at_the_same_number(): void
    {
        $this->setCap(5);
        Sanctum::actingAs($this->appUser());

        $data = $this->getJson('/api/config/settings')->assertOk()->json('data');
        $this->assertSame(5, $data['limit_chat_message']);
        $this->assertFalse($data['limit_chat_message_unlimited']);

        $this->setCap(2, true);
        $data = $this->getJson('/api/config/settings')->assertOk()->json('data');
        $this->assertSame(2, $data['limit_chat_message']);
        $this->assertTrue($data['limit_chat_message_unlimited']);
    }

    public function test_the_cap_holds_after_the_other_side_answers(): void
    {
        $this->setCap(1);
        [$sender, $peer, $room] = $this->strangers(1);
        ChatMessage::query()->create(['chat_room_id' => $room->id, 'user_id' => $peer->id, 'message' => 'reply', 'type' => 'text', 'status' => 'sended']);

        $this->send($sender, $peer, 'again')->assertStatus(429)->assertJsonPath('code', 'friendship_required');
    }

    public function test_friendship_read_from_the_profile_lifts_the_cap(): void
    {
        $this->setCap(1);
        [$sender, $peer] = $this->strangers(1);
        FeatureCalls::register('social.is_friend', 'profile', fn (int $a, int $b): bool => true);

        $this->send($sender, $peer, 'now friends')->assertSuccessful();
    }

    public function test_without_the_profile_nobody_is_a_friend_and_the_cap_stays(): void
    {
        $this->setCap(1);
        [$sender, $peer] = $this->strangers(1);

        $this->send($sender, $peer, 'x')->assertStatus(429);
    }

    public function test_no_limit_lets_every_message_through(): void
    {
        $this->setCap(1, unlimited: true);
        [$sender, $peer] = $this->strangers(25);

        $this->send($sender, $peer, 'free')->assertSuccessful();
    }

    public function test_the_number_is_the_administrators_one_and_ten(): void
    {
        $this->setCap(10);
        [$sender, $peer] = $this->strangers(9);
        $this->send($sender, $peer, 'tenth')->assertSuccessful();
        $this->send($sender, $peer, 'eleventh')->assertStatus(429);

        $this->setCap(1);
        [$a, $b] = $this->strangers(0);
        $this->send($a, $b, 'first')->assertSuccessful();
        $this->send($a, $b, 'second')->assertStatus(429);
    }

    public function test_zero_means_a_non_friend_cannot_start_a_chat(): void
    {
        $this->setCap(0);
        [$sender, $peer] = $this->strangers(0);

        $this->send($sender, $peer, 'hi')->assertStatus(429);
    }

    public function test_follow_without_accept_stays_capped_accept_opens_and_unfriend_closes_again(): void
    {
        $this->setCap(1);
        [$sender, $peer, $room] = $this->strangers(1);
        $friends = false;
        FeatureCalls::register('social.is_friend', 'profile', function (int $a, int $b) use (&$friends): bool {
            return $friends;
        });

        event('social.followed', [$sender->id, $peer->id]);
        event('social.followed', [$peer->id, $sender->id]);
        $this->assertSame('guest', $room->fresh()->type);
        $this->send($sender, $peer, 'mutual follow only')->assertStatus(429);

        $friends = true;
        event('social.friended', [$peer->id, $sender->id]);
        $this->assertSame('friends', $room->fresh()->type);
        $this->send($sender, $peer, 'accepted')->assertSuccessful();

        $friends = false;
        event('social.unfriended', [$sender->id, $peer->id]);
        $this->assertSame('guest', $room->fresh()->type);
        $this->send($sender, $peer, 'after unfriend')->assertStatus(429);
    }
}
