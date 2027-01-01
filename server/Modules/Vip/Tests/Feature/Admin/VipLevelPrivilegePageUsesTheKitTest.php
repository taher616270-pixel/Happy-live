<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Tests\Support\RegistersLegacyKinds;
use Modules\Vip\Tests\Support\RequiresTheStore;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** A level's privilege page (admin/ovip-gift/{id}?type=4): the add, link, edit and delete controls are the kit's, not hand-made bootstrap markup. */
final class VipLevelPrivilegePageUsesTheKitTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use RegistersLegacyKinds;
    use RequiresTheStore;

    private function page(bool $withProduct): string
    {
        $level = random_int(150, 250);
        $ovip = DB::table('o_vips')->insertGetId(['level' => $level, 'name' => 'qa-kit-' . uniqid(), 'price' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $pid = DB::table('vip_privileges')->insertGetId(['name' => 'f', 'title' => 'f', 'type' => 4, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vip_prev')->insert(['o_vip_id' => $ovip, 'o_vip_privilege_id' => $pid]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        DB::table('wares')->insert(['name' => 'qa-unlinked', 'enable' => 1, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1] + $now);
        if ($withProduct) {
            DB::table('wares')->insert(['name' => 'qa-level-product', 'title' => 'qa', 'enable' => 1, 'level' => $level, 'exp' => 0, 'type' => 4, 'get_type' => 1, 'is_active_for_vip' => 1, 'price' => 1, 'expire' => 30, 'num' => 1] + $now);
        }
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-kit-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee'] + $now);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId] + $now);

        return (string) $this->actingAs(Admin::findOrFail($adminId), 'admin')->get("/admin/ovip-gift/{$ovip}?type=4")->assertOk()->getContent();
    }

    public function test_a_level_with_no_product_offers_the_add_link_and_the_link_form_in_the_kit(): void
    {
        $html = $this->page(false);

        $this->assertStringContainsString('qa-unlinked', $html, 'the unlinked store item is offered');
        $this->assertStringContainsString('class="pnl-select"', $html);
        $this->assertStringNotContainsString('btn btn-sm', $html, 'no bootstrap button written by hand');
        $this->assertStringNotContainsString('form-control input-sm', $html);
    }

    public function test_a_product_row_has_the_kit_edit_and_a_delete_that_asks_through_data_confirm(): void
    {
        $html = $this->page(true);

        $this->assertMatchesRegularExpression('#<a href="[^"]*ware-gifts/\d+/edit"[^>]*class="pnl-btn#', $html);
        $this->assertMatchesRegularExpression('#<form[^>]*data-confirm="[^"]*"[^>]*>(?:(?!</form>).)*name="_method" value="DELETE"#s', $html);
        $this->assertStringNotContainsString('btn btn-xs', $html);
        $this->assertStringNotContainsString("onsubmit=\"return confirm(", $html);
    }
}
