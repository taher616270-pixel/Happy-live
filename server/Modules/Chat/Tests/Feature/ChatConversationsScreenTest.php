<?php

namespace Modules\Chat\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\MessageAlbum;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

final class ChatConversationsScreenTest extends TestCase
{
    use OpensChatSwitches;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
    }

    private function employeeWith(array $permissions): Admin
    {
        $tag = 'qa-conv-' . uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    private function as(Admin $admin)
    {
        return $this->actingAs($admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    private function reader(): Admin
    {
        return $this->employeeWith(['chat.browse-conversations']);
    }

    private function room(User $a, User $b, string $type = 'friends'): ChatRoom
    {
        return ChatRoom::create(['user_id' => $a->id, 'user_id2' => $b->id, 'type' => $type]);
    }

    private function say(ChatRoom $room, User $from, string $text, string $type = 'message'): ChatMessage
    {
        $message = ChatMessage::create(['chat_room_id' => $room->id, 'user_id' => $from->id, 'message' => $text, 'type' => $type]);
        $room->update(['last_message_id' => $message->id, 'last_message_at' => $message->created_at]);

        return $message;
    }

    public function test_the_screens_need_the_permission_and_open_with_it(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $room = $this->room($a, $b);
        $without = $this->employeeWith(['browse-chat-report']);

        $this->as($without)->get('/admin/chat-conversations')->assertForbidden();
        $this->as($without)->get('/admin/chat-conversations/room?room=' . $room->id)->assertForbidden();
        $this->as($this->reader())->get('/admin/chat-conversations')->assertOk();
        $this->as($this->reader())->get('/admin/chat-conversations/room?room=' . $room->id)->assertOk();
    }

    public function test_a_person_is_found_by_name_or_id_and_their_conversations_are_listed(): void
    {
        $a = User::factory()->create(['name' => 'Zuzu Finder']);
        $b = User::factory()->create(['name' => 'Peer Person']);
        $c = User::factory()->create(['name' => 'Other Stranger']);
        $room = $this->room($a, $b);
        $this->say($room, $a, 'hello');
        $this->say($room, $b, 'hi back');
        $this->room($b, $c);

        $byName = $this->as($this->reader())->get('/admin/chat-conversations?q=' . urlencode('Zuzu Fin'))->getContent();
        $this->assertStringContainsString('Zuzu Finder', $byName);
        $this->assertStringNotContainsString('Peer Person', $byName);
        $this->assertStringContainsString('chat-conversations?user=' . $a->id, $byName);

        $byUid = $this->as($this->reader())->get('/admin/chat-conversations?q=' . urlencode((string) $a->uid))->getContent();
        $this->assertStringContainsString('Zuzu Finder', $byUid);

        $list = $this->as($this->reader())->get('/admin/chat-conversations?user=' . $a->id)->getContent();
        $this->assertStringContainsString('Peer Person', $list, 'the other side of the conversation');
        $this->assertStringContainsString('chat-conversations/room?room=' . $room->id, $list);
        $this->assertStringNotContainsString('Other Stranger', $list, "someone else's conversation is not listed");
    }

    public function test_a_like_wildcard_in_the_search_is_a_literal_character(): void
    {
        User::factory()->create(['name' => 'Wild Card User']);

        $html = $this->as($this->reader())->get('/admin/chat-conversations?q=' . urlencode('%'))->getContent();

        $this->assertStringNotContainsString('Wild Card User', $html);
    }

    public function test_a_conversation_reads_with_text_escaped_a_picture_and_the_time_oldest_first(): void
    {
        [$a, $b] = User::factory()->count(2)->create(['name' => 'Reader Pal'])->all();
        $room = $this->room($a, $b);
        $this->say($room, $a, 'first-line');
        $this->say($room, $b, '<script>alert(1)</script>');
        $picture = $this->say($room, $a, '', 'img');
        MessageAlbum::create(['chat_room_id' => $room->id, 'chat_message_id' => $picture->id, 'user_id' => $a->id, 'file' => 'Chat/chat_1/pic.jpg', 'type' => 'img']);

        $html = $this->as($this->reader())->get('/admin/chat-conversations/room?room=' . $room->id)->getContent();

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('pic.jpg', $html);
        $this->assertStringContainsString('pnl-bubble__img', $html);
        $this->assertStringContainsString($picture->created_at->format('Y-m-d'), $html);
        $this->assertLessThan(strpos($html, 'alert(1)'), strpos($html, 'first-line'), 'oldest first inside the page');
    }

    public function test_the_messages_come_in_pages_newest_page_first(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $room = $this->room($a, $b);
        $rows = [];
        for ($i = 1; $i <= 60; $i++) {
            $rows[] = ['chat_room_id' => $room->id, 'user_id' => $a->id, 'message' => 'msg-no-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'type' => 'message', 'created_at' => now(), 'updated_at' => now()];
        }
        ChatMessage::insert($rows);

        $first = $this->as($this->reader())->get('/admin/chat-conversations/room?room=' . $room->id)->getContent();
        $second = $this->as($this->reader())->get('/admin/chat-conversations/room?room=' . $room->id . '&page=2')->getContent();

        $this->assertStringContainsString('msg-no-060', $first);
        $this->assertStringNotContainsString('msg-no-010', $first);
        $this->assertStringContainsString('msg-no-010', $second);
        $this->assertStringNotContainsString('msg-no-060', $second);
    }

    public function test_a_group_room_is_not_a_private_conversation(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $group = ChatRoom::create(['user_id' => $a->id, 'type' => 'group']);
        DB::table('chat_room_members')->insert([
            ['chat_room_id' => $group->id, 'user_id' => $a->id, 'role' => 'owner', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['chat_room_id' => $group->id, 'user_id' => $b->id, 'role' => 'member', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->as($this->reader())->get('/admin/chat-conversations/room?room=' . $group->id)->assertNotFound();
        $list = $this->as($this->reader())->get('/admin/chat-conversations?user=' . $a->id)->getContent();
        $this->assertStringNotContainsString('room?room=' . $group->id, $list);
    }

    public function test_nothing_on_the_screens_changes_a_conversation(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $room = $this->room($a, $b);
        $message = $this->say($room, $a, 'keep me');
        $admin = $this->employeeWith(['chat.browse-conversations', 'edit-chat-conversations', 'delete-chat-conversations', 'create-chat-conversations', 'chat.edit-conversations']);

        foreach (['post', 'put', 'delete'] as $verb) {
            $status = $this->as($admin)->{$verb}('/admin/chat-conversations/room?room=' . $room->id)->getStatusCode();
            $this->assertContains($status, [404, 405, 419], $verb . ' is not a route of the screen');
        }
        $this->assertSame('keep me', ChatMessage::find($message->id)->message);
    }
}
