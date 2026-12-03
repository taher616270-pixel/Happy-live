<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Services\RoomIdentitySink;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The engine tab of the room settings carries the switch that puts a person's identity into the room token: saving the tab flips
 * `voice_rooms.utd_stream.identity_attributes_send`, and a form that does not carry it leaves it as it is.
 */
class RoomSettingsIdentitySwitchTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function platformAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'idsw_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'identity switch',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function saveEngineTab(array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->platformAdmin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post(route('admin.room-settings.stream'), $data + ['app_id' => 'qa-app', 'base_url' => 'https://engine.qa.invalid/api/v1', '_token' => csrf_token()]);
    }

    private function stored(): string
    {
        Cache::flush();

        return (string) SettingsService::getSettingValue(RoomIdentitySink::SWITCH_KEY);
    }

    public function test_saving_the_tab_turns_the_switch_on_and_off(): void
    {
        (new SettingsService())->set(RoomIdentitySink::SWITCH_KEY, '0');

        $this->saveEngineTab(['identity_attributes_send' => '1'])->assertStatus(302);
        $this->assertSame('1', $this->stored());
        $this->assertTrue(app(RoomIdentitySink::class)->isEnabled());

        $this->saveEngineTab(['identity_attributes_send' => '0'])->assertStatus(302);
        $this->assertSame('0', $this->stored());
        $this->assertFalse(app(RoomIdentitySink::class)->isEnabled());
    }

    public function test_a_form_without_the_field_leaves_the_switch_alone(): void
    {
        (new SettingsService())->set(RoomIdentitySink::SWITCH_KEY, '1');

        $this->saveEngineTab([])->assertStatus(302);

        $this->assertSame('1', $this->stored());
    }

    public function test_only_zero_and_one_are_accepted(): void
    {
        (new SettingsService())->set(RoomIdentitySink::SWITCH_KEY, '0');

        $response = $this->saveEngineTab(['identity_attributes_send' => 'yes']);

        $this->assertContains($response->getStatusCode(), [302, 422]);
        $this->assertSame('0', $this->stored());
    }
}
