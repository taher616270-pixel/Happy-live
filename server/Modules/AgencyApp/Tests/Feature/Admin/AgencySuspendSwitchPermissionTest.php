<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\AgencyApp\Http\Controllers\Admin\AgencyController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** Adam's review: suspending a host agency (the grid's frozen switch) is its own permission, agencies.suspend-agency: editing agencies is not enough */
class AgencySuspendSwitchPermissionTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function staff(array $slugs): int
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-agsw-' . uniqid() . '@x.test', 'password' => bcrypt('x'), 'name' => 'QA AGSW', 'type' => 'employee', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('qa-agsw-' . uniqid(), ['type' => 'employee']);
        foreach ($slugs as $slug) {
            $pid = (int) (DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]));
            DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $pid]);
        }
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return $id;
    }

    private function toggle(int $adminId, int $agencyId, bool $frozen)
    {
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
        $request = \Illuminate\Http\Request::create("/admin/agencies/{$agencyId}", 'PUT', ['is_frozen' => $frozen ? '1' : '0', '_edit_inline' => 'true']);
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));
        app()->instance('request', $request);

        return app(AgencyController::class)->update($agencyId);
    }

    public function test_an_editor_without_the_switch_neither_suspends_nor_lifts(): void
    {
        $editor = $this->staff(['browse-agencies', 'edit-agencies']);
        $holder = $this->staff(['browse-agencies', 'edit-agencies', 'agencies.suspend-agency']);
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-AGSW-' . uniqid(), 'type' => 1, 'is_frozen' => 0, 'coins' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $frozen = fn () => (int) DB::table('agencies')->where('id', $agency)->value('is_frozen');

        $answer = $this->toggle($editor, $agency, true);
        $this->assertSame(403, $answer->getStatusCode());
        $this->assertSame(0, $frozen(), 'an editor suspended the agency');

        $this->toggle($holder, $agency, true);
        $this->assertSame(1, $frozen(), 'the control: the holder suspends');

        $this->assertSame(403, $this->toggle($editor, $agency, false)->getStatusCode());
        $this->assertSame(1, $frozen(), 'an editor lifted the suspension');
    }

    private function fullForm(int $adminId, int $agencyId, array $fields)
    {
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
        $request = \Illuminate\Http\Request::create("/admin/agencies/{$agencyId}", 'PUT', $fields);
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));
        app()->instance('request', $request);

        return app(AgencyController::class)->update($agencyId);
    }

    /** Adam: the full edit form posting is_frozen writes nothing for an editor without the switch (its ignore); the holder's does (the control) */
    public function test_the_full_form_writes_the_suspension_only_for_the_holder_of_the_switch(): void
    {
        $editor = $this->staff(['browse-agencies', 'edit-agencies']);
        $holder = $this->staff(['browse-agencies', 'edit-agencies', 'agencies.suspend-agency']);
        $bd = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-agsw-bd-' . uniqid() . '@x.test', 'password' => bcrypt('x'), 'name' => 'QA AGSW BD', 'type' => 'bd', 'default' => 1, 'country_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-AGSW-FORM-' . uniqid(), 'type' => 1, 'is_frozen' => 0, 'coins' => 0, 'status' => 1, 'bd_id' => $bd, 'created_at' => now(), 'updated_at' => now()]);
        $frozen = fn () => (int) DB::table('agencies')->where('id', $agency)->value('is_frozen');
        $form = fn (string $name) => ['name' => $name, 'status' => 1, 'bd_id' => $bd, 'is_frozen' => 1];

        $this->fullForm($editor, $agency, $form('QA-AGSW-FORM-EDITOR'));
        $this->assertSame('QA-AGSW-FORM-EDITOR', DB::table('agencies')->where('id', $agency)->value('name'), 'the editor\'s save went through (not a refusal)');
        $this->assertSame(0, $frozen(), 'an editor suspended the agency through the full form');

        $this->fullForm($holder, $agency, $form('QA-AGSW-FORM-HOLDER'));
        $this->assertSame('QA-AGSW-FORM-HOLDER', DB::table('agencies')->where('id', $agency)->value('name'));
        $this->assertSame(1, $frozen(), 'the control: the holder suspends through the same form');
    }
}
