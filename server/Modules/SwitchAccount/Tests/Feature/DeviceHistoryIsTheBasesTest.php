<?php

declare(strict_types=1);

namespace Modules\SwitchAccount\Tests\Feature;

use App\Admin\Controllers\UserDevicesHistoryController;
use App\Domain\Services\DeviceHistoryService;
use App\Models\Admin as AdminAccount;
use App\Models\AppFeature;
use App\Models\User;
use App\Models\UserDevicesHistory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The sign-in history of devices is the base's: its model, the writer every login calls and the panel screen live in the base, keep
 * their urls and route names, and the screen opens while account switching is closed.
 */
final class DeviceHistoryIsTheBasesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    public function test_the_writer_records_a_device_once_per_account(): void
    {
        $user = User::factory()->create();
        $service = new DeviceHistoryService();

        $service->saveDeviceUser((int) $user->id, 'dev-once');
        $service->saveDeviceUser((int) $user->id, 'dev-once');
        $service->saveDeviceUser((int) $user->id, null);

        $this->assertSame(1, UserDevicesHistory::where('user_id', $user->id)->count());
        $this->assertSame('dev-once', UserDevicesHistory::where('user_id', $user->id)->value('device_token'));
    }

    public function test_the_screen_keeps_its_urls_and_route_names_and_belongs_to_a_base_controller(): void
    {
        $names = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin/user-devices-histories')) {
                $names[] = $route->getName();
                $this->assertSame('App\\Admin\\Controllers\\UserDevicesHistoryController', ltrim(explode('@', $route->getActionName())[0], '\\'));
            }
        }
        sort($names);

        $this->assertSame([
            'admin.user-devices-histories.create', 'admin.user-devices-histories.destroy', 'admin.user-devices-histories.edit',
            'admin.user-devices-histories.index', 'admin.user-devices-histories.show', 'admin.user-devices-histories.store',
            'admin.user-devices-histories.update',
        ], $names);
        $this->assertSame('users-devices', (new UserDevicesHistoryController())->permission_name);
    }

    public function test_the_screen_opens_for_an_administrator_while_account_switching_is_closed(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'zein-dev-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Z', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(AdminAccount::find($adminId), 'admin');
        AppFeature::query()->updateOrCreate(['slug' => 'account_switch'], ['name' => 'account_switch', 'status' => 0]);
        Cache::forget('app_feature_status_account_switch');

        $this->assertSame(200, $this->get('/admin/user-devices-histories')->getStatusCode());
    }
}
