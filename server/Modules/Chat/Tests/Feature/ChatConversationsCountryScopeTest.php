<?php

namespace Modules\Chat\Tests\Feature;

use App\Contracts\AdminRecordScope;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Mockery;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

final class ChatConversationsCountryScopeTest extends TestCase
{
    use OpensChatSwitches;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
    }

    private function reader(): Admin
    {
        $tag = 'qa-scope-' . uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $slug = 'chat.browse-conversations';
        $id = DB::table('admin_permissions')->where('slug', $slug)->value('id')
            ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($adminId);
    }

    private function limitedTo(array $countries, array $userIds = []): void
    {
        $scope = Mockery::mock(AdminRecordScope::class)->shouldIgnoreMissing();
        $scope->shouldReceive('filteredScopedIds')->andReturn($countries);
        $scope->shouldReceive('constrainUsers')->andReturnUsing(fn ($query) => $countries === [] ? $query : $query->whereIn('id', $userIds ?: [0]));
        $this->app->instance(AdminRecordScope::class, $scope);
    }

    private function as(Admin $admin)
    {
        return $this->actingAs($admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    private function world(): array
    {
        $inside = User::factory()->create(['name' => 'Scope Inside']);
        $outside = User::factory()->create(['name' => 'Scope Outside']);
        $other = User::factory()->create(['name' => 'Scope Other']);
        $mine = ChatRoom::create(['user_id' => $inside->id, 'user_id2' => $outside->id, 'type' => 'friends']);
        $theirs = ChatRoom::create(['user_id' => $outside->id, 'user_id2' => $other->id, 'type' => 'friends']);
        foreach ([$mine, $theirs] as $room) {
            ChatMessage::create(['chat_room_id' => $room->id, 'user_id' => $room->user_id, 'message' => 'hello-' . $room->id, 'type' => 'message']);
        }

        return [$inside, $outside, $other, $mine, $theirs];
    }

    public function test_the_search_finds_only_the_users_of_the_admins_countries(): void
    {
        [$inside] = $this->world();
        $this->limitedTo([7001], [$inside->id]);

        $html = $this->as($this->reader())->get('/admin/chat-conversations?q=Scope')->getContent();

        $this->assertStringContainsString('Scope Inside', $html);
        $this->assertStringNotContainsString('Scope Outside', $html);
        $this->assertStringNotContainsString('Scope Other', $html);
    }

    public function test_a_user_of_another_country_does_not_open_and_one_of_his_own_does(): void
    {
        [$inside, $outside, , $mine] = $this->world();
        $this->limitedTo([7001], [$inside->id]);

        $this->as($this->reader())->get('/admin/chat-conversations?user=' . $outside->id)->assertNotFound();
        $html = $this->as($this->reader())->get('/admin/chat-conversations?user=' . $inside->id)->assertOk()->getContent();
        $this->assertStringContainsString('chat-conversations/room?room=' . $mine->id, $html);
    }

    public function test_a_room_of_users_of_other_countries_answers_404_and_a_room_of_his_own_opens(): void
    {
        [$inside, , , $mine, $theirs] = $this->world();
        $this->limitedTo([7001], [$inside->id]);

        $this->as($this->reader())->get('/admin/chat-conversations/room?room=' . $theirs->id)->assertNotFound();
        $this->as($this->reader())->get('/admin/chat-conversations/room?room=' . $mine->id)->assertOk()->assertSee('hello-' . $mine->id);
    }

    public function test_an_admin_with_no_territory_reaches_nobody(): void
    {
        [$inside, , , $mine] = $this->world();
        $this->limitedTo([0]);

        $this->as($this->reader())->get('/admin/chat-conversations?user=' . $inside->id)->assertNotFound();
        $this->as($this->reader())->get('/admin/chat-conversations/room?room=' . $mine->id)->assertNotFound();
    }

    public function test_an_unrestricted_admin_reads_every_room(): void
    {
        [, , , , $theirs] = $this->world();
        $this->limitedTo([]);

        $this->as($this->reader())->get('/admin/chat-conversations/room?room=' . $theirs->id)->assertOk();
    }
}
