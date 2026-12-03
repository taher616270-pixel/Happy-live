<?php

namespace Modules\Chat\Tests\Feature\Chat;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Events\SharedToChats;
use Modules\Chat\Http\Services\ChatRoomService;
use Modules\Chat\Support\MessageTypes;
use Tests\TestCase;

/** Friendship is a request and an accept (owner 2026-11-03): the chat reads it only through social.is_friend / social.friends_of. */
class FriendshipIsAcceptedNotFollowedTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use \Modules\Chat\Tests\Support\RegistersAShareCard;

    protected function setUp(): void
    {
        parent::setUp();
        FeatureCalls::flush();
        $this->registerTheShareCard();
    }

    protected function tearDown(): void
    {
        $this->forgetTheShareCard();
        FeatureCalls::flush();
        parent::tearDown();
    }

    private function user(): User
    {
        return User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
    }

    public function test_a_new_conversation_is_friends_only_when_they_are_friends_not_when_one_follows(): void
    {
        $me = $this->user();
        $peer = $this->user();
        FeatureCalls::register('social.is_following', 'profile', fn (int $a, int $b): bool => true);
        FeatureCalls::register('social.is_friend', 'profile', fn (int $a, int $b): bool => false);

        $room = app(ChatRoomService::class)->getOrCreateChatRoom($me, $peer->id);
        $this->assertSame('guest', $room->type);

        $room->delete();
        FeatureCalls::register('social.is_friend', 'profile', fn (int $a, int $b): bool => true);
        $this->assertSame('friends', app(ChatRoomService::class)->getOrCreateChatRoom($me, $peer->id)->type);
    }

    public function test_the_share_count_to_all_friends_is_the_live_friends_count(): void
    {
        Event::fake([SharedToChats::class]);
        $sender = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();
        FeatureCalls::register('social.friends_of', 'profile', fn (int $id) => User::query()->whereIn('id', [$a->id, $b->id, $c->id]));
        $wire = "share_card:KEY:nice\n:77:Card";

        app(ChatRoomService::class)->announceShare(['message' => $wire, 'url' => 'c.png'], 'all', $sender->id, null);
        app(ChatRoomService::class)->announceShare(['message' => $wire, 'url' => 'c.png'], 'not', $sender->id, [$a->id]);

        Event::assertDispatched(SharedToChats::class, fn ($e) => $e->count === 3);
        Event::assertDispatched(SharedToChats::class, fn ($e) => $e->count === 2);
    }

    public function test_reclassify_puts_back_only_the_conversations_of_non_friends_and_writes_only_with_apply(): void
    {
        [$a, $b, $c, $d] = [$this->user(), $this->user(), $this->user(), $this->user()];
        $real = ChatRoom::create(['user_id' => $a->id, 'user_id2' => $b->id, 'type' => 'friends']);
        $old = ChatRoom::create(['user_id' => $c->id, 'user_id2' => $d->id, 'type' => 'friends']);
        $other = ChatRoom::create(['user_id' => $a->id, 'user_id2' => $d->id, 'type' => 'unknown']);
        FeatureCalls::register('social.is_friend', 'profile', fn (int $x, int $y): bool => in_array(min($x, $y).'-'.max($x, $y), [min($a->id, $b->id).'-'.max($a->id, $b->id)], true));

        $this->artisan('chat:reclassify-friends')->assertSuccessful();
        $this->assertSame('friends', $old->fresh()->type);

        $this->artisan('chat:reclassify-friends', ['--apply' => true])->assertSuccessful();
        $this->assertSame('friends', $real->fresh()->type);
        $this->assertSame('guest', $old->fresh()->type);
        $this->assertSame('unknown', $other->fresh()->type);

        $this->artisan('chat:reclassify-friends', ['--apply' => true])->expectsOutputToContain('Changed 0 of 1')->assertSuccessful();
    }

    public function test_reclassify_stops_with_the_reason_when_the_profile_is_not_installed(): void
    {
        [$c, $d] = [$this->user(), $this->user()];
        $old = ChatRoom::create(['user_id' => $c->id, 'user_id2' => $d->id, 'type' => 'friends']);

        $this->artisan('chat:reclassify-friends', ['--apply' => true])->expectsOutputToContain('profile is not installed')->assertFailed();
        $this->assertSame('friends', $old->fresh()->type);
    }
}
