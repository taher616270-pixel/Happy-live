<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The create form of a room put the "room type is loading" script into the panel as a View object (Admin::html casts what it is given with
 * (array), so the object's own properties were merged into the page pieces and rendering the page threw "Object of class Factory could not be
 * converted to string": the form answered 500 to everyone, and a refused employee got 500 instead of the 403 page).
 */
class RoomFormOpensTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function administrator(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'rf_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'room form',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    public function test_the_create_form_renders_with_the_room_type_loading_script(): void
    {
        config(['app.debug' => true]);
        $this->app['auth']->forgetGuards();

        $html = $this->actingAs($this->administrator(), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/admin/rooms/create')->assertOk()->getContent();

        $this->assertStringContainsString('select[name="room_class"]', $html, 'the loading script of the room type is on the page');
    }
}
