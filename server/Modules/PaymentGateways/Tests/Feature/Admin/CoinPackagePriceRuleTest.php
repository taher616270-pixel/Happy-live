<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\Coin;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The price of a package is a number, never below zero: a package of -5 dollars was drawn with a negative price after the discount. */
class CoinPackagePriceRuleTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-cp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA CP', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::find($id);
    }

    private function save(string $usd, int $coins): void
    {
        $gateway = (int) DB::table('payment_coins')->insertGetId(['title' => 'QA-CP-' . uniqid(), 'package_type' => 'shipping_agency', 'status' => 1, 'type' => 'manual_transfer', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->admin(), 'admin')->post('/admin/coins/' . $gateway, ['payment_gateway_id' => $gateway, 'usd' => $usd, 'coin' => $coins, 'status' => 'on']);
    }

    public function test_a_negative_price_is_not_saved(): void
    {
        $this->save('-5', 987654);

        $this->assertSame(0, Coin::where('coin', 987654)->count());
    }

    public function test_a_price_that_is_not_a_number_is_not_saved(): void
    {
        $this->save('five', 987655);

        $this->assertSame(0, Coin::where('coin', 987655)->count());
    }

    public function test_a_plain_price_is_saved(): void
    {
        $this->save('12.50', 987656);

        $this->assertSame(1, Coin::where('coin', 987656)->count());
    }
}
