<?php

namespace Modules\Chat\Tests\Feature\Chat;

use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Tests\Support\RecordsPusherBatches;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Who may join each channel of the chat (Pusher private-encrypted / presence / private), and that the authorization only checks:
 * it never writes a thing and never publishes. IDOR: a stranger is refused on every channel of a pair or a group.
 */
final class ChatChannelMembershipTest extends TestCase
{
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use AppliesPanelBans;
    use DatabaseTransactions;
    use RecordsPusherBatches;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'qa-key',
            'broadcasting.connections.pusher.secret' => 'qa-secret',
            'broadcasting.connections.pusher.app_id' => '1',
            'broadcasting.connections.pusher.cluster' => 'eu',
            'broadcasting.connections.pusher.encryption_master_key_base64' => base64_encode(str_repeat('k', 32)),
        ]);
        app(BroadcastManager::class)->purge('pusher');
        foreach (['Chat', 'ChatGroups'] as $module) {
            require module_path($module, 'Routes/channels.php');
        }
    }

    private function rule(string $pattern): ?callable
    {
        return Broadcast::driver()->getChannels()->get($pattern);
    }

    private function pair(int $x, int $y): string
    {
        return min($x, $y) . '_' . max($x, $y);
    }

    public function test_the_old_room_channel_is_gone(): void
    {
        $this->assertNull($this->rule('chat.room.{chatRoomId}'));
        $this->assertNotNull($this->rule('chat.dm.{pair}'));
    }

    public function test_a_stranger_is_refused_on_the_pair_and_both_sides_are_admitted_with_their_id_only(): void
    {
        $a = $this->appUser();
        $b = $this->appUser();
        $stranger = $this->appUser();
        $pair = $this->pair($a->id, $b->id);
        $rule = $this->rule('chat.dm.{pair}');

        $this->assertFalse($rule($stranger, $pair));
        $this->assertSame(['id' => $a->id], $rule($a, $pair), 'the member info is the id alone: no name, no avatar');
        $this->assertSame(['id' => $b->id], $rule($b, $pair));
    }

    public function test_a_malformed_or_reversed_pair_is_refused(): void
    {
        $a = $this->appUser();
        $b = $this->appUser();
        $rule = $this->rule('chat.dm.{pair}');

        $this->assertFalse($rule($a, max($a->id, $b->id) . '_' . min($a->id, $b->id)), 'the smaller id comes first');
        $this->assertFalse($rule($a, $a->id . '_' . $a->id));
        $this->assertFalse($rule($a, 'x_' . $a->id));
        $this->assertFalse($rule($a, $a->id . '_0'));
    }

    public function test_a_pair_where_one_blocked_the_other_cannot_join(): void
    {
        $a = $this->appUser();
        $b = $this->appUser();
        $this->openChatSwitches('profile');
        if (! \App\Support\FeatureCalls::has('profile.block_user')) {
            $this->markTestSkipped('the profile is not installed here');
        }
        \App\Support\FeatureCalls::call('profile.block_user', false, $a->id, $b->id);
        $rule = $this->rule('chat.dm.{pair}');

        $this->assertFalse($rule($a, $this->pair($a->id, $b->id)));
        $this->assertFalse($rule($b, $this->pair($a->id, $b->id)));
    }

    public function test_the_authorization_writes_nothing_and_publishes_nothing(): void
    {
        $a = $this->appUser();
        $b = $this->appUser();
        $room = (int) DB::table('chat_rooms')->insertGetId(['user_id' => min($a->id, $b->id), 'user_id2' => max($a->id, $b->id), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('chat_messages')->insert(['chat_room_id' => $room, 'user_id' => $b->id, 'message' => 'x', 'status' => 'sent', 'created_at' => now(), 'updated_at' => now()]);
        $rooms = DB::table('chat_rooms')->get()->toArray();
        $messages = DB::table('chat_messages')->get()->toArray();
        $user = DB::table('users')->where('id', $a->id)->first();
        $pusher = $this->recordPusher();
        foreach (['Chat'] as $module) {
            require module_path($module, 'Routes/channels.php');
        }

        $this->rule('chat.dm.{pair}')($a, $this->pair($a->id, $b->id));

        $this->assertEquals($rooms, DB::table('chat_rooms')->get()->toArray());
        $this->assertEquals($messages, DB::table('chat_messages')->get()->toArray());
        $this->assertEquals($user, DB::table('users')->where('id', $a->id)->first());
        $this->assertSame([], $pusher->published());
    }

    public function test_the_world_channel_is_gone(): void
    {
        $this->assertNull($this->rule('chat_world'));
    }

    public function test_the_group_channel_is_for_active_members_and_shows_their_id_only(): void
    {
        $member = $this->appUser();
        $left = $this->appUser();
        $stranger = $this->appUser();
        $room = (int) DB::table('chat_rooms')->insertGetId(['user_id' => $member->id, 'user_id2' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('chat_room_members')->insert([
            ['chat_room_id' => $room, 'user_id' => $member->id, 'role' => 'member', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['chat_room_id' => $room, 'user_id' => $left->id, 'role' => 'member', 'status' => 'left', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $rule = $this->rule('groups.room.{roomId}');

        $this->assertSame(['id' => $member->id], $rule($member, $room));
        $this->assertFalse($rule($left, $room));
        $this->assertFalse($rule($stranger, $room));
        $this->assertFalse($rule($member, 'abc'));
    }

    public function test_the_group_content_channel_is_for_active_members_only(): void
    {
        $member = $this->appUser();
        $left = $this->appUser();
        $stranger = $this->appUser();
        $room = (int) DB::table('chat_rooms')->insertGetId(['user_id' => $member->id, 'user_id2' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('chat_room_members')->insert([
            ['chat_room_id' => $room, 'user_id' => $member->id, 'role' => 'member', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['chat_room_id' => $room, 'user_id' => $left->id, 'role' => 'member', 'status' => 'left', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $rule = $this->rule('groups.msg.{roomId}');

        $this->assertTrue($rule($member, $room));
        $this->assertFalse($rule($left, $room));
        $this->assertFalse($rule($stranger, $room));
        $this->assertFalse($rule($member, '1 OR 1'));
    }

    public function test_over_http_a_stranger_gets_403_on_the_pair_in_both_kinds_and_a_member_joins_the_presence_one(): void
    {
        $a = $this->appUser(['status' => 1]);
        $b = $this->appUser(['status' => 1]);
        $stranger = $this->appUser(['status' => 1]);
        $pair = $this->pair($a->id, $b->id);
        $strangerToken = $stranger->createToken('api_token')->plainTextToken;
        $aToken = $a->createToken('api_token')->plainTextToken;
        $post = function (string $token, string $channel) {
            $this->app['auth']->forgetGuards();

            return $this->withHeader('Authorization', 'Bearer ' . $token)
                ->postJson('/api/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => $channel]);
        };

        $post($strangerToken, 'private-encrypted-chat.dm.' . $pair)->assertForbidden();
        $post($strangerToken, 'presence-chat.dm.' . $pair)->assertForbidden();
        $post($aToken, 'presence-chat.dm.' . $pair)->assertOk()->assertJsonStructure(['auth', 'channel_data']);
    }
}
