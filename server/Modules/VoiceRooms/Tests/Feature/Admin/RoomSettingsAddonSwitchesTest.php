<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Admin\Controllers\RoomSettingsController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The charisma and the special message are parts of the rooms: their switches (the rows `charizma` and `special_message`)
 * are in the tab of the room settings whatever add-on is on the server, each while its row exists, and the tab's post flips them.
 */
class RoomSettingsAddonSwitchesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private ?string $disabledBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disabledBefore = (string) ($_SERVER['FEATURES_DISABLED'] ?? '');
        $_SERVER['FEATURES_DISABLED'] = 'charizma,special_message';
    }

    protected function tearDown(): void
    {
        if ($this->disabledBefore === '') {
            unset($_SERVER['FEATURES_DISABLED']);
        } else {
            $_SERVER['FEATURES_DISABLED'] = $this->disabledBefore;
        }
        parent::tearDown();
    }

    private function platformAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'addons_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'addons',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function ensureRows(int $status): void
    {
        foreach (['charizma', 'special_message'] as $slug) {
            if (DB::table('app_features')->where('slug', $slug)->exists()) {
                DB::table('app_features')->where('slug', $slug)->update(['status' => $status]);
            } else {
                DB::table('app_features')->insert(['slug' => $slug, 'name' => $slug, 'name_ar' => $slug, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function test_without_the_old_add_ons_the_tab_lists_both_switches(): void
    {
        $this->ensureRows(1);

        $this->assertSame(['charizma', 'special_message'], array_keys(RoomSettingsController::addonSwitches()));
        $this->assertTrue(RoomSettingsController::addonSwitches()['charizma']['on']);
    }

    public function test_the_tab_draws_no_switch_whose_row_is_not_there(): void
    {
        $this->ensureRows(1);
        DB::table('app_features')->where('slug', 'charizma')->delete();

        $this->assertSame(['special_message'], array_keys(RoomSettingsController::addonSwitches()));
    }

    public function test_the_post_flips_each_row(): void
    {
        $this->ensureRows(1);
        $this->app['auth']->forgetGuards();

        $this->actingAs($this->platformAdmin(), 'admin')->post('/admin/room-settings/addons', ['addon_charizma' => '0', 'addon_special_message' => '1', '_token' => csrf_token()]);

        $this->assertSame(0, (int) DB::table('app_features')->where('slug', 'charizma')->value('status'));
        $this->assertSame(1, (int) DB::table('app_features')->where('slug', 'special_message')->value('status'));
    }
}
