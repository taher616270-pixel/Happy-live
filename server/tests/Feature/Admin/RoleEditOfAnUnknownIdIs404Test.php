<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * /admin/auth/roles/{id}/edit with an id no role has answered 500 (RoleControllerNew::form read ->permissions off the null the lookup
 * returned). A page of a record that is not there is a 404, for the edit page and for the save of the same id.
 */
class RoleEditOfAnUnknownIdIs404Test extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private function loginAdmin(): void
    {
        Cache::flush();
        DB::table('admin_users')->where('id', 1)->delete();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-re-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA RE', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ] + (\Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []));
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    private function missingId(): int
    {
        return (int) DB::table('admin_roles')->max('id') + 1000;
    }

    public function test_the_edit_page_of_a_role_that_does_not_exist_is_404(): void
    {
        $this->loginAdmin();
        $id = $this->missingId();
        $this->assertFalse(DB::table('admin_roles')->where('id', $id)->exists());

        $this->get("/admin/auth/roles/{$id}/edit")->assertNotFound();
    }

    public function test_the_save_of_a_role_that_does_not_exist_is_404(): void
    {
        $this->loginAdmin();
        $id = $this->missingId();

        $this->put("/admin/auth/roles/{$id}", ['name' => 'QA ghost role'])->assertNotFound();
        $this->assertFalse(DB::table('admin_roles')->where('name', 'QA ghost role')->exists());
    }

    public function test_the_edit_page_of_a_role_that_exists_still_opens(): void
    {
        $this->loginAdmin();
        $id = $this->adminRoleId('qa-edit-role');
        DB::table('admin_roles')->where('id', $id)->update(['admin_id' => null]);

        $this->get("/admin/auth/roles/{$id}/edit")->assertOk();
    }
}
