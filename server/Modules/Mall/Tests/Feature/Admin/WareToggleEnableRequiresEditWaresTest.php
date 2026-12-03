<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\Mall\Models\Ware;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * PUT admin/wares/toggle-enable/{id} flips a product on or off for the whole app. It must be refused to an
 * account that holds only an unrelated permission, and served to the holder of edit-wares.
 * X-Requested-With makes Permission::error() abort(403) instead of exit()-ing phpunit.
 */
class WareToggleEnableRequiresEditWaresTest extends TestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected array $needsFeatures = ['Mall'];

    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function adminWith(string $permissionSlug): int
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'mai-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'mai',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->where('slug', $permissionSlug)->value('id');
        $this->assertNotNull($permissionId, "fixture missing: seeded permission {$permissionSlug}");
        $roleId = $this->adminRoleId('mai-role-' . substr(md5($permissionSlug . $id), 0, 8));
        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'user_id' => $id, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($id));

        return $id;
    }

    private function aWare(): Ware
    {
        $ware = Ware::query()->first() ?? Ware::forceCreate(['name' => 'mai-toggle-probe', 'type' => 4, 'get_type' => 1, 'price' => 1, 'enable' => 1]);
        $ware->forceFill(['enable' => 1])->saveQuietly();

        return $ware;
    }

    private function toggle(int $wareId, int $enable)
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->put("admin/wares/toggle-enable/{$wareId}", ['enable' => $enable]);
    }

    public function test_an_admin_with_an_unrelated_permission_cannot_toggle_a_ware(): void
    {
        $ware = $this->aWare();
        $this->adminWith('edit-users');

        $this->toggle($ware->id, 0)->assertStatus(403);

        $this->assertSame(1, (int) DB::table('wares')->where('id', $ware->id)->value('enable'));
    }

    public function test_the_holder_of_edit_wares_can_toggle_a_ware(): void
    {
        $ware = $this->aWare();
        $this->adminWith('edit-wares');

        $this->toggle($ware->id, 0)->assertOk();

        $this->assertSame(0, (int) DB::table('wares')->where('id', $ware->id)->value('enable'));
    }
}
