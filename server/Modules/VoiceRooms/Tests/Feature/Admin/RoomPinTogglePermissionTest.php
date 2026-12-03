<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * POST admin/rooms/{room}/pin was a closure with no permission check: any panel account (a country admin, a plain
 * employee with one unrelated permission) could pin or unpin any room. It now needs pin-switch-rooms.
 *
 * @group security
 */
class RoomPinTogglePermissionTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function room(): Room
    {
        $owner = User::factory()->create();

        return Room::query()->create([
            'uid'       => $owner->id,
            'numid'     => random_int(1000000, 9999999),
            'room_name' => 'pin-perm-' . uniqid(),
            'type'      => 'audio',
            'pin'       => 0,
        ]);
    }

    private function admin(array $permissionSlugs): Admin
    {
        $tag = 'room-pin-' . uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($permissionSlugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId([
                    'name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            DB::table('admin_role_permissions')->insert([
                'role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return Admin::find($adminId);
    }

    private function pin(Admin $admin, Room $room)
    {
        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/rooms/' . $room->id . '/pin');
    }

    public function test_an_account_without_the_pin_permission_gets_403_and_the_room_is_not_pinned(): void
    {
        $room = $this->room();
        $stranger = $this->admin(['browse-users']);

        $this->pin($stranger, $room)->assertStatus(403);

        $this->assertSame(0, (int) DB::table('rooms')->where('id', $room->id)->value('pin'));
    }

    public function test_the_rooms_browse_permission_alone_is_not_enough_to_pin(): void
    {
        $room = $this->room();
        $viewer = $this->admin(['browse-rooms', 'actions-switch-rooms']);

        $this->pin($viewer, $room)->assertStatus(403);

        $this->assertSame(0, (int) DB::table('rooms')->where('id', $room->id)->value('pin'));
    }

    public function test_an_account_with_pin_switch_rooms_toggles_the_pin_both_ways(): void
    {
        $room = $this->room();
        $pinner = $this->admin(['pin-switch-rooms']);

        $this->pin($pinner, $room)->assertOk()->assertJson(['success' => true]);
        $this->assertSame(1, (int) DB::table('rooms')->where('id', $room->id)->value('pin'));

        $this->pin($pinner, $room)->assertOk();
        $this->assertSame(0, (int) DB::table('rooms')->where('id', $room->id)->value('pin'));
    }

    public function test_the_super_admin_can_pin(): void
    {
        $room = $this->room();

        $this->pin($this->admin(['*']), $room)->assertOk();

        $this->assertSame(1, (int) DB::table('rooms')->where('id', $room->id)->value('pin'));
    }
}
