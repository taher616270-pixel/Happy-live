<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The colour of a coloured-name product (type 18) is picked with the panel's HEX input, never with the browser's own colour picker (which opens
 * on RGB): the form carries the kit's colour input and no `type="color"`.
 */
final class WareGiftColourIsHexInputTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    public function test_the_coloured_name_form_uses_the_hex_input_and_not_the_browsers_picker(): void
    {
        if (! \App\Support\FeatureModels::has('ware')) {
            $this->markTestSkipped('needs the store (Mall): the product form is the store product');
        }
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-vip-hex-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VIP-HEX', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('o_vips')->insert(['level' => 55, 'name' => 'qa-hex', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();

        $html = (string) $this->actingAs(Admin::findOrFail($adminId), 'admin')->get('/admin/ware-gift/55/18?type=18')->assertOk()->getContent();

        $this->assertStringContainsString('data-color-input', $html, 'the colour is not drawn with the kit input');
        $this->assertStringNotContainsString('type="color"', $html, 'the browser colour picker is back');
    }
}
