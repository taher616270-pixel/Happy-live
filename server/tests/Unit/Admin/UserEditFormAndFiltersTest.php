<?php

namespace Tests\Unit\Admin;

use App\Models\Admin;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * One edit form of a user (the page /users/{id}/edit and the dialog on /users/{id} draw the same fields, with an EMPTY password box), and the
 * panel's filters: no grid opens with an id filter, the users list filters by what means something about a user.
 */
class UserEditFormAndFiltersTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const HASH = '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234';

    private function admin(array $slugs): Admin
    {
        $this->seed(PermissionTypeSeeder::class);
        $tag = 'ue-' . bin2hex(random_bytes(4));
        $adminId = (int) DB::table('admin_users')->insertGetId(['email' => $tag . '@example.test', 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => DB::table('admin_permissions')->where('slug', $slug)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::find($adminId);
    }

    private function user(): int
    {
        return (int) DB::table('users')->insertGetId(['name' => 'Edit Me', 'email' => 'edit-me-' . bin2hex(random_bytes(3)) . '@example.test', 'password' => self::HASH, 'gender' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_edit_page_and_the_dialog_draw_one_form_with_an_empty_password_box(): void
    {
        $admin = $this->admin(['browse-users', 'show-users', 'edit-users']);
        $id = $this->user();
        $page = $this->actingAs($admin, 'admin')->get("/admin/users/{$id}/edit")->assertOk()->getContent();
        $dialog = $this->actingAs($admin, 'admin')->get("/admin/users/{$id}")->assertOk()->getContent();

        foreach ([$page, $dialog] as $html) {
            $this->assertStringNotContainsString(self::HASH, $html);
            $this->assertStringNotContainsString('••', $html);
            $this->assertMatchesRegularExpression('/<input[^>]*name="password"[^>]*value=""/', $html);
            $this->assertMatchesRegularExpression('/<input[^>]*type="radio"[^>]*name="gender"[^>]*value="1"[^>]*checked/', $html);
        }
        $this->assertStringContainsString('id="user_edit_form"', $dialog);
        $this->assertStringContainsString('action="' . admin_url('users/' . $id) . '"', $dialog);
        $this->assertStringNotContainsString('update-user', $dialog);
    }

    public function test_saving_with_an_empty_password_changes_nothing_and_a_filled_one_sets_it(): void
    {
        $admin = $this->admin(['browse-users', 'show-users', 'edit-users']);
        $id = $this->user();
        $this->actingAs($admin, 'admin')->put("/admin/users/{$id}", ['name' => 'Renamed', 'password' => ''])->assertStatus(302);
        $this->assertSame(self::HASH, DB::table('users')->where('id', $id)->value('password'));
        $this->assertSame('Renamed', DB::table('users')->where('id', $id)->value('name'));

        $this->actingAs($admin, 'admin')->put("/admin/users/{$id}", ['name' => 'Renamed', 'password' => 'a-new-secret-1'])->assertStatus(302);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('a-new-secret-1', (string) DB::table('users')->where('id', $id)->value('password')));
    }

    public function test_no_grid_opens_with_an_id_filter_and_the_users_list_filters_by_what_matters(): void
    {
        $grid = new \Encore\Admin\Grid(new \App\Models\User());
        $grid->getFilter()->removeIDFilterIfNeeded();
        $this->assertSame([], $grid->getFilter()->filters());

        $admin = $this->admin(['browse-users']);
        $html = $this->actingAs($admin, 'admin')->get('/admin/users')->assertOk()->getContent();
        $panel = substr($html, (int) strpos($html, 'pnl-find__panel'));
        foreach (['name="gender"', 'name="status"', 'name="created_at[start]"', 'name="platform"'] as $field) {
            $this->assertStringContainsString($field, $panel);
        }
        $this->assertDoesNotMatchRegularExpression('/name="id"/', substr($panel, 0, 6000));
    }

    public function test_a_grid_with_no_real_filter_has_no_filters_button(): void
    {
        $admin = $this->admin(['browse-language']);
        $html = $this->actingAs($admin, 'admin')->get('/admin/languages')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/pnl-find[^>]*has-filters/', $html);
    }
}
