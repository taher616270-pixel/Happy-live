<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Admin;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Admin\Support\VipWareFormFields;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The VIP products screen (wares-vips) knows the kinds the installed features registered, and VIP's own icon: nothing else.
 * Crawl of the live test server 11-05: its type column listed old names («Badge, vip gifts, no pan...») from a list written in the
 * controller; and a save that named an unregistered kind wrote the wearable fields.
 */
final class VipProductTypesAreTheRegisteredKindsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'vptk-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'vptk',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function forget(int ...$kinds): void
    {
        foreach ($kinds as $kind) {
            PanelSlots::forget(PrivilegeKinds::PLACE, (string) $kind);
        }
    }

    public function test_a_kind_nobody_registered_has_no_wearable_field_group_and_a_registered_item_kind_has_its_own(): void
    {
        $this->forget(4, 7, 9, 31);
        try {
            foreach ([9, 7, 31, 1, 14] as $kind) {
                $this->assertSame([], VipWareFormFields::groups($kind), "kind {$kind} is registered by nobody and still has fields");
                $this->assertContains('half_image_profile', VipWareFormFields::foreign($kind), "a save of kind {$kind} may write the half image");
            }

            PrivilegeKinds::register(4, 'test', ['mode' => 'item', 'name' => 'Frame']);
            $this->assertSame([VipWareFormFields::PICTURE, VipWareFormFields::ANIMATION], VipWareFormFields::groups(4));
            PrivilegeKinds::register(31, 'test', ['mode' => 'item', 'name' => 'New thing']);
            $this->assertNotSame([], VipWareFormFields::groups(31), 'a registered item kind the table does not list keeps the fields it always had');
            PrivilegeKinds::register(9, 'test', ['mode' => 'switch', 'name' => 'Sw']);
            $this->assertSame([], VipWareFormFields::groups(9), 'a registered switch has no wearable field');
        } finally {
            $this->forget(4, 7, 9, 31);
        }
    }

    public function test_the_type_column_of_the_products_grid_lists_the_registered_kinds_only(): void
    {
        if (! \App\Support\FeatureModels::has('ware')) {
            $this->markTestSkipped('needs the store (Mall): the products are its rows');
        }
        $this->forget(31);
        DB::table('wares')->insert([
            'name' => 'QA-CRAWL-' . uniqid(), 'enable' => 1, 'level' => 3, 'exp' => 0, 'type' => 4, 'get_type' => 1,
            'price' => 0, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            PrivilegeKinds::register(31, 'test', ['mode' => 'item', 'name' => 'QA registered kind']);
            $html = $this->actingAs($this->admin(), 'admin')->get('/admin/wares-vips')->assertOk()->getContent();

            $this->assertStringContainsString('QA registered kind', $html, 'a registered kind is not on the type column');
            // without the sidebar: it names the installed features (a server with the Badges feature has a menu entry «Badges»)
            $page = (string) preg_replace('#<aside\b.*?</aside>#s', '', $html);
            $this->assertStringContainsString('Avatar Frame', $page, 'the grid is not what is being read');
            foreach (['vip gifts', 'no pan', 'Badge', 'Card Scroll', 'Gemstone'] as $old) {
                $this->assertStringNotContainsString($old, $page, "the grid still names «{$old}», a kind nobody registered");
            }
        } finally {
            $this->forget(31);
        }
    }
}
