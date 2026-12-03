<?php

namespace Modules\Mall\Tests\Feature\Migrations;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#714: 2026_10_09_150000_merge_ware_management_into_products. A role that held a *-store verb gets the
 * same *-wares verb (the screen that is left), the "Ware Management" row goes and "Wares" is retitled "Products".
 */
class MergeWareManagementIntoProductsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function migration(): object
    {
        return require base_path('Modules/Mall/Database/Migrations/2026_10_09_150000_merge_ware_management_into_products.php');
    }

    private function perm(string $slug): int
    {
        return (int) DB::table('admin_permissions')->where('slug', $slug)->value('id');
    }

    private function role(string $slug): int
    {
        return $this->adminRoleId($slug);
    }

    public function test_a_role_with_the_store_verbs_gets_the_same_wares_verbs_once_and_others_get_nothing(): void
    {
        $holder = $this->role('qa714-holder-' . uniqid());
        $other = $this->role('qa714-other-' . uniqid());
        foreach (['browse', 'edit'] as $verb) {
            DB::table('admin_role_permissions')->insert(['role_id' => $holder, 'permission_id' => $this->perm($verb . '-store'), 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->migration()->up();
        $this->migration()->up();

        $slugs = fn (int $role) => DB::table('admin_role_permissions as rp')->join('admin_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $role)->orderBy('p.slug')->pluck('p.slug')->all();
        $this->assertSame(['browse-store', 'browse-wares', 'edit-store', 'edit-wares'], $slugs($holder));
        $this->assertSame([], $slugs($other));
    }

    public function test_a_single_admin_with_a_store_verb_is_covered_too(): void
    {
        $user = DB::table('admin_users')->insertGetId(['email' => 'qa714-' . uniqid(), 'password' => 'x', 'name' => 'x', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_user_permissions')->insert(['user_id' => $user, 'permission_id' => $this->perm('browse-store'), 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertTrue(DB::table('admin_user_permissions')->where('user_id', $user)->where('permission_id', $this->perm('browse-wares'))->exists());
    }

    public function test_the_ware_management_row_goes_its_roles_keep_the_way_in_and_wares_is_retitled(): void
    {
        $store = \Modules\Mall\Tests\Support\StoreMenu::ensureSection();
        DB::table('admin_menu')->whereIn('uri', ['wares', 'ware-management'])->delete();
        $wares = DB::table('admin_menu')->insertGetId(['parent_id' => $store, 'order' => 1, 'title' => 'Wares', 'icon' => '•', 'uri' => 'wares', 'created_at' => now(), 'updated_at' => now()]);
        $old = DB::table('admin_menu')->insertGetId(['parent_id' => $store, 'order' => 2, 'title' => 'Ware Management', 'icon' => '•', 'uri' => 'ware-management', 'created_at' => now(), 'updated_at' => now()]);
        $role = $this->role('qa714-menu-' . uniqid());
        DB::table('admin_role_menu')->insert(['role_id' => $role, 'menu_id' => $old, 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertFalse(DB::table('admin_menu')->where('uri', 'ware-management')->exists());
        $this->assertSame('Products', DB::table('admin_menu')->where('id', $wares)->value('title'));
        $this->assertSame([$wares], DB::table('admin_role_menu')->where('role_id', $role)->pluck('menu_id')->map(fn ($v) => (int) $v)->all());
    }
}
