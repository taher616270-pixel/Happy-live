<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * GET admin/filter-rooms (the room picker of the panel forms) had no permission check: any panel account with one unrelated permission could
 * list the rooms. It needs browse-rooms now. The room-mic page (the people on a room's microphones) had no caller and no check, and is removed.
 *
 * @group security
 */
class RoomPickerPermissionTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function admin(array $permissionSlugs): Admin
    {
        $tag = 'room-picker-' . uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);

        foreach ($permissionSlugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId([
                    'name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    private function pick(Admin $admin)
    {
        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->get('/admin/filter-rooms?q=a');
    }

    public function test_an_account_without_the_rooms_permission_gets_403(): void
    {
        $this->pick($this->admin(['browse-users']))->assertStatus(403);
    }

    public function test_an_account_with_the_rooms_permission_gets_the_list(): void
    {
        $this->pick($this->admin(['browse-rooms']))->assertOk();
    }

    public function test_the_room_mic_page_is_gone(): void
    {
        $this->assertNull(collect(Route::getRoutes()->getRoutes())->first(fn ($r) => str_starts_with($r->uri(), 'admin/room-mic')));
        $this->assertFileDoesNotExist(base_path('Modules/VoiceRooms/Admin/Controllers/RoomMicController.php'));
    }
}
