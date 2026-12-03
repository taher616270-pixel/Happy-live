<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

class RoomBoomWinnersPageTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('RoomBoom');

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-rbw-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-RBW', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function winner(string $type, string $target): int
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $base = (array) DB::table('rooms')->first();
        unset($base['id']);
        $room = Room::create(array_merge($base, ['uid' => $owner->id, 'type' => 'audio', 'numid' => rand(111111, 999999), 'room_name' => 'QA-RBW-' . uniqid()]));
        $levelId = DB::table('room_boom_levels')->insertGetId(['level' => 92, 'min_target' => 0, 'target' => 100, 'image_type' => 'svga', 'created_at' => now(), 'updated_at' => now()]);
        $rewardId = DB::table('room_boom_rewards')->insertGetId(['room_boom_level_id' => $levelId, 'target_type' => $type, 'target' => $target, 'priority' => 1, 'quantity' => 1, 'expire_days' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $totalId = DB::table('total_room_gifts')->insertGetId(['room_id' => $room->id, 'current_total' => 100, 'cycle' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $boomId = DB::table('room_booms')->insertGetId(['total_room_gift_id' => $totalId, 'room_boom_level_id' => $levelId, 'started_at' => now(), 'ended_at' => now(), 'cycle' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('room_boom_winners')->insertGetId(['room_boom_reward_id' => $rewardId, 'room_boom_id' => $boomId, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * a client reported a 500 on this page on 2026-09-15; the log was lost to that
     * morning's redeploy. These are the row shapes production actually holds -
     * that client's only winner is a ware with no name and an svga image - plus the
     * ones cascades and account deletion leave behind.
     */
    public function test_winners_page_renders_every_row_shape_production_holds(): void
    {
        $ware = DB::table('wares')->insertGetId([
            'type' => 4, 'get_type' => 4, 'name' => null, 'img2' => 'files/svga_qa.svga', 'show_img' => 'images/qa.png',
            'price' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->winner('ware', (string) $ware);
        $this->winner('coin', '1500');
        $this->winner('ware', (string) ((int) DB::table('wares')->max('id') + 1000));
        $this->winner('gift', (string) ((int) DB::table('gifts')->max('id') + 1000));
        $deletedUserWinner = $this->winner('ware', (string) $ware);
        User::whereKey(DB::table('room_boom_winners')->where('id', $deletedUserWinner)->value('user_id'))->delete();

        $this->get('/admin/room_boom_winners')->assertStatus(200);
        $this->get('/admin/room_boom_winners?from_date=2026-09-01&to_date=2026-09-30')->assertStatus(200);
        $this->get('/admin/room_boom_winners?' . http_build_query(['_sort' => ['column' => 'id', 'type' => 'desc']]))->assertStatus(200);
    }
}
