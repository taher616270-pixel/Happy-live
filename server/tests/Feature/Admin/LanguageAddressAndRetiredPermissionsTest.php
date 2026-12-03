<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The address of a language (/admin/languages/{id}) used to answer 405 (only PUT lived there); it opens the edit form now.
 * The `config` gates nothing checked are retired by the seeder, and `user-status` belongs to the feature that checks it.
 */
class LanguageAddressAndRetiredPermissionsTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;
    use ProvisionsAdminRbac;

    /** @var list<int> */
    private array $admins = [];

    /** @var list<int> */
    private array $roles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    protected function tearDown(): void
    {
        DB::table('admin_role_permissions')->whereIn('role_id', $this->roles)->delete();
        DB::table('admin_role_users')->whereIn('role_id', $this->roles)->delete();
        DB::table('admin_roles')->whereIn('id', $this->roles)->delete();
        DB::table('admin_users')->whereIn('id', $this->admins)->delete();
        parent::tearDown();
    }

    public function test_a_language_address_opens_the_edit_form_instead_of_405(): void
    {
        $this->seed(PermissionTypeSeeder::class);
        $tag = 'lg-' . bin2hex(random_bytes(4));
        $adminId = (int) DB::table('admin_users')->insertGetId(['email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        $this->admins[] = $adminId;
        $this->roles[] = $roleId;
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse-language', 'edit-language'] as $slug) {
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => DB::table('admin_permissions')->where('slug', $slug)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();
        $languageId = (int) DB::table('languages')->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $languageId);

        $this->actingAs(Admin::find($adminId), 'admin')->get('/admin/languages/' . $languageId)
            ->assertRedirect(admin_url('languages/' . $languageId . '/edit'));
    }

    public function test_the_config_group_is_gone_and_user_status_is_not_the_bases(): void
    {
        DB::table('admin_permissions')->insert(['name' => 'old config', 'slug' => 'edit-config', 'created_at' => now(), 'updated_at' => now()]);
        $this->seed(PermissionTypeSeeder::class);

        $this->assertSame(0, DB::table('admin_permissions')->whereIn('slug', ['browse-config', 'create-config', 'edit-config', 'delete-config', 'show-config'])->count());
        $this->assertSame(0, DB::table('admin_permissions')->where('slug', 'edit-user-status')->count());
    }
}
