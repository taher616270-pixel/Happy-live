<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature\Chat;

use App\Models\User;
use App\Support\RealtimeWatchlist;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Support\ChatPrivacy;
use Modules\Chat\Tests\Support\RecordsPusherBatches;
use Tests\TestCase;

/**
 * The two privileges the chat gives a VIP level (hide that I am online, hide that I read). A is the one who wears the privilege, B writes to him.
 * The privilege is answered by payload key, as the VIP does; here a test owner answers the key for the users in $holders.
 */
final class ChatVipPrivilegesTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use RecordsPusherBatches;

    /** @var list<int> */
    private array $holdsHideRead = [];

    /** @var list<int> */
    private array $holdsHideLastSeen = [];

    private User $a;

    private User $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches('chat', 'vip');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        [$this->a, $this->b] = User::factory()->count(2)->create(['is_logout' => 0, 'status' => 1])->all();
        FeatureCalls::register('vip.privilege_has', 'vip', function ($user, $kind): bool {
            $id = $user instanceof User ? (int) $user->id : (int) $user;
            $this->asked[] = [$id, (int) $kind];

            return match ((int) $kind) {
                ChatPrivacy::KIND_HIDE_READ => in_array($id, $this->holdsHideRead, true),
                ChatPrivacy::KIND_HIDE_LAST_SEEN => in_array($id, $this->holdsHideLastSeen, true),
                default => false,
            };
        });
    }

    /** @var list<array{int,int}> */
    private array $asked = [];

    private function send(User $from, User $to, string $text)
    {
        Sanctum::actingAs($from);

        return $this->postJson('api/Chat-Message', ['user_id' => $to->id, 'message' => $text]);
    }

    private function read(User $reader, int $roomId, int $upTo)
    {
        Sanctum::actingAs($reader);

        return $this->postJson('api/Chat-room/' . $roomId . '/read', ['last_read_seq' => $upTo])->assertOk();
    }

    /** what the author B is shown for his message, through the sync he pulls */
    private function statusSeenByAuthor(User $author, ChatMessage $message): string
    {
        Sanctum::actingAs($author);
        $rows = $this->getJson('api/v1/rooms/' . $message->chat_room_id . '/messages?since_seq=0')->assertOk()->json();
        $found = collect(json_decode(json_encode($rows), true)['data']['messages'] ?? $rows['messages'] ?? $rows['data'] ?? [])
            ->firstWhere('id', $message->id);
        $this->assertNotNull($found, 'the message is in the author\'s sync: ' . json_encode($rows));

        return (string) $found['status'];
    }

    private function unreadFor(User $reader, int $roomId): int
    {
        return ChatMessage::where('chat_room_id', $roomId)->where('user_id', '!=', $reader->id)->where('status', '!=', 'seen')->count();
    }

    private function statusUpdates(): array
    {
        return array_values(array_filter($this->pusherSpy->published(), fn (array $e): bool => ($e['name'] ?? null) === 'status_update'));
    }

    public function test_a_reader_who_hides_reading_clears_his_unread_but_the_author_keeps_two_grey_ticks_and_hears_nothing(): void
    {
        $this->recordPusher();
        $this->holdsHideRead = [$this->a->id];
        $this->send($this->b, $this->a, 'did you read this')->assertOk();
        $message = ChatMessage::where('user_id', $this->b->id)->latest('id')->first();
        $this->assertSame(1, $this->unreadFor($this->a, $message->chat_room_id));

        $this->read($this->a, $message->chat_room_id, (int) $message->server_seq);

        $this->assertSame(0, $this->unreadFor($this->a, $message->chat_room_id), 'his own unread count goes to zero');
        $this->assertSame(1, (int) $message->fresh()->read_hidden);
        $this->assertSame([], $this->statusUpdates(), 'no status_update goes to the author');
        $this->assertSame('received', $this->statusSeenByAuthor($this->b, $message));
    }

    public function test_control_without_the_privilege_the_author_sees_seen_and_is_told(): void
    {
        $this->recordPusher();
        $this->send($this->b, $this->a, 'did you read this')->assertOk();
        $message = ChatMessage::where('user_id', $this->b->id)->latest('id')->first();

        $this->read($this->a, $message->chat_room_id, (int) $message->server_seq);

        $this->assertSame(0, (int) $message->fresh()->read_hidden);
        $this->assertCount(1, $this->statusUpdates());
        $this->assertSame('seen', $this->statusSeenByAuthor($this->b, $message));
    }

    public function test_a_message_that_arrives_while_the_hider_has_the_conversation_open_is_not_shown_as_read(): void
    {
        $this->holdsHideRead = [$this->a->id];
        $room = ChatRoom::betweenOrCreate($this->b->id, $this->a->id);
        User::whereKey($this->a->id)->update(['online' => 1, 'current_room_chat' => $room->id]);

        $response = $this->send($this->b, $this->a, 'while you look at the screen')->assertOk();
        $message = ChatMessage::where('user_id', $this->b->id)->latest('id')->first();

        $this->assertSame('seen', $message->status, 'it is read for him (no unread count)');
        $this->assertSame(1, (int) $message->read_hidden);
        $this->assertSame('received', $response->json('message.status'), 'the answer the author gets shows two grey ticks');
        $this->assertSame('received', $this->statusSeenByAuthor($this->b, $message));
    }

    public function test_when_the_privilege_ends_new_reads_show_and_the_old_ones_stay_hidden(): void
    {
        $this->recordPusher();
        $this->holdsHideRead = [$this->a->id];
        $this->send($this->b, $this->a, 'first, read while it lasted')->assertOk();
        $first = ChatMessage::where('user_id', $this->b->id)->latest('id')->first();
        $this->read($this->a, $first->chat_room_id, (int) $first->server_seq);

        $this->holdsHideRead = [];
        $this->send($this->b, $this->a, 'second, read after it ended')->assertOk();
        $second = ChatMessage::where('user_id', $this->b->id)->latest('id')->first();
        $this->read($this->a, $second->chat_room_id, (int) $second->server_seq);

        $this->assertSame('received', $this->statusSeenByAuthor($this->b, $first->fresh()), 'the old one stays as it was');
        $this->assertSame('seen', $this->statusSeenByAuthor($this->b, $second->fresh()), 'the new one shows');
        $this->assertCount(1, $this->statusUpdates(), 'only the new read is told');
        $data = $this->statusUpdates()[0]['data'];
        $data = is_string($data) ? json_decode($data, true) : $data;
        $this->assertSame((int) $second->server_seq, (int) $data['from_seq'], 'the author app marks read from the new message up, not the old hidden one');
        $this->assertSame((int) $second->server_seq, (int) $data['up_to_seq']);
    }

    public function test_the_hider_sees_the_real_status_of_his_own_messages_to_others_unchanged(): void
    {
        $this->holdsHideRead = [$this->a->id];
        $this->send($this->a, $this->b, 'from the hider')->assertOk();
        $mine = ChatMessage::where('user_id', $this->a->id)->latest('id')->first();
        $this->read($this->b, $mine->chat_room_id, (int) $mine->server_seq);

        $this->assertSame('seen', $this->statusSeenByAuthor($this->a, $mine->fresh()), 'hiding is for what he reads, not for who reads him');
    }

    /** the broadcast driver Laravel authorizes channels on, with the chat's channel rules loaded (the way ChatChannelMembershipTest does it) */
    private function useRealPusherAuth(): void
    {
        config(['broadcasting.default' => 'pusher']);
        app(\Illuminate\Broadcasting\BroadcastManager::class)->purge('pusher');
        require module_path('Chat', 'Routes/channels.php');
    }

    private function postAuth(User $as, string $channel)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $as->createToken('api_token')->plainTextToken)
            ->postJson('/api/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => $channel]);
    }

    public function test_the_hider_does_not_join_the_presence_channel_but_keeps_his_message_channel(): void
    {
        $this->useRealPusherAuth();
        $this->holdsHideLastSeen = [$this->a->id];
        $pair = min($this->a->id, $this->b->id) . '_' . max($this->a->id, $this->b->id);

        $this->postAuth($this->a, 'presence-chat.dm.' . $pair)->assertForbidden();
        $this->postAuth($this->a, 'private-chat.dm.' . $pair)->assertOk();

        $this->holdsHideLastSeen = [];
        $this->postAuth($this->a, 'presence-chat.dm.' . $pair)->assertOk();
    }

    public function test_the_hider_listens_to_the_typing_channel_and_a_third_person_does_not(): void
    {
        $this->useRealPusherAuth();
        $this->holdsHideLastSeen = [$this->a->id];
        $pair = min($this->a->id, $this->b->id) . '_' . max($this->a->id, $this->b->id);
        $third = User::factory()->create();

        $this->postAuth($this->a, 'private-chat.typing.' . $pair)->assertOk();
        $this->postAuth($this->b, 'private-chat.typing.' . $pair)->assertOk();
        $this->postAuth($third, 'private-chat.typing.' . $pair)->assertForbidden();
    }

    public function test_the_hider_shows_no_last_seen_time_and_the_other_does(): void
    {
        $this->holdsHideLastSeen = [$this->a->id];

        $this->assertNull(\App\Support\UserExtensions::decorated($this->a, 'online_time', 1700000000));
        $this->assertSame(1700000000, \App\Support\UserExtensions::decorated($this->b, 'online_time', 1700000000));
    }

    public function test_the_other_side_still_joins_the_presence_channel_of_a_hider(): void
    {
        $this->useRealPusherAuth();
        $this->holdsHideLastSeen = [$this->a->id];
        $pair = min($this->a->id, $this->b->id) . '_' . max($this->a->id, $this->b->id);

        $this->postAuth($this->b, 'presence-chat.dm.' . $pair)->assertOk()->assertJsonStructure(['auth', 'channel_data']);
    }

    public function test_the_watchlist_of_the_other_side_leaves_out_the_hider(): void
    {
        $other = User::factory()->create(['is_logout' => 0]);
        foreach ([$this->a, $other] as $peer) {
            DB::table('chat_rooms')->insert(['user_id' => $this->b->id, 'user_id2' => $peer->id, 'type' => 'friends', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->assertEqualsCanonicalizing([(string) $this->a->id, (string) $other->id], RealtimeWatchlist::idsFor($this->b));

        $this->holdsHideLastSeen = [$this->a->id];

        $this->assertSame([(string) $other->id], RealtimeWatchlist::idsFor($this->b), 'Pusher never tells B that A came online');
    }

    public function test_the_status_the_header_asks_for_says_offline_for_the_hider(): void
    {
        User::whereKey($this->a->id)->update(['online' => 1, 'last_seen_at' => now()]);
        Sanctum::actingAs($this->b);
        $this->getJson('api/user-status/' . $this->a->id)->assertOk()->assertJson(['online' => 1]);

        $this->holdsHideLastSeen = [$this->a->id];

        $this->getJson('api/user-status/' . $this->a->id)->assertOk()->assertJson(['online' => 0, 'last_seen_at' => null]);
    }

    public function test_without_a_feature_answering_the_keys_nobody_is_hidden(): void
    {
        FeatureCalls::flush();
        $this->send($this->b, $this->a, 'plain chat')->assertOk();
        $message = ChatMessage::where('user_id', $this->b->id)->latest('id')->first();
        $this->read($this->a, $message->chat_room_id, (int) $message->server_seq);

        $this->assertFalse(ChatPrivacy::hidesRead($this->a));
        $this->assertFalse(ChatPrivacy::hidesLastSeen($this->a));
        $this->assertSame(0, (int) $message->fresh()->read_hidden);
        $this->assertSame('seen', $this->statusSeenByAuthor($this->b, $message));
        $this->assertSame(['10'], ChatPrivacy::visibleToWatchlist(['10']));
    }

    public function test_both_privileges_are_registered_as_switch_kinds_from_the_chat(): void
    {
        $this->assertNotNull(\App\Admin\Support\PanelSlots::get('vip.privileges', '20'));
        $this->assertSame('switch', \App\Admin\Support\PanelSlots::get('vip.privileges', '20')['mode']);
        $this->assertTrue(\App\Admin\Support\PanelSlots::get('vip.privileges', '20')['user_switch']);
        $this->assertTrue(\App\Admin\Support\PanelSlots::get('vip.privileges', '29')['user_switch']);
        $this->assertSame('switch', \App\Admin\Support\PanelSlots::get('vip.privileges', '29')['mode']);
        $this->assertArrayNotHasKey('payload', \App\Admin\Support\PanelSlots::get('vip.privileges', '29'), 'a payload key would bypass the user switch');
        $this->assertArrayNotHasKey('payload', \App\Admin\Support\PanelSlots::get('vip.privileges', '20'));
        $this->assertArrayNotHasKey('switch', \App\Admin\Support\PanelSlots::get('vip.privileges', '20'));
    }

    public function test_hide_read_asks_the_vip_for_kind_29_of_the_reader(): void
    {
        $this->holdsHideRead = [$this->a->id];
        $this->send($this->b, $this->a, 'x')->assertOk();
        $message = ChatMessage::where('user_id', $this->b->id)->latest('id')->first();
        $this->asked = [];
        $this->read($this->a, $message->chat_room_id, (int) $message->server_seq);

        $this->assertContains([(int) $this->a->id, 29], $this->asked);
    }

    public function test_the_vip_answer_false_for_a_closed_switch_shows_the_read_and_true_hides_it(): void
    {
        $this->holdsHideRead = [];
        $this->send($this->b, $this->a, 'closed switch')->assertOk();
        $closed = ChatMessage::where('user_id', $this->b->id)->latest('id')->first();
        $this->read($this->a, $closed->chat_room_id, (int) $closed->server_seq);
        $this->assertSame('seen', $this->statusSeenByAuthor($this->b, $closed->fresh()));

        $this->holdsHideRead = [$this->a->id];
        $this->send($this->b, $this->a, 'open switch')->assertOk();
        $open = ChatMessage::where('user_id', $this->b->id)->latest('id')->first();
        $this->read($this->a, $open->chat_room_id, (int) $open->server_seq);
        $this->assertSame('received', $this->statusSeenByAuthor($this->b, $open->fresh()));
    }

    public function test_hide_last_seen_asks_the_vip_for_kind_20_and_the_base_presence_follows(): void
    {
        $this->holdsHideLastSeen = [$this->a->id];
        $this->asked = [];
        $this->assertSame(['online' => 0, 'last_seen_at' => null], \App\helper\UserDataHelper::presence($this->a));
        $this->assertContains([(int) $this->a->id, 20], $this->asked);

        $this->holdsHideLastSeen = [];
        $this->assertNotNull(\App\Support\UserExtensions::decorated($this->a, 'online_time', 1700000000));
    }
}
