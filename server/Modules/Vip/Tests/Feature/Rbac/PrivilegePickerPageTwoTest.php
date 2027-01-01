<?php

namespace Modules\Vip\Tests\Feature\Rbac;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ZG report: the privilege picker of a VIP level listed "1 to 10 of 18" and its page 2 answered 403, because the pager links of the base grid carry
 * only ?page=N (no selectable name), which the shared executor refuses. The picker lists every kind on one page, so no pager link is ever followed.
 */
class PrivilegePickerPageTwoTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;
    use DatabaseTransactions;

    private const URL = '/admin/_handle_selectable_?selectable=Modules_Vip_Admin_Selectables_Privileges&args[0]=1';

    private function employee(): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'pp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'pp', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $pid = DB::table('admin_permissions')->where('slug', 'edit-VIPs')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => 'edit-VIPs', 'slug' => 'edit-VIPs', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    public function test_all_the_kinds_are_on_page_one_for_an_ordinary_admin_and_there_is_no_page_two_link(): void
    {
        $ids = [];
        for ($i = 0; $i < 14; $i++) {
            $ids[] = DB::table('vip_privileges')->insertGetId(['name' => 'ppkind-' . $i, 'title' => 't', 'type' => 18, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->app['auth']->forgetGuards();

        $res = $this->actingAs($this->employee(), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get(self::URL);

        $res->assertOk();
        foreach ($ids as $id) {
            $this->assertStringContainsString('data-key="' . $id . '"', $res->getContent());
        }
        $this->assertStringNotContainsString('page=2', $res->getContent());
    }
}
