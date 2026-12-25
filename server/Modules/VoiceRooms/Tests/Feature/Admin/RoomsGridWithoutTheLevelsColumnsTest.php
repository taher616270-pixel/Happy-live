<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use App\Support\UserColumns;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DetectsAdminExceptionPanel;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * users.sender_level and users.received_level are the levels feature's columns. The rooms grid of the panel selected them for every
 * room owner, so on a server without the levels feature /admin/rooms answered 200 with laravel-admin's exception panel where the grid
 * should be ("Unknown column 'sender_level'"). The columns are pretended absent, so the test asks the same question with or without
 * the levels feature installed.
 */
class RoomsGridWithoutTheLevelsColumnsTest extends TestCase
{
    use DatabaseTransactions;
    use DetectsAdminExceptionPanel;
    use ProvisionsAdminRbac;

    public function test_the_rooms_grid_lists_a_room_when_the_users_have_no_level_columns(): void
    {
        // the exception panel only renders with debug on; without it a dead grid reads as an empty page
        config(['app.debug' => true]);
        UserColumns::pretendAbsent(['sender_level', 'received_level']);

        $owner = User::factory()->create();
        $name = 'NO-LEVELS-ROOM-' . strtoupper(substr(md5(uniqid('', true)), 0, 10));
        DB::table('rooms')->insert([
            'numid'       => (string) random_int(100000000, 999999999),
            'uid'         => $owner->id,
            'room_status' => '1',
            'room_name'   => $name,
            'type'        => 'audio',
            'microphone'  => (string) $owner->id,
            'max_admin'   => 5,
            'session'     => 0,
            'hour_hot'    => 0,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        $view = $this->actingAs(Admin::find($this->platformAdmin()), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/admin/rooms');

        $this->assertSame(200, $view->getStatusCode(), '/admin/rooms did not answer 200.');
        $this->assertNoAdminExceptionPanel($view, '/admin/rooms');
        $this->assertStringContainsString($name, (string) $view->getContent(), 'the room is not on the rooms grid');
    }

    private function platformAdmin(): int
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'      => 'no-levels-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'No levels',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId('administrator'),
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) $adminId;
    }
}
