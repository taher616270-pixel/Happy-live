<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Admin\Actions\DeleteUser;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** DeleteUser protected the target by role name only; a custom role holding `*` is a platform admin whatever it is called. */
class DeleteUserActionAuthorizeTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }
    }

    private function account(array $slugs, ?string $roleSlug = null): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'du_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'du', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($roleSlug ?? 'du-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($id);
    }

    public function test_a_delete_auth_users_account_cannot_delete_an_account_whose_custom_role_holds_the_wildcard(): void
    {
        $this->assertFalse((new DeleteUser())->authorize($this->account(['delete-auth-users']), $this->account(['*'], 'custom-star-' . uniqid())));
    }

    /** The button as the Panel users page sends it: that grid is built on App\Models\Admin, so `_model` names it and the row the action receives is one. */
    private function press(Admin $actor, Admin $target): void
    {
        $this->actingAs($actor, 'admin');

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post('/admin/_handle_action_', [
            '_action' => 'App_Admin_Actions_DeleteUser', '_model' => 'App_Models_Admin', '_key' => $target->id,
        ]);
    }

    private function gone(Admin $account): bool
    {
        return ! Admin::whereKey($account->id)->exists();
    }

    public function test_the_button_of_the_panel_users_page_deletes_a_staff_account(): void
    {
        $actors = [
            'staff holding delete-auth-users' => $this->account(['delete-auth-users']),
            'wildcard holder' => $this->account(['*']),
            'administrator' => $this->account([], 'administrator'),
        ];

        foreach ($actors as $label => $actor) {
            $target = $this->account(['browse-auth-users']);

            $this->press($actor, $target);

            $this->assertTrue($this->gone($target), "{$label}: the button did not delete the account");
        }
    }

    public function test_the_button_keeps_the_account_of_a_platform_administrator(): void
    {
        $staff = $this->account(['delete-auth-users']);
        $directWildcard = $this->account(['browse-auth-users']);
        DB::table('admin_user_permissions')->insert([
            'user_id' => $directWildcard->id, 'permission_id' => DB::table('admin_permissions')->where('slug', '*')->value('id') ?? DB::table('admin_permissions')->insertGetId(['name' => '*', 'slug' => '*', 'created_at' => now(), 'updated_at' => now()]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $protected = [
            'a custom role holding *' => $this->account(['*'], 'custom-star-' . uniqid()),
            '* granted to the account itself' => $directWildcard,
            'administrator' => $this->account([], 'administrator'),
            'admin' => $this->account([], 'admin'),
            'developer' => $this->account([], 'developer'),
        ];

        foreach ($protected as $label => $target) {
            $this->press($staff, $target);
            $this->assertFalse($this->gone($target), "{$label}: deleted by a staff account");
            $this->assertFalse((new DeleteUser())->authorize($staff, $target), "{$label}: the button is allowed to a staff account");

            $this->press($this->account(['*']), $target);
            $this->assertFalse($this->gone($target), "{$label}: deleted by a wildcard holder");
        }
    }

    public function test_the_button_is_refused_to_an_account_without_the_delete_permission(): void
    {
        $target = $this->account(['browse-auth-users']);

        $this->press($this->account(['browse-auth-users']), $target);

        $this->assertFalse($this->gone($target));
    }
}
