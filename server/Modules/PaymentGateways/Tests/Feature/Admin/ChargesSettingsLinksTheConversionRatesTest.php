<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The charges settings page sends the operator to the dollar-to-coin rates, which live in the Wallet settings, Conversion tab. The old
 * withdrawal-settings page is gone (the salary withdrawal feature is removed), so a link to it would answer 404.
 */
class ChargesSettingsLinksTheConversionRatesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function page(): string
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-cs-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA cs', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(Admin::find($id), 'admin');

        return (string) $this->get('/admin/charges-settings')->assertOk()->getContent();
    }

    public function test_the_rates_link_opens_the_wallet_conversion_tab_and_not_the_gone_page(): void
    {
        $html = $this->page();

        $this->assertMatchesRegularExpression('~href="[^"]*/admin/wallet-settings\?tab=convert"~', $html);
        $pane = (string) strstr($html, 'id="chargesSettings"');
        $this->assertNotSame('', $pane, 'the charges pane is on the page');
        $this->assertStringNotContainsString('withdrawal-settings', substr($pane, 0, (int) strpos($pane, 'agent-switches') ?: 2000));
    }
}
