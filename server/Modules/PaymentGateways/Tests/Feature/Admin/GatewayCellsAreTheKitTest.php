<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Admin\Controllers\Concerns\GatewayRowCells;
use Modules\PaymentGateways\Admin\Support\GridCells;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Support\GatewayActivation;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The recharge centre's grid cells and the gateway's edit form are drawn with the panel kit: no inline style, no hand-made button or label,
 * the switch is the kit's switch row and the form ends with the kit's save bar (one Save button).
 */
class GatewayCellsAreTheKitTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app('translator')->setLoaded([]);
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-cells-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA CELLS', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->admin = Admin::find($id);
        Cache::flush();
        $this->actingAs($this->admin, 'admin');
    }

    private function gateway(): PaymentCoin
    {
        return PaymentCoin::updateOrCreate(['type' => 'strip', 'package_type' => 'user'], ['title' => 'strip', 'status' => 0]);
    }

    public function test_a_gateway_that_lacks_something_says_so_in_the_kit_notice_with_the_complete_button(): void
    {
        $row = $this->gateway();
        $this->assertTrue(GatewayActivation::incomplete($row), 'fixture: no key and no package yet');

        $html = GatewayRowCells::readiness($row);

        $this->assertStringContainsString('pnl-alert--warning', $html);
        $this->assertStringContainsString('pnl-btn--primary', $html);
        $this->assertStringContainsString(e(GatewayActivation::completeUrl($row)), $html, 'the button goes where the data is completed');
        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringNotContainsString('pnl-badge--warning', $html, 'the list is a notice (it wraps), not a badge');
    }

    public function test_a_complete_gateway_is_a_success_badge_with_no_style(): void
    {
        $row = $this->gateway();
        foreach (['stripe_secret_key' => 'sk_live_FIXTURE0001', 'stripe_webhook_secret' => 'whsec_FIXTURE0002'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
        Coin::create(['usd' => 1, 'coin' => 1000, 'status' => 1, 'payment_gateway_id' => $row->id]);
        $this->assertFalse(GatewayActivation::incomplete($row->fresh()), 'fixture: keys and a package');

        $html = GatewayRowCells::readiness($row->fresh());

        $this->assertStringContainsString('pnl-badge--success', $html);
        $this->assertStringNotContainsString('style=', $html);
    }

    public function test_the_row_actions_are_kit_buttons_with_no_inline_style(): void
    {
        $row = $this->gateway();

        $html = GatewayRowCells::actions($row, 'payment-coins', true);

        $this->assertStringContainsString('pnl-btn--secondary', $html, 'edit');
        $this->assertStringContainsString('pnl-btn--primary', $html, 'packages');
        $this->assertStringContainsString(e(GatewayActivation::editUrl($row)), $html);
        $this->assertStringNotContainsString('style=', $html);
    }

    public function test_a_note_is_a_kit_badge_of_its_tone(): void
    {
        $this->assertStringContainsString('pnl-badge--danger', GridCells::note('Failed', 'danger'));
        $this->assertStringContainsString('pnl-badge--success', GridCells::note('Success', 'success'));
    }

    public function test_the_edit_form_has_the_kit_switch_row_and_the_kit_save_bar_and_one_save_button(): void
    {
        $row = $this->gateway();

        $html = (string) $this->get('/admin/payment-coins/' . $row->id . '/edit')->assertOk()->getContent();
        $form = explode('</form>', explode('id="gatewayEditForm"', $html, 2)[1] ?? '', 2)[0];

        $this->assertStringContainsString('pnl-switchrow', $form, 'the gateway switch is the kit switch row');
        $this->assertStringContainsString('id="stripRadio"', $form, 'its id is kept (the scripts and the tests listen on it)');
        $this->assertStringContainsString('name="is_strip_active"', $form);
        $this->assertStringContainsString('data-savebar', $form, 'the form ends with the kit save bar');
        $this->assertSame(1, substr_count($form, 'type="submit"'), 'one Save button');
    }
}
