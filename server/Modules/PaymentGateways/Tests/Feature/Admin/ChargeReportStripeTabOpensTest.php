<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * The Stripe tab of the charge report lists CoinLog rows. It used to ask the grid for the column `coin.usd`, a relation that the payment gateways
 * register at boot (resolveRelationUsing): the grid library checks relations with method_exists(), which a registered relation fails, so it put an
 * error in the session and handed back the grid itself, and the `->display()` that followed became a column NAMED "display" with a closure as its
 * label. The page answered 500 ("Object of class Closure could not be converted to string") to every admin who opened the tab.
 */
final class ChargeReportStripeTabOpensTest extends TestCase
{
    use DatabaseTransactions;
    use FillsRows;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::flush();
        Cache::put('host_agency', 1);
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-stripe-tab-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA stripe tab', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
    }

    public function test_the_stripe_tab_opens_and_lists_what_each_payment_paid(): void
    {
        $user = $this->fillRow('users', ['name' => 'QASTRIPETAB-USER', 'uid' => (string) random_int(730000000, 739999999)]);
        $this->fillRow('coin_logs', ['user_id' => $user, 'method' => 'strip', 'status' => 1, 'obtained_coins' => 4321, 'paid_usd' => '43.21', 'trx' => 'QASTRIPETAB-TRX']);

        $html = $this->get('/admin/charges-reports?name=stripe')->assertOk()->getContent();

        $this->assertStringContainsString('QASTRIPETAB-USER', $html, 'the row is in the grid');
        $this->assertStringContainsString('QASTRIPETAB-TRX', $html);
        $this->assertStringContainsString('43.21', $html, 'the dollars column shows what the payment paid');
    }

    public function test_every_tab_of_the_report_opens(): void
    {
        foreach (['', 'host', 'shipping-agency-activity', 'stripe', 'in-app-purchas'] as $tab) {
            $this->get('/admin/charges-reports?name=' . $tab)->assertOk();
        }
    }
}
